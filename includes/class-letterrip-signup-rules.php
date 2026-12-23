<?php
/**
 * Newsletter signup rules that need no WordPress: which optional fields a form
 * shows, the honeypot, the per-address rate limit, what a repeat signup does,
 * and what a confirm link may change. Tested in tests/rules-unit.php.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Signup_Rules {

	/** Signups one IP address may post in one window. */
	const RATE_LIMIT  = 5;
	const RATE_WINDOW = 900;
	/** Seconds before the same address gets another confirmation mail. */
	const MAIL_COOLDOWN = 600;
	/** Seconds a reopen request lets the confirm link subscribe an unsubscribed address. */
	const REOPEN_WINDOW = 604800;
	const HONEYPOT      = 'rn_website';
	const SOURCES       = array( 'block', 'shortcode', 'registration', 'widget', 'contact_form', 'checkout' );

	/** Optional field key => label. Email is always required and is not listed. */
	public static function optional_fields() {
		return array(
			'first_name' => __( 'First name', 'letterrip' ),
			'last_name'  => __( 'Last name', 'letterrip' ),
			'phone'      => __( 'Phone number', 'letterrip' ),
		);
	}

	/**
	 * Clean block or shortcode attributes into one shape. A field is on only
	 * for a true-like value ("1", "true", "yes", "on", true).
	 *
	 * @return array{fields: string[], labels_inside: bool, button_inline: bool, button: string}
	 */
	public static function normalize_atts( $atts ) {
		$atts   = is_array( $atts ) ? $atts : array();
		$fields = array();
		foreach ( array_keys( self::optional_fields() ) as $key ) {
			if ( isset( $atts[ $key ] ) && self::truthy( $atts[ $key ] ) ) {
				$fields[] = $key;
			}
		}
		$button = isset( $atts['button'] ) && is_string( $atts['button'] ) ? trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $atts['button'] ) ) ) : '';
		return array(
			'fields'        => $fields,
			'labels_inside' => ! empty( $atts['labels_inside'] ) && self::truthy( $atts['labels_inside'] ),
			'button_inline' => ! empty( $atts['button_inline'] ) && self::truthy( $atts['button_inline'] ),
			'button' => '' !== $button ? mb_substr( $button, 0, 40 ) : __( 'Subscribe', 'letterrip' ),
			'tags'   => LetterRip_Rules::normalize_tags( isset( $atts['topics'] ) && is_string( $atts['topics'] ) ? $atts['topics'] : ( isset( $atts['tags'] ) && is_string( $atts['tags'] ) ? $atts['tags'] : '' ) ),
		);
	}

	public static function truthy( $v ) {
		return true === $v || ( is_scalar( $v ) && in_array( strtolower( trim( (string) $v ) ), array( '1', 'true', 'yes', 'on' ), true ) );
	}

	public static function source_key( $raw ) {
		return in_array( $raw, self::SOURCES, true ) ? 'signup_' . $raw : 'signup_block';
	}

	/** A person leaves the hidden field empty. Anything in it is a bot. */
	public static function honeypot_clear( array $req ) {
		return ! isset( $req[ self::HONEYPOT ] ) || '' === trim( (string) $req[ self::HONEYPOT ] );
	}

	/** True while this IP has posts left in the window. $count is the number already made. */
	public static function within_rate( $count ) {
		return (int) $count < self::RATE_LIMIT;
	}

	/**
	 * The key the rate limit counts. An IPv4 address counts as itself. An IPv6 address counts as its
	 * /64, because one subscriber holds a whole /64 and can rotate through it. Anything else is kept as is.
	 */
	public static function rate_subject( $ip ) {
		$ip = trim( (string) $ip );
		if ( false === strpos( $ip, ':' ) || ! function_exists( 'inet_pton' ) ) {
			return $ip;
		}
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a bad address returns false.
		if ( false === $bin || 16 !== strlen( $bin ) ) {
			return $ip;
		}
		return bin2hex( substr( $bin, 0, 8 ) ) . '/64';
	}

	/**
	 * What a signup for an address already on the list does.
	 * create = new pending subscriber and mail. resend = mail again (pending or
	 * imported). reopen = an unsubscribed address signs up again: the row stays
	 * unsubscribed, the reopen request time is saved, and the confirm link is
	 * mailed. none = already subscribed or bounced, nothing happens. With
	 * double opt-in off: create_subscribed and subscribe save a subscribed
	 * subscriber with no mail. An unsubscribed address still reopens the same
	 * way, because anyone can type it and an opt-out is never undone without a
	 * click from that inbox. The public answer is the same for every outcome.
	 */
	public static function repeat_plan( $status, $double_opt_in = true ) {
		if ( ! $double_opt_in ) {
			// Confirmation is off: a signup subscribes at once, except for a bounced or unsubscribed address.
			if ( '' === $status ) {
				return 'create_subscribed';
			}
			if ( LetterRip_Rules::STATUS_UNSUBSCRIBED === $status ) {
				return 'reopen';
			}
			return LetterRip_Rules::STATUS_BOUNCED === $status || LetterRip_Rules::STATUS_SUBSCRIBED === $status ? 'none' : 'subscribe';
		}
		switch ( $status ) {
			case '':
				return 'create';
			case LetterRip_Rules::STATUS_PENDING:
			case LetterRip_Rules::STATUS_IMPORTED:
				return 'resend';
			case LetterRip_Rules::STATUS_UNSUBSCRIBED:
				return 'reopen';
		}
		return 'none';
	}

	/**
	 * What a confirm link does. A link for a bounced subscriber never
	 * re-subscribes anyone. An unsubscribed subscriber confirms only within
	 * REOPEN_WINDOW of a repeat signup, so a stale link stays dead.
	 *
	 * @param string   $status    The subscriber's status.
	 * @param int|null $reopen_ts Unix time of the reopen request, or null for none.
	 * @param int|null $now       Unix time now (tests pass one).
	 */
	public static function confirm_plan( $status, $reopen_ts = null, $now = null ) {
		if ( LetterRip_Rules::STATUS_SUBSCRIBED === $status ) {
			return 'already';
		}
		if ( in_array( $status, array( LetterRip_Rules::STATUS_PENDING, LetterRip_Rules::STATUS_IMPORTED ), true ) ) {
			return 'confirm';
		}
		if ( LetterRip_Rules::STATUS_UNSUBSCRIBED === $status && self::reopen_open( $reopen_ts, $now ) ) {
			return 'confirm';
		}
		return 'refuse';
	}

	/** True when a reopen request exists, is not in the future, and is younger than REOPEN_WINDOW. */
	public static function reopen_open( $reopen_ts, $now = null ) {
		if ( null === $reopen_ts || ! is_numeric( $reopen_ts ) || (int) $reopen_ts <= 0 ) {
			return false;
		}
		$now = null === $now ? time() : (int) $now;
		$age = $now - (int) $reopen_ts;
		return $age >= 0 && $age < self::REOPEN_WINDOW;
	}

	/** A reopen_requested_at column value (UTC, MySQL format) as Unix time, or null. */
	public static function reopen_ts( $value ) {
		if ( null === $value || '' === $value || '0000-00-00 00:00:00' === $value ) {
			return null;
		}
		$ts = strtotime( $value . ' UTC' );
		return false === $ts ? null : $ts;
	}

	/** Subscribers that may get a confirmation mail from the bulk action. */
	public static function needs_confirmation( $status ) {
		return in_array( $status, array( LetterRip_Rules::STATUS_PENDING, LetterRip_Rules::STATUS_IMPORTED ), true );
	}
}
