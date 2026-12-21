<?php
/**
 * Public links and signup forms from a migrated Ryō Chess Newsletter.
 *
 * @package LetterRip
 */

namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Legacy {
	const OPTION = 'letterrip_ryochess_migration';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'signup_aliases' ), 20 );
		if ( ! self::state() ) {
			return;
		}

		$routes = array(
			LetterRip_Signup::LEGACY_ACTION  => array( LetterRip_Signup::class, 'handle_legacy' ),
			'ryochess_newsletter_unsub'       => array( LetterRip_Unsubscribe::class, 'handle' ),
			'ryochess_newsletter_confirm'     => array( LetterRip_Confirm::class, 'handle' ),
			'ryochess_newsletter_reason'      => array( LetterRip_Unsub_Reasons::class, 'handle_reason' ),
			'ryochess_newsletter_resubscribe' => array( LetterRip_Unsub_Reasons::class, 'handle_resubscribe' ),
			'ryochess_newsletter_open'        => array( LetterRip_Tracking::class, 'handle_open' ),
			'ryochess_newsletter_click'       => array( LetterRip_Tracking::class, 'handle_click' ),
		);
		foreach ( $routes as $action => $callback ) {
			add_action( 'admin_post_' . $action, $callback );
			add_action( 'admin_post_nopriv_' . $action, $callback );
		}
	}

	public static function state() {
		return (array) get_option( self::OPTION, array() );
	}

	public static function archived_profile( $email ) {
		global $wpdb;
		if ( ! LetterRip_Legacy::state() ) {
			return null;
		}
		$table = $wpdb->prefix . 'ryochess_newsletter_subscribers';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Retained tables may have been deliberately removed.
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $wpdb->last_error ) {
			return new \WP_Error( 'letterrip_legacy_profile' );
		}
		if ( ! $exists ) {
			return null;
		}
		// Older source schemas may omit optional fields. Callers select the fields they need.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Look up the archive by the requested email, never by current subscriber ID.
		$legacy = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', $table, $email ), ARRAY_A );
		if ( $wpdb->last_error ) {
			return new \WP_Error( 'letterrip_legacy_profile' );
		}
		return $legacy && LetterRip_Rules::normalize_email( $legacy['email'] ) === $email ? $legacy : null;
	}

	public static function signup_aliases() {
		if ( ! shortcode_exists( 'ryochess_newsletter_signup' ) ) {
			add_shortcode( 'ryochess_newsletter_signup', array( LetterRip_Signup_Form::class, 'shortcode' ) );
		}
		$registry = \WP_Block_Type_Registry::get_instance();
		$signup   = $registry->get_registered( 'letterrip/signup' );
		if ( ! $signup || $registry->is_registered( 'ryochess/newsletter-signup' ) ) {
			return;
		}
		$script = 'letterrip-legacy-signup-editor';
		wp_register_script(
			$script,
			LETTERRIP_URL . 'block/legacy-editor.js',
			$signup->editor_script_handles,
			LETTERRIP_VERSION,
			true
		);
		register_block_type(
			'ryochess/newsletter-signup',
			array(
				'api_version'           => $signup->api_version,
				'title'                 => __( 'Newsletter signup (legacy)', 'letterrip' ),
				'category'              => $signup->category,
				'icon'                  => $signup->icon,
				// Preserve the old field selections on saved Ryō Chess blocks.
				'attributes'            => $signup->attributes + array(
					'chesscom_username' => array( 'type' => 'boolean', 'default' => false ),
					'lichess_username'  => array( 'type' => 'boolean', 'default' => false ),
				),
				'supports'              => array( 'inserter' => false ) + $signup->supports,
				'editor_script_handles' => array( $script ),
				'style_handles'         => $signup->style_handles,
				'render_callback'       => array( LetterRip_Signup_Form::class, 'block' ),
			)
		);
	}

}
