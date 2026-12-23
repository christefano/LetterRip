<?php
/**
 * Read-only LetterRip diagnostics shared by WordPress and Ryō Chess.
 *
 * @package LetterRip
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Health {
	// Allow two maintenance passes to reconcile jobs before reporting a delay.
	const GRACE = 2 * LetterRip_Maintenance::INTERVAL;
	// Match the relay's rolling hourly rate window.
	const RECENT_FAILURE = HOUR_IN_SECONDS;
	const SENDING_LIMIT  = 25;

	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'site_tests' ) );
		add_filter( 'ryochess_health_tests', array( __CLASS__, 'ryochess_tests' ) );
	}

	private static function checks() {
		return array(
			'maintenance' => __( 'Maintenance schedule', 'letterrip' ),
			'queue'       => __( 'Delivery queue', 'letterrip' ),
			'schema'      => __( 'Database schema', 'letterrip' ),
			'relay'       => __( 'Recent relay failures', 'letterrip' ),
			'missed'      => __( 'Missed scheduled sends', 'letterrip' ),
		);
	}

	public static function ryochess_tests( array $tests ) {
		if ( LetterRip_Branding::ryochess_active() ) {
			foreach ( array_keys( self::checks() ) as $check ) {
				$tests[ 'letterrip_' . $check ] = array( __CLASS__, $check );
			}
		}
		return $tests;
	}

	public static function site_tests( array $tests ) {
		if ( LetterRip_Branding::ryochess_active() && class_exists( 'Ryochess_Health' ) ) {
			return $tests;
		}
		foreach ( self::checks() as $check => $label ) {
			$tests['direct'][ 'letterrip_' . $check ] = array(
				'label' => $label,
				'test'  => static function () use ( $check ) {
					$result = self::$check();
					$links  = '';
					foreach ( $result['actions'] as list( $label, $url ) ) {
						$links .= '<p><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
					}
					$result['description'] = '<p>' . esc_html( $result['description'] ) . '</p>';
					$result['actions']     = $links;
					return $result;
				},
			);
		}
		return $tests;
	}

	public static function maintenance() {
		$next        = wp_next_scheduled( LetterRip_Maintenance::HOOK );
		$external    = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$description = $external
			? __( 'Traffic-triggered WP-Cron is off. A separate runner must process due WordPress events.', 'letterrip' )
			: __( 'Traffic-triggered WP-Cron is enabled. Check that the site can process due WordPress events.', 'letterrip' );
		if ( ! $next ) {
			return self::result( 'maintenance', 'critical', __( 'The maintenance event is missing', 'letterrip' ), $description );
		}
		if ( $next <= time() - self::GRACE ) {
			return self::result( 'maintenance', 'critical', __( 'The maintenance event is overdue', 'letterrip' ), $description );
		}
		$description = $external
			? $description . ' ' . __( 'The scheduled event alone cannot confirm that the runner works.', 'letterrip' )
			: __( 'The maintenance event is present and within its grace period. This check only verifies the schedule.', 'letterrip' );
		return self::result( 'maintenance', 'good', __( 'The maintenance event is scheduled', 'letterrip' ), $description, array() );
	}

	public static function missed() {
		if ( LetterRip_Missed_Schedules::all() ) {
			return self::result( 'missed', 'recommended', __( 'A scheduled send was missed', 'letterrip' ), __( 'A scheduled newsletter did not start within an hour and returned to draft. Schedule it again or send it now.', 'letterrip' ), array( array( __( 'Review newsletters', 'letterrip' ), LetterRip_Admin::url() ) ) );
		}
		return self::result( 'missed', 'good', __( 'No scheduled sends were missed', 'letterrip' ), __( 'Every scheduled newsletter started on time.', 'letterrip' ), array() );
	}

	public static function queue() {
		global $wpdb;

		$now      = time();
		$cutoff   = $now - self::GRACE;
		$table    = LetterRip_Store::table();
		$previous = $wpdb->suppress_errors();
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read only the ID of one overdue issue.
			$scheduled = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'scheduled' AND paused = 0 AND trashed = 0 AND (send_at IS NULL OR send_at <= %s) LIMIT 1", $table, LetterRip_Schedule::to_mysql( $cutoff ) ) );
			if ( $wpdb->last_error ) {
				return self::queue_unavailable();
			}
			if ( $scheduled ) {
				return self::queue_issue( $scheduled, 'critical', __( 'A scheduled newsletter is overdue', 'letterrip' ), __( 'A newsletter is still scheduled beyond the delivery grace period or has no send time.', 'letterrip' ) );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Limit checks of per-issue cron events.
			$sending = $wpdb->get_results( $wpdb->prepare( "SELECT id, retry_at FROM %i WHERE status = 'sending' AND paused = 0 AND trashed = 0 ORDER BY id LIMIT %d", $table, self::SENDING_LIMIT + 1 ), ARRAY_A );
			if ( $wpdb->last_error ) {
				return self::queue_unavailable();
			}

			$missing = 0;
			foreach ( array_slice( $sending, 0, self::SENDING_LIMIT ) as $issue ) {
				$id    = (int) $issue['id'];
				$event = wp_next_scheduled( LetterRip_Batch::RESUME_HOOK, array( $id ) );
				$retry = LetterRip_Schedule::from_mysql( $issue['retry_at'] );
				// A future resume can reflect the hourly cap even with an older retry timestamp.
				$due = max( $event, $retry );
				if ( $due > $cutoff ) {
					continue;
				}
				$idle = LetterRip_Lock::is_free( 'issue_' . $id );
				if ( $wpdb->last_error ) {
					return self::queue_unavailable();
				}
				if ( ! $idle ) {
					continue;
				}
				if ( $due ) {
					return self::queue_issue( $id, 'critical', __( 'A sending newsletter is overdue', 'letterrip' ), __( 'A newsletter has been waiting to resume beyond the delivery grace period.', 'letterrip' ) );
				}
				$missing = $id;
			}
		} finally {
			$wpdb->suppress_errors( $previous );
		}

		if ( $missing ) {
			return self::queue_issue( $missing, 'recommended', __( 'A sending newsletter has no resume event', 'letterrip' ), __( 'No active send or scheduled resume was found for a newsletter. Maintenance normally restores missing resume events.', 'letterrip' ) );
		}
		if ( count( $sending ) > self::SENDING_LIMIT ) {
			return self::result( 'queue', 'recommended', __( 'The delivery queue was partly checked', 'letterrip' ), __( 'Some sending newsletters were outside the diagnostic limit. Review the Newsletters list for other delays.', 'letterrip' ), array( array( __( 'Review newsletters', 'letterrip' ), LetterRip_Admin::url() ) ) );
		}
		return self::result( 'queue', 'good', __( 'The delivery queue has no overdue newsletters', 'letterrip' ), __( 'Paused and trashed newsletters are excluded from this check.', 'letterrip' ), array() );
	}

	private static function queue_unavailable() {
		return self::result( 'queue', 'critical', __( 'The delivery queue could not be checked', 'letterrip' ), __( 'Review the database schema check for missing tables or an incomplete update.', 'letterrip' ) );
	}

	private static function queue_issue( $id, $status, $label, $description ) {
		$url = LetterRip_Admin::url( array( 'nl' => 'edit', 'id' => (int) $id ) );
		return self::result( 'queue', $status, $label, $description, array( array( __( 'Review newsletter progress', 'letterrip' ), $url ) ) );
	}

	public static function schema() {
		global $wpdb;

		$previous = $wpdb->suppress_errors();
		try {
			foreach ( LetterRip_Schema::REQUIRED_TABLES as $name ) {
				$table = LetterRip_Schema::table( $name );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Check current schema directly.
				$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
				if ( $table !== $found ) {
					return self::result( 'schema', 'critical', __( 'A required database table could not be verified', 'letterrip' ), __( 'Check the database connection and the plugin installation.', 'letterrip' ), array() );
				}
			}
		} finally {
			$wpdb->suppress_errors( $previous );
		}

		if ( LetterRip_Schema::REVISION !== get_option( LetterRip_Schema::OPTION ) ) {
			return self::result( 'schema', 'critical', __( 'The database schema revision differs', 'letterrip' ), __( 'Check whether the database upgrade completed for this plugin build.', 'letterrip' ), array() );
		}
		return self::result( 'schema', 'good', __( 'The database schema is current', 'letterrip' ), __( 'All required tables and the expected schema revision were found.', 'letterrip' ), array() );
	}

	public static function relay() {
		$error = LetterRip_Rate::last_error();
		$now   = time();
		if ( $error && $error['at'] >= $now - self::RECENT_FAILURE && $error['at'] <= $now ) {
			return self::result( 'relay', 'recommended', __( 'A recent relay failure was recorded', 'letterrip' ), __( 'The last recorded failure was within the past hour. Check mail delivery settings and the mail provider status.', 'letterrip' ) );
		}
		return self::result( 'relay', 'good', __( 'No recent relay failures were found', 'letterrip' ), __( 'The stored relay status has no failure from the past hour.', 'letterrip' ), array() );
	}

	private static function result( $check, $status, $label, $description, ?array $actions = null ) {
		if ( null === $actions ) {
			$actions = array( array( __( 'Open Settings', 'letterrip' ), LetterRip_Admin::url( array( 'tab' => 'settings' ) ) ) );
		}
		return array(
			'test'        => 'letterrip_' . $check,
			'status'      => $status,
			'label'       => $label,
			'description' => $description,
			'actions'     => $actions,
			'badge'       => array(
				'label' => LetterRip_Branding::name(),
				'color' => 'blue',
			),
		);
	}
}
