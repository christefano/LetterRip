<?php
/**
 * Keep one Newsletter owner on migrated sites still running a bundled module.
 *
 * @package LetterRip
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Ryochess {
	public static function available() {
		if ( ! class_exists( '\Ryochess_Modules' ) ) {
			return true;
		}
		if ( 'pro' !== \Ryochess_Modules::tier() ) {
			return false;
		}
		return ! self::is_companion_managed() || \Ryochess_Modules::is_active( self::companion_slug() );
	}

	/** Feature slug in the host: `newsletters` now, `newsletter` in releases before the rename. */
	private static function companion_slug() {
		return isset( \Ryochess_Modules::PLUGIN_MODULES['newsletters'] ) ? 'newsletters' : 'newsletter';
	}

	private static function is_companion_managed() {
		return isset( \Ryochess_Modules::PLUGIN_MODULES['newsletters'] ) || isset( \Ryochess_Modules::PLUGIN_MODULES['newsletter'] );
	}

	public static function guard_legacy_module() {
		if ( ! LetterRip_Legacy::state() || ! class_exists( '\Ryochess_Modules' ) || self::is_companion_managed() ||
			! isset( \Ryochess_Modules::manifests()['newsletter'] ) ) {
			return;
		}

		// Older hosts have no module-resolution filter, but read their choice
		// through get_option() before loading any module's bootstrap.
		$option = \Ryochess_Modules::OPTION_ACTIVE;
		add_filter( "option_{$option}", array( __CLASS__, 'exclude_legacy_module' ), PHP_INT_MAX );
		add_filter( "default_option_{$option}", array( __CLASS__, 'exclude_legacy_module' ), PHP_INT_MAX );
		add_filter( "pre_update_option_{$option}", array( __CLASS__, 'exclude_legacy_choice' ), PHP_INT_MAX );
		add_action( 'admin_notices', array( __CLASS__, 'features_notice' ) );
	}

	public static function exclude_legacy_module( $choice ) {
		if ( ! is_array( $choice ) && 'pro' === \Ryochess_Modules::tier() ) {
			// Pro normally enables every available module when no choice is stored.
			$choice = array_keys( \Ryochess_Modules::manifests() );
		}
		return self::exclude_legacy_choice( $choice );
	}

	public static function exclude_legacy_choice( $choice ) {
		if ( ! is_array( $choice ) ) {
			return $choice;
		}
		return array_values(
			array_filter(
				$choice,
				static function ( $slug ) {
					return 'newsletter' !== $slug;
				}
			)
		);
	}

	public static function features_notice() {
		global $plugin_page;
		if ( \Ryochess_Modules::PAGE_SLUG !== $plugin_page || ! current_user_can( \Ryochess_Modules::CAPABILITY ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'The old newsletter module stays off after migration.', 'letterrip' ) . '</p></div>';
	}
}
