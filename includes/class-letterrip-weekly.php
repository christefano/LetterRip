<?php
/**
 * The weekly draft: once a week WordPress builds a newsletter draft from the
 * posts of the last 7 days and the events of the next 14. It never sends.
 * A week with nothing new is skipped, and one week gives one draft. A
 * warning on the Newsletters tab stays until the draft is opened.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Weekly {

	const HOOK    = 'letterrip_newsletter_weekly_draft';
	const WEEK    = 'letterrip_weekly_draft_week';
	const PENDING = 'letterrip_weekly_draft_pending';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'ensure_schedule' ) );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'update_option_' . LetterRip_Settings::OPTION, array( __CLASS__, 'reschedule' ) );
	}

	public static function enabled() {
		return LetterRip_Mail_Settings::on( 'weekly_draft' );
	}

	/** Weekday for the draft: 0 is Sunday and 6 is Saturday. Monday when nothing is saved. */
	public static function day() {
		$o = LetterRip_Mail_Settings::options();
		return isset( $o['weekly_day'] ) ? min( 6, max( 0, (int) $o['weekly_day'] ) ) : 1;
	}

	/** Hour of the day in the site time zone. 8 when nothing is saved. */
	public static function hour() {
		$o = LetterRip_Mail_Settings::options();
		return isset( $o['weekly_hour'] ) ? min( 23, max( 0, (int) $o['weekly_hour'] ) ) : 8;
	}

	public static function register() {
		add_settings_field( 'weekly_draft', __( 'Weekly draft', 'letterrip' ), array( __CLASS__, 'field' ), LetterRip_Mail_Settings::PAGE, 'letterrip_newsletter_mail' );
	}

	public static function field() {
		$name  = LetterRip_Settings::OPTION;
		$days  = array( __( 'Sunday', 'letterrip' ), __( 'Monday', 'letterrip' ), __( 'Tuesday', 'letterrip' ), __( 'Wednesday', 'letterrip' ), __( 'Thursday', 'letterrip' ), __( 'Friday', 'letterrip' ), __( 'Saturday', 'letterrip' ) );
		printf(
			'<label><input type="checkbox" name="%1$s[weekly_draft]" value="1"%2$s> %3$s</label><p>',
			esc_attr( $name ),
			checked( self::enabled(), true, false ),
			esc_html__( 'Build a draft from the posts of the last 7 days and the events of the next 14', 'letterrip' )
		);
		echo '<label for="letterrip-weekly-day">' . esc_html__( 'Day', 'letterrip' ) . '</label> <select id="letterrip-weekly-day" name="' . esc_attr( $name ) . '[weekly_day]">';
		foreach ( $days as $n => $label ) {
			echo '<option value="' . (int) $n . '"' . selected( self::day(), $n, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <label for="letterrip-weekly-hour">' . esc_html__( 'Hour', 'letterrip' ) . '</label> <select id="letterrip-weekly-hour" name="' . esc_attr( $name ) . '[weekly_hour]">';
		for ( $h = 0; $h < 24; $h++ ) {
			echo '<option value="' . (int) $h . '"' . selected( self::hour(), $h, false ) . '>' . esc_html( sprintf( '%02d:00', $h ) ) . '</option>';
		}
		echo '</select></p><p class="description">' . esc_html__( 'Off by default. The time is in the site time zone. The draft is never sent. A week with no new posts or events gets no draft.', 'letterrip' ) . '</p>';
	}

	public static function sanitize( array $in ) {
		return array(
			'weekly_draft' => ! empty( $in['weekly_draft'] ),
			'weekly_day'   => min( 6, max( 0, isset( $in['weekly_day'] ) ? (int) $in['weekly_day'] : 1 ) ),
			'weekly_hour'  => min( 23, max( 0, isset( $in['weekly_hour'] ) ? (int) $in['weekly_hour'] : 8 ) ),
		);
	}

	/** The next time after $now (a Unix time) that falls on the saved weekday and hour in the site time zone. */
	public static function next_time( $now = null ) {
		$now = null === $now ? time() : (int) $now;
		$day = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() )->setTime( self::hour(), 0 );
		for ( $i = 0; $i < 9; $i++ ) {
			if ( (int) $day->format( 'w' ) === self::day() && $day->getTimestamp() > $now ) {
				return $day->getTimestamp();
			}
			$day = $day->modify( '+1 day' )->setTime( self::hour(), 0 );
		}
		return $now + WEEK_IN_SECONDS;
	}

	public static function ensure_schedule() {
		if ( self::enabled() && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( self::next_time(), self::HOOK );
		} elseif ( ! self::enabled() && wp_next_scheduled( self::HOOK ) ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/** The saved day or hour changed: schedule again. */
	public static function reschedule() {
		wp_clear_scheduled_hook( self::HOOK );
		self::ensure_schedule();
	}

	/** The cron event: queue the next one, then build this week's draft. */
	public static function run() {
		if ( ! self::enabled() ) {
			return 0;
		}
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( self::next_time(), self::HOOK );
		return self::build();
	}

	/** Build this week's draft. Returns its id, or 0 when the week is skipped or nothing was saved. */
	public static function build( $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$week = wp_date( 'o-\WW', $now );
		if ( (string) get_option( self::WEEK ) === $week ) {
			return 0;
		}
		$posts  = LetterRip_Content::posts( 20, 7, $now );
		$events = LetterRip_Content::events( 20, 14, $now );
		if ( ! $posts && ! $events ) {
			return 0;
		}
		$body = '';
		if ( $posts ) {
			$body .= '<h2>' . esc_html__( 'New on the site', 'letterrip' ) . '</h2>';
			foreach ( $posts as $i ) {
				$body .= LetterRip_Content::item_html( $i );
			}
		}
		if ( $events ) {
			$body .= '<h2>' . esc_html__( 'Coming up', 'letterrip' ) . '</h2>';
			foreach ( $events as $i ) {
				$body .= LetterRip_Content::item_html( $i );
			}
		}
		/* translators: %s: the date */
		$id = LetterRip_Content::save_draft( sprintf( __( 'Club news for the week of %s', 'letterrip' ), wp_date( get_option( 'date_format' ), $now ) ), $body );
		if ( $id > 0 ) {
			update_option( self::WEEK, $week, false );
			update_option( self::PENDING, $id, false );
		}
		return (int) $id;
	}

	/** The warning for the Newsletters tab while the weekly draft has not been opened. */
	public static function notice_html() {
		$id = (int) get_option( self::PENDING );
		if ( ! $id ) {
			return '';
		}
		$row = LetterRip_Store::get( $id );
		if ( ! $row || ! empty( $row['trashed'] ) || 'draft' !== $row['status'] ) {
			delete_option( self::PENDING );
			return '';
		}
		$n    = LetterRip_Notices::build( 'weekly_draft_ready' );
		$link = ' <a href="' . esc_url(
			LetterRip_Admin::url(
				array(
					'tab' => 'newsletters',
					'nl'  => 'edit',
					'id'  => $id,
				)
			)
		) . '">' . esc_html__( 'Open the draft', 'letterrip' ) . '</a>';
		return str_replace( '</p></div>', $link . '</p></div>', $n['html'] );
	}

	/** The draft was opened: the warning goes away. */
	public static function opened( $id ) {
		if ( (int) $id && (int) get_option( self::PENDING ) === (int) $id ) {
			delete_option( self::PENDING );
		}
	}
}
