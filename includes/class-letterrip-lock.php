<?php
/**
 * Short, connection-owned database locks for worker claims and rate reservations.
 *
 * @package LetterRip
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Lock {
	private static function name( $scope ) {
		global $wpdb;
		return 'letterrip_' . md5( DB_NAME . '|' . $wpdb->prefix . '|' . $scope );
	}

	public static function acquire( $scope, $wait = 0 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- MySQL advisory locks have no WordPress API.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::name( $scope ), $wait ) );
	}

	public static function release( $scope ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Only the owning database connection can release the lock.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::name( $scope ) ) );
	}

	public static function owns( $scope ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Verify ownership if wpdb has reconnected.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', self::name( $scope ) ) );
	}

	public static function is_free( $scope ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Observe the worker without claiming its lock.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', self::name( $scope ) ) );
	}
}
