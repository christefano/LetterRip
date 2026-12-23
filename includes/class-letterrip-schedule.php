<?php
/**
 * Scheduled sends. A previewed draft can be given a date and time in the site
 * time zone. It becomes status "scheduled" with send_at (UTC) and one WP-Cron
 * single event. When the event fires the newsletter returns to draft in one
 * atomic update and LetterRip_Batch::run() takes over, so the batch
 * and hourly-limit resume logic is the same as a send started by hand.
 *
 * A scheduled newsletter cannot be edited, sent by hand, or trashed. Cancel
 * schedule returns it to draft. If the cron event is gone (the module was
 * switched off for a while), reconcile() puts it back, or returns the newsletter
 * to draft when the time passed more than an hour ago, so a stale schedule never
 * mails by surprise.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Schedule {

	const HOOK = 'letterrip_newsletter_scheduled_send';
	/** A time must be at least this many seconds ahead. */
	const MIN_LEAD = 60;
	/** A schedule with no cron event that is older than this returns to draft. */
	const STALE_AFTER = 3600;

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'fire' ) );
	}

	/** Unix time for a picker value ("2026-12-24T09:30" or "2026-12-24 09:30") in the given zone, or 0 when it is not a time. */
	public static function parse_local( $value, \DateTimeZone $tz, $occurrence = '' ) {
		$value = trim( (string) $value );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[4] > 23 || (int) $m[5] > 59 ) {
			return 0;
		}
		$d     = \DateTime::createFromFormat( '!Y-m-d H:i', "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}", $tz );
		$local = "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}";
		if ( ! $d || $d->format( 'Y-m-d H:i' ) !== $local ) {
			return 0;
		}
		$ts          = $d->getTimestamp();
		$transitions = $tz->getTransitions( $ts - DAY_IN_SECONDS, $ts + DAY_IN_SECONDS );
		if ( $transitions && count( $transitions ) === 2 ) {
			$shift = $transitions[0]['offset'] - $transitions[1]['offset'];
			if ( $shift > 0 ) {
				foreach ( array( $ts - $shift, $ts + $shift ) as $other ) {
					if ( wp_date( 'Y-m-d H:i', $other, $tz ) === $local ) {
						if ( 'first' === $occurrence ) {
							return min( $ts, $other );
						}
						return 'second' === $occurrence ? max( $ts, $other ) : 0;
					}
				}
			}
		}
		return $ts;
	}

	/** True when the time is at least MIN_LEAD seconds after now. */
	public static function is_future( $ts, $now ) {
		return (int) $ts >= (int) $now + self::MIN_LEAD;
	}

	/** True when a schedule that lost its cron event is too old to run. */
	public static function is_stale( $send_ts, $now ) {
		return (int) $send_ts < (int) $now - self::STALE_AFTER;
	}

	/** MySQL UTC value for a Unix time. */
	public static function to_mysql( $ts ) {
		return gmdate( 'Y-m-d H:i:s', (int) $ts );
	}

	/** Unix time of a send_at column value (UTC), or 0. */
	public static function from_mysql( $value ) {
		$ts = $value ? strtotime( $value . ' UTC' ) : false;
		return $ts ? (int) $ts : 0;
	}

	/** Site-time text for a send_at value. */
	public static function label( $value ) {
		$ts = self::from_mysql( $value );
		return $ts ? wp_date( 'Y-m-d H:i T (P)', $ts ) : '';
	}

	/** Schedule a previewed draft. Returns the notification code. */
	public static function schedule( $id, $picker_value, $occurrence = '' ) {
		$scope = 'issue_' . (int) $id;
		if ( ! LetterRip_Lock::acquire( $scope ) ) {
			return 'nl_busy';
		}
		try {
			return self::schedule_locked( $id, $picker_value, $occurrence );
		} finally {
			LetterRip_Lock::release( $scope );
		}
	}

	private static function schedule_locked( $id, $picker_value, $occurrence ) {
		$row = LetterRip_Store::get( $id );
		if ( ! $row || ! empty( $row['trashed'] ) ) {
			return 'nl_missing';
		}
		if ( 'draft' !== $row['status'] ) {
			return 'nl_locked';
		}
		if ( empty( $row['previewed_at'] ) ) {
			return 'nl_not_previewed';
		}
		$ts = self::parse_local( $picker_value, wp_timezone(), $occurrence );
		if ( ! $ts ) {
			return 'nl_schedule_invalid';
		}
		if ( ! self::is_future( $ts, time() ) ) {
			return 'nl_schedule_past';
		}
		if ( LetterRip_Subscribers::count_subscribed( (string) $row['target_tag'], isset( $row['exclude_tag'] ) ? (string) $row['exclude_tag'] : '' ) < 1 ) {
			return 'nl_no_recipients';
		}
		global $wpdb;
		$done = $wpdb->update(
			LetterRip_Store::table(),
			array(
				'status'     => 'scheduled',
				'send_at'    => self::to_mysql( $ts ),
				'updated_at' => current_time( 'mysql', true ),
			),
			array(
				'id'     => (int) $id,
				'status' => 'draft',
			)
		);
		if ( ! $done ) {
			return 'nl_schedule_failed';
		}
		LetterRip_Missed_Schedules::forget( $id );
		self::unhook( $id );
		if ( true !== wp_schedule_single_event( $ts, self::HOOK, array( (int) $id ) ) ) {
			self::to_draft( $id );
			return 'nl_schedule_failed';
		}
		return 'nl_scheduled';
	}

	/** Return a scheduled newsletter to draft and drop its cron event. */
	public static function cancel( $id ) {
		$row = LetterRip_Store::get( $id );
		if ( ! $row || ! empty( $row['trashed'] ) ) {
			return 'nl_missing';
		}
		if ( 'scheduled' !== $row['status'] ) {
			return 'nl_not_scheduled';
		}
		$scope = 'issue_' . (int) $id;
		if ( ! LetterRip_Lock::acquire( $scope ) ) {
			return 'nl_busy';
		}
		try {
			if ( ! self::to_draft( $id ) ) {
				return 'nl_schedule_failed';
			}
			self::unhook( $id );
			return 'nl_schedule_cancelled';
		} finally {
			LetterRip_Lock::release( $scope );
		}
	}

	/** scheduled -> draft in one atomic update. True when this call changed the row. */
	protected static function to_draft( $id ) {
		global $wpdb;
		return (bool) $wpdb->update(
			LetterRip_Store::table(),
			array(
				'status'     => 'draft',
				'send_at'    => null,
				'updated_at' => current_time( 'mysql', true ),
			),
			array(
				'id'     => (int) $id,
				'status' => 'scheduled',
			)
		);
	}

	protected static function unhook( $id ) {
		wp_clear_scheduled_hook( self::HOOK, array( (int) $id ) );
	}

	/**
	 * Cron entry. Only a newsletter that is still scheduled and not trashed is sent.
	 * Returns the Batch::run() result, or null when nothing was sent.
	 */
	public static function fire( $id ) {
		return LetterRip_Batch::run( $id, 'scheduled' );
	}

	/** The scheduling block on the preview screen: the picker for a draft, or the time and Cancel for a scheduled one. */
	public static function panel_html( array $row ) {
		$id = (int) $row['id'];
		if ( 'scheduled' === $row['status'] ) {
			return '<h3>' . esc_html__( 'Scheduled', 'letterrip' ) . '</h3><p>' . esc_html( sprintf( /* translators: %s: date and time in the site time zone */ __( 'This newsletter goes out at %s (site time). It cannot be edited or sent by hand while it is scheduled.', 'letterrip' ), self::label( $row['send_at'] ) ) ) . '</p>'
				. self::form( 'cancel_schedule', $id ) . '<p><button class="button" type="submit">' . esc_html__( 'Cancel schedule', 'letterrip' ) . '</button></p></form>';
		}
		$default = ( new \DateTime( 'tomorrow 09:00', wp_timezone() ) )->format( 'Y-m-d\TH:i' );
		self::enqueue_picker();
		return '<h3>' . esc_html__( 'Schedule', 'letterrip' ) . '</h3>' . self::form( 'schedule', $id )
			. '<p><label for="rn-send-at"><strong>' . esc_html__( 'Send at (site time)', 'letterrip' ) . '</strong></label><br><input id="rn-send-at" type="datetime-local" name="send_at" aria-describedby="rn-schedule-zone" data-date-label="' . esc_attr__( 'Send date', 'letterrip' ) . '" data-time-label="' . esc_attr__( 'Send time', 'letterrip' ) . '" required value="' . esc_attr( $default ) . '"> '
			. '</p><p id="rn-schedule-zone" class="description">' . esc_html( wp_timezone_string() ) . '</p>'
			. '<p><label for="rn-schedule-occurrence">' . esc_html__( 'Daylight Saving Time', 'letterrip' ) . '</label><br><select id="rn-schedule-occurrence" name="occurrence">'
			. '<option value="">' . esc_html__( 'Not needed', 'letterrip' ) . '</option>'
			. '<option value="first">' . esc_html__( 'Before Daylight Saving Time ends', 'letterrip' ) . '</option>'
			. '<option value="second">' . esc_html__( 'After Daylight Saving Time ends', 'letterrip' ) . '</option></select><br><span class="description">' . esc_html__( 'Select an option only if the send time happens twice on the day the clock changes.', 'letterrip' ) . '</span></p>'
			. '<p><button class="button" type="submit">' . esc_html__( 'Schedule', 'letterrip' ) . '</button></p></form>';
	}

	/** The date picker comes with WordPress. Without JavaScript the browser's own field stays. */
	protected static function enqueue_picker() {
		wp_enqueue_script( 'letterrip-schedule-picker', LETTERRIP_URL . 'assets/js/schedule-picker.js', array( 'jquery-ui-datepicker' ), filemtime( LETTERRIP_PATH . 'assets/js/schedule-picker.js' ), true );
		wp_enqueue_style( 'letterrip-datepicker', LETTERRIP_URL . 'assets/css/datepicker.css', array(), filemtime( LETTERRIP_PATH . 'assets/css/datepicker.css' ) );
	}

	protected static function form( $action, $id ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="letterrip_newsletter_' . esc_attr( $action ) . '">'
			. wp_nonce_field( LetterRip_Actions::nonce_name( $action ), '_wpnonce', true, false ) . '<input type="hidden" name="id" value="' . (int) $id . '">';
	}
}
