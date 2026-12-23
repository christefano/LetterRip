<?php
/**
 * Recover missing send jobs, deliver queued confirmations, and apply retention.
 *
 * @package LetterRip
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Maintenance {
	const HOOK     = 'letterrip_maintenance';
	const INTERVAL = 5 * MINUTE_IN_SECONDS;

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'interval' ) );
		add_action( 'init', array( __CLASS__, 'ensure' ) );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	public static function interval( array $schedules ) {
		$schedules['letterrip_five_minutes'] = array(
			'interval' => self::INTERVAL,
			'display'  => __( 'Every five minutes', 'letterrip' ),
		);
		return $schedules;
	}

	public static function ensure() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'letterrip_five_minutes', self::HOOK );
		}
	}

	public static function run() {
		global $wpdb;
		LetterRip_Signup::flush_mail();
		$last = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Keyset scan of active newsletter jobs only.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, status, send_at, retry_at FROM %i WHERE id > %d AND status IN ('scheduled','sending') AND paused = 0 AND trashed = 0 ORDER BY id LIMIT 100", LetterRip_Store::table(), $last ), ARRAY_A );
			foreach ( $rows as $row ) {
				$last = (int) $row['id'];
				if ( 'sending' === $row['status'] ) {
					LetterRip_Batch::schedule_resume( $last, LetterRip_Schedule::from_mysql( $row['retry_at'] ) );
				} else {
					$timestamp = LetterRip_Schedule::from_mysql( $row['send_at'] );
					$args      = array( $last );
					if ( ! wp_next_scheduled( LetterRip_Schedule::HOOK, $args ) ) {
						wp_schedule_single_event( max( time() + 30, $timestamp ), LetterRip_Schedule::HOOK, $args );
					}
				}
			}
		} while ( count( $rows ) === 100 );
		LetterRip_Events::prune( LetterRip_Settings::retention_days() );
		LetterRip_Webhooks::run();
		LetterRip_Webhooks::prune();
		LetterRip_Custom_Fields::backfill();
		self::fix_note_grammar();
	}

	/** One time: saved notes said "by a administrator". */
	private static function fix_note_grammar() {
		global $wpdb;
		if ( get_option( 'letterrip_note_grammar_fixed' ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-time text fix.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET note = REPLACE( note, 'by a administrator', 'by an administrator' ) WHERE note LIKE %s", LetterRip_Subscribers::table(), '%by a administrator%' ) );
		update_option( 'letterrip_note_grammar_fixed', 1, false );
	}
}
