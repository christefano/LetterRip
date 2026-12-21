<?php
/** Validation of administrator-defined subscriber field keys and values. */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Field_Validation {
	/** Built-in subscriber columns and form controls cannot become custom keys. */
	const RESERVED = array(
		'id', 'email', 'first_name', 'last_name', 'phone', 'note', 'tags', 'status',
		'consent', 'consent_at', 'consent_source', 'token', 'reopen_requested_at',
		'confirm_due', 'confirm_attempts', 'unsub_reason', 'unsub_note', 'created_at',
		'action', '_wpnonce', '_wp_http_referer', 'custom_fields', 'field_email', 'field_inherited', 'letterrip_spreadsheet_safe',
	);

	public static function valid_key( $key ) {
		return is_string( $key ) && 1 === preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $key ) && ! in_array( $key, self::RESERVED, true );
	}

	/** Reject malformed or unknown fields instead of silently dropping them. */
	public static function valid_values( $values, array $definitions ) {
		if ( ! is_array( $values ) ) {
			return false;
		}
		foreach ( $values as $key => $value ) {
			if ( ! is_string( $key ) || ! isset( $definitions[ $key ] ) || ! is_string( $value ) ) {
				return false;
			}
		}
		return true;
	}
	public static function has_required_values( array $values, array $required ) {
		foreach ( array_keys( $required ) as $key ) {
			$value = $values[ $key ] ?? null;
			if ( ! is_string( $value ) || 1 !== preg_match( '/[^\s\p{Z}\x{FEFF}]/u', sanitize_text_field( $value ) ) ) {
				return false;
			}
		}
		return true;
	}

	public static function enqueue() {
		wp_enqueue_script( 'letterrip-required-fields', LETTERRIP_URL . 'assets/js/required-fields.js', array(), filemtime( LETTERRIP_PATH . 'assets/js/required-fields.js' ), true );
		wp_localize_script( 'letterrip-required-fields', 'letterripRequiredFields', array( 'message' => __( 'Complete this field.', 'letterrip' ) ) );
	}

	public static function required_label( $label ) {
		// Some clubs include "(optional)" in the saved field label.
		$label = preg_replace( '/\s*\(optional\)\s*$/i', '', $label );
		/* translators: %s is the field label. */
		return sprintf( __( '%s (required)', 'letterrip' ), $label );
	}

	/** Copy archived handles only for an exact normalized email match. Existing keys, including cleared values, win. */
	public static function merge_legacy( array $current, array $legacy, array $values, array $definitions ) {
		$email = LetterRip_Rules::normalize_email( $current['email'] ?? '' );
		if ( '' === $email || $email !== LetterRip_Rules::normalize_email( $legacy['email'] ?? '' ) ) {
			return $values;
		}
		foreach ( array( 'chesscom_username', 'lichess_username' ) as $key ) {
			if ( isset( $definitions[ $key ] ) && ! array_key_exists( $key, $values ) && isset( $legacy[ $key ] ) && is_string( $legacy[ $key ] ) ) {
				$value = sanitize_text_field( $legacy[ $key ] );
				if ( '' !== $value ) {
					$values[ $key ] = $value;
				}
			}
		}
		return $values;
	}

}
