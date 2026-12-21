<?php
/**
 * Uninstall path for the newsletter data. uninstall.php loads this file by
 * path (the module is not running then) and calls run(). Nothing happens
 * unless the administrator ticked "Delete newsletter data when the module is
 * removed". Turning the module off or deactivating the plugin removes nothing.
 * Self-contained: it must not depend on any other module class.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Cleanup {

	const OPTION       = 'letterrip_newsletter_settings';
	const HOUR_OPTION  = 'letterrip_newsletter_hour';
	const ERROR_OPTION = 'letterrip_newsletter_last_error';
	const RESUME_HOOK  = 'letterrip_newsletter_resume';
	const LOCK_PREFIX  = 'letterrip_newsletter_lock_';
	const TABLES       = array( 'newsletter_subscribers', 'newsletters', 'newsletter_events' );

	/** True only when the saved settings ask for deletion. */
	public static function wanted( $settings ) {
		return is_array( $settings ) && ! empty( $settings['delete_data'] );
	}

	/**
	 * Drop the tables and options when wanted. $prefix is the table prefix up to
	 * and including "letterrip_", so a test can pass a scratch prefix.
	 *
	 * @return string[] The tables dropped.
	 */
	public static function run( $wpdb, $prefix, $settings ) {
		if ( ! self::wanted( $settings ) ) {
			return array();
		}
		$dropped = array();
		foreach ( self::TABLES as $table ) {
			$name = $prefix . $table;
			$wpdb->query( "DROP TABLE IF EXISTS {$name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name built from the site prefix and a fixed list, on uninstall only.
			$dropped[] = $name;
		}
		return $dropped;
	}

	/** Queued resume events and send locks. Leftovers of a send, never data, so they go on every uninstall. */
	public static function clear_send_state() {
		global $wpdb;
		wp_unschedule_hook( self::RESUME_HOOK );
		wp_unschedule_hook( 'letterrip_maintenance' );
		wp_unschedule_hook( 'letterrip_newsletter_scheduled_send' );
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::LOCK_PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- no core API lists options by pattern; uninstall only.
		foreach ( (array) $names as $name ) {
			delete_option( $name );
		}
	}

	/** Called by uninstall.php: tables on the live prefix, then the options. */
	public static function uninstall() {
		global $wpdb;
		self::clear_send_state();
		$settings = get_option( self::OPTION, array() );
		if ( ! self::wanted( $settings ) ) {
			return;
		}
		self::run( $wpdb, $wpdb->prefix . 'letterrip_', $settings );
		delete_option( self::OPTION );
		delete_option( self::HOUR_OPTION );
		delete_option( self::ERROR_OPTION );
		delete_option( 'letterrip_newsletter_custom_templates' );
		delete_option( 'letterrip_db_version' );
		delete_option( 'letterrip_ryochess_migration' );
		$names = $wpdb->get_col(
			$wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'letterrip_custom_' ) . '%' )
		);
		foreach ( $names as $name ) {
			delete_option( $name );
		}
	}
}
