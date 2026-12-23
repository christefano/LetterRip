<?php
/**
 * Newsletter opt-in on Contact Form 7 forms. Add [letterrip_optin] to a form. The hooks never fire without Contact Form 7.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Contact_Form {

	const FIELD = 'letterrip_optin';

	public static function init() {
		add_action( 'wpcf7_init', array( __CLASS__, 'register' ) );
		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'sent' ) );
	}

	public static function register() {
		if ( function_exists( 'wpcf7_add_form_tag' ) ) {
			wpcf7_add_form_tag( self::FIELD, array( __CLASS__, 'box' ) );
		}
	}

	/** The unchecked box. [letterrip_optin "Label"] changes the label. */
	public static function box( $tag = null ) {
		$label = is_object( $tag ) && ! empty( $tag->values[0] ) ? $tag->values[0] : __( 'Subscribe to the newsletter', 'letterrip' );
		return '<span class="letterrip-contact-optin"><label><input type="checkbox" name="' . self::FIELD . '" value="1"> ' . esc_html( $label ) . '</label></span>';
	}

	public static function sent() {
		$submission = class_exists( 'WPCF7_Submission' ) ? \WPCF7_Submission::get_instance() : null;
		if ( $submission ) {
			self::signup( (array) $submission->get_posted_data(), wp_unslash( $_POST ), sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Contact Form 7 checks its own submission.
		}
	}

	/**
	 * Run the usual signup, with confirmation, for a ticked box. The address is your-email,
	 * or the first field with "email" in its name. Returns the notification code, or ''.
	 */
	public static function signup( array $data, array $post, $ip ) {
		if ( empty( $post[ self::FIELD ] ) ) {
			return '';
		}
		$email = $data['your-email'] ?? '';
		foreach ( $email ? array() : $data as $key => $value ) {
			if ( false !== stripos( $key, 'email' ) && is_string( $value ) ) {
				$email = $value;
				break;
			}
		}
		return LetterRip_Signup::process(
			array(
				'email'      => $email,
				'first_name' => (string) ( $data['first-name'] ?? $data['your-name'] ?? '' ),
				'last_name'  => (string) ( $data['last-name'] ?? '' ),
				'rn_source'  => 'contact_form',
			),
			$ip,
			false,
			true
		);
	}
}
