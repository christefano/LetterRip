<?php
/**
 * Newsletter hourly limit. One rolling log of send times (unix seconds) for every
 * message the module mails: newsletters, test messages, and confirmation emails.
 * A newsletter pass reads it before it sends.
 * Also keeps the last mail error, so the Settings screen can show why a relay
 * (an SMTP plugin such as Admin and Site Enhancements) refused a message.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Rate {

	const LOG_OPTION   = 'letterrip_newsletter_hour';
	const ERROR_OPTION = 'letterrip_newsletter_last_error';

	/** Messages allowed in any rolling hour. Preserve a migrated site's legacy filter. */
	public static function cap() {
		$cap = LetterRip_Settings::hour_cap();
		if ( LetterRip_Legacy::state() ) {
			$cap = apply_filters( 'ryochess_newsletter_hour_cap', $cap );
		}
		return max( 1, (int) apply_filters( 'letterrip_newsletter_hour_cap', $cap ) );
	}

	/** Send times inside the last hour. */
	public static function log() {
		$saved = get_option( self::LOG_OPTION );
		return LetterRip_Rules::prune_log( $saved, time() );
	}

	public static function used() {
		return count( self::log() );
	}

	/** Messages the next pass may send: the batch size, held down by what is left of the hour. */
	public static function allowance() {
		return LetterRip_Rules::pass_allowance( self::used(), self::cap() );
	}

	/** Unix time the next message may go. */
	public static function next_slot() {
		return LetterRip_Rules::next_slot( self::log(), self::cap(), time() );
	}

	/** Reserve capacity for one attempt before the mailer is called. */
	public static function reserve() {
		global $wpdb;
		if ( ! LetterRip_Lock::acquire( 'rate', 2 ) ) {
			return false;
		}

		try {
			// Read the live row while holding the lock, including when a persistent object cache is present.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::LOG_OPTION ) );
			$log = LetterRip_Rules::prune_log( maybe_unserialize( $raw ), time() );
			if ( $wpdb->last_error || count( $log ) >= self::cap() || ! LetterRip_Lock::owns( 'rate' ) ) {
				return false;
			}
			$log[] = time();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$saved = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s) ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)', $wpdb->options, self::LOG_OPTION, maybe_serialize( $log ), 'no' ) );
			wp_cache_delete( self::LOG_OPTION, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			return false !== $saved;
		} finally {
			LetterRip_Lock::release( 'rate' );
		}
	}

	public static function remember_error( $message ) {
		update_option(
			self::ERROR_OPTION,
			array(
				'at'      => time(),
				'message' => mb_substr( wp_strip_all_tags( (string) $message ), 0, 300 ),
			),
			false
		);
	}

	public static function clear_error() {
		delete_option( self::ERROR_OPTION );
	}

	/** @return array{at: int, message: string}|null */
	public static function last_error() {
		$e = get_option( self::ERROR_OPTION );
		return is_array( $e ) && ! empty( $e['message'] ) ? array(
			'at'      => (int) $e['at'],
			'message' => (string) $e['message'],
		) : null;
	}
}
