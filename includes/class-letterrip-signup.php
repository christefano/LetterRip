<?php
/**
 * Public signup handler, shared by the block and the shortcode. Order of
 * checks: nonce, honeypot, spam filter, rate
 * limit per IP, address. Every address that passes gets the same answer, so
 * the form never reveals whether an address is already on the list.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Signup {

	const ACTION        = 'letterrip_newsletter_subscribe';
	const NONCE         = 'letterrip_signup';
	const LEGACY_ACTION = 'ryochess_newsletter_subscribe';
	const LEGACY_NONCE  = 'ryochess_newsletter_signup';

	public static function init() {
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/** Retry deferred mail both on shutdown and from the background worker. */
	public static function flush_mail() {
		if ( ! LetterRip_Lock::acquire( 'confirmations' ) ) {
			return;
		}
		try {
			$start = microtime( true );
			foreach ( LetterRip_Subscribers::confirmations_due() as $row ) {
				if ( microtime( true ) - $start >= LetterRip_Rules::NEWSLETTER_TIME_BUDGET || ! LetterRip_Lock::owns( 'confirmations' ) ) {
					break;
				}
				if ( 'confirm' !== LetterRip_Signup_Rules::confirm_plan( $row['status'], LetterRip_Signup_Rules::reopen_ts( $row['reopen_requested_at'] ) ) ) {
					LetterRip_Subscribers::confirmation_due( $row, null );
					continue;
				}
				$sent = LetterRip_Confirm::send_mail( $row );
				if ( LetterRip_Sender::deferred() ) {
					LetterRip_Subscribers::confirmation_due( $row, max( time() + 60, LetterRip_Rate::next_slot() + 5 ), (int) $row['confirm_attempts'] );
					break;
				}
				$attempts = (int) $row['confirm_attempts'] + 1;
				LetterRip_Subscribers::confirmation_due( $row, $sent || $attempts >= 3 ? null : time() + 300 * $attempts, $sent || $attempts >= 3 ? 0 : $attempts );
			}
		} finally {
			LetterRip_Lock::release( 'confirmations' );
		}
	}

	public static function queue_confirmation( array $row ) {
		if ( ! empty( $row['confirm_due'] ) ) {
			return true;
		}
		$queued = LetterRip_Subscribers::confirmation_due( $row, time() );
		if ( $queued ) {
			add_action( 'shutdown', array( __CLASS__, 'flush_mail' ), 9 );
		}
		return $queued;
	}

	/**
	 * Run one signup. Returns the notification code.
	 *
	 * @param array  $req    Unslashed request values.
	 * @param string $ip     The client address, for the rate limit.
	 * @param bool   $legacy Whether the server dispatched the migrated signup action.
	 * @param bool   $verified Whether a host form (contact form, checkout) already checked the request.
	 */
	public static function process( array $req, $ip, $legacy = false, $verified = false ) {
		$nonce_action = $legacy ? self::LEGACY_NONCE : self::NONCE;
		if ( ! $verified && is_user_logged_in() && ( ! isset( $req['_wpnonce'] ) || ! is_string( $req['_wpnonce'] ) || ! wp_verify_nonce( $req['_wpnonce'], $nonce_action ) ) ) {
			return 'signup_expired';
		}
		if ( ! LetterRip_Signup_Rules::honeypot_clear( $req ) ) {
			return 'signup_check'; // A bot sees the same answer and nothing is saved.
		}
		if ( LetterRip_Legacy::state() && ! apply_filters( 'ryochess_newsletter_signup_allowed', true, $req ) ) {
			return 'signup_spam';
		}
		/**
		 * Spam check. Return false to refuse the signup. A captcha or firewall plugin can answer here.
		 *
		 * @param bool  $allowed Default true.
		 * @param array $req     The request values.
		 */
		if ( ! apply_filters( 'letterrip_newsletter_signup_allowed', true, $req ) ) {
			return 'signup_spam';
		}
		$rate_key = 'letterrip_nl_rate_' . md5( LetterRip_Signup_Rules::rate_subject( (string) $ip ) );
		$count    = (int) get_transient( $rate_key );
		if ( ! LetterRip_Signup_Rules::within_rate( $count ) ) {
			return 'signup_throttled';
		}
		set_transient( $rate_key, $count + 1, LetterRip_Signup_Rules::RATE_WINDOW );
		$email = LetterRip_Rules::normalize_email( isset( $req['email'] ) ? $req['email'] : '' );
		if ( '' === $email ) {
			return 'signup_invalid';
		}
		$fields = array( 'email' => $email );
		foreach ( array_keys( LetterRip_Signup_Rules::optional_fields() ) as $key ) {
			$fields[ $key ] = isset( $req[ $key ] ) && is_string( $req[ $key ] ) ? $req[ $key ] : '';
		}
		$values = LetterRip_Signup_Form::submitted_values( $req );
		if ( ! $verified && ! LetterRip_Field_Validation::has_required_values( $fields + $values, LetterRip_Custom_Fields::required_fields() ) ) {
			return 'signup_required';
		}
		$context  = LetterRip_Signup_Form::context( $req );
		$options  = LetterRip_Signup_Form::form_options( $req );
		if ( $verified && isset( $req['rn_tags'] ) ) {
			$context['tags'] .= ',' . $req['rn_tags'];
		}
		$ticked   = isset( $req['rn_consent'] ) && is_array( $req['rn_consent'] ) ? array_map( 'intval', $req['rn_consent'] ) : array();
		if ( array_diff( array_keys( $options['consent'] ), $ticked ) ) {
			return 'signup_consent';
		}
		$chosen           = isset( $req['rn_topics'] ) && is_array( $req['rn_topics'] ) ? array_filter( $req['rn_topics'], 'is_string' ) : array();
		$context['tags'] .= ',' . implode( ',', array_intersect( array_map( 'trim', explode( ',', $options['choices'] ) ), $chosen ) );
		$source   = LetterRip_Signup_Rules::source_key( isset( $req['rn_source'] ) ? $req['rn_source'] : '' ) . ( $context['post'] ? ':' . $context['post'] : '' );
		$fields['tags'] = LetterRip_Settings::signup_tag() . ',' . $context['tags'];
		self::subscribe( $fields, $values, $source, implode( ' ', $options['consent'] ) );
		return LetterRip_Settings::double_opt_in() ? 'signup_check' : 'signup_done';
	}

	/**
	 * Add or confirm one checked address. The signup form and the REST API share it.
	 * An opted-out address only gets a confirmation email, and a bounced one gets nothing.
	 *
	 * @param array  $fields  A valid email, first_name, last_name, phone, tags.
	 * @param array  $values  Custom field values.
	 * @param string $source  Where the signup came from.
	 * @param string $agreed  Wording of the consent boxes the person ticked.
	 * @return array{plan: string, id: int, mailed: bool} The repeat_plan() that ran, the subscriber (0 when it failed), and whether an email was queued.
	 */
	public static function subscribe( array $fields, array $values, $source, $agreed = '' ) {
		$email    = $fields['email'];
		$mailed   = false;
		$existing = LetterRip_Subscribers::find_by_email( $email );
		$opt_in   = LetterRip_Settings::double_opt_in();
		$plan     = LetterRip_Signup_Rules::repeat_plan( $existing ? $existing['status'] : '', $opt_in );
		if ( 'create' === $plan || 'create_subscribed' === $plan ) {
			$fields['tags'] = LetterRip_Rules::normalize_tags( $fields['tags'] );
			$status         = 'create' === $plan ? LetterRip_Rules::STATUS_PENDING : LetterRip_Rules::STATUS_SUBSCRIBED;
			$id             = LetterRip_Custom_Fields::add_subscriber( $fields, $values, $status, $source );
			if ( $id > 0 && '' !== $agreed ) {
				LetterRip_Subscribers::agreed_to( $id, $agreed );
			}
			$existing       = $id > 0 ? LetterRip_Subscribers::get( $id ) : null;
			if ( $id > 0 && LetterRip_Rules::STATUS_SUBSCRIBED === $status ) {
				do_action( 'letterrip_subscription_active', $id, $source );
			}
		} elseif ( 'subscribe' === $plan ) {
			if ( LetterRip_Subscribers::confirm( $existing, $source ) ) {
				do_action( 'letterrip_subscription_active', (int) $existing['id'], $source );
			}
		}
		// With confirmation off only a reopened opt-out is mailed. The answer stays the same for every address.
		// A reopen never changes the status: the row stays unsubscribed until the person selects the
		// button in the email. The request time is saved only when a mail goes out, so the window
		// always starts at the newest mail.
		if ( $existing && 'none' !== $plan && ( $opt_in || 'reopen' === $plan ) ) {
			$cool_key = 'letterrip_nl_cool_' . md5( $email );
			if ( ! get_transient( $cool_key ) ) {
				if ( 'reopen' === $plan ) {
					LetterRip_Subscribers::request_reopen( (int) $existing['id'] );
					LetterRip_Events::record( 'return_request', (int) $existing['id'], 0, $source );
					$existing = LetterRip_Subscribers::get( (int) $existing['id'] );
				}
				if ( $existing && self::queue_confirmation( $existing ) ) {
					$mailed = true;
					set_transient( $cool_key, 1, LetterRip_Signup_Rules::MAIL_COOLDOWN );
				}
			}
		}
		return array(
			'plan'   => $plan,
			'id'     => $existing ? (int) $existing['id'] : 0,
			'mailed' => $mailed,
		);
	}

	/** Public signup is intentionally callable by guests. Reject cross-origin browser posts. */
	private static function same_site_submission() {
		if ( 'cross-site' === ( $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '' ) ) {
			return false;
		}
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? wp_unslash( $_SERVER['HTTP_ORIGIN'] ) : '';
		if ( '' === $origin ) {
			return true;
		}
		$parts = wp_parse_url( $origin );
		foreach ( array( home_url(), site_url() ) as $url ) {
			$site = wp_parse_url( $url );
			if ( isset( $parts['host'], $parts['scheme'], $site['host'], $site['scheme'] ) && 0 === strcasecmp( $parts['host'], $site['host'] ) && $parts['scheme'] === $site['scheme'] && ( $parts['port'] ?? null ) === ( $site['port'] ?? null ) ) {
				return true;
			}
		}
		return false;
	}

	public static function handle() {
		self::handle_submission( false );
	}

	public static function handle_legacy() {
		self::handle_submission( true );
	}

	private static function handle_submission( $legacy ) {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! self::same_site_submission() ) {
			wp_die( esc_html__( 'Submit the signup form from this site.', 'letterrip' ), '', array( 'response' => 403 ) );
		}
		$req = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked inside process().
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip   = self::client_ip( $ip );
		$code = self::process( (array) $req, $ip, $legacy );
		$back = wp_get_referer();
		$back = $back ? $back : home_url( '/' );
		$back = remove_query_arg( array( LetterRip_Notices::PARAM, 'n1', 'n2', 'n3' ), $back );
		$to = LetterRip_Signup_Form::form_options( (array) $req )['redirect'];
		if ( $to && in_array( $code, array( 'signup_check', 'signup_done' ), true ) ) {
			wp_safe_redirect( $to );
		} else {
			wp_safe_redirect( add_query_arg( LetterRip_Notices::query( $code ), $back ) . '#letterrip-newsletter-signup' );
		}
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request(); // The visitor has the answer. The queued mail goes out on shutdown.
		}
		exit;
	}

	private static function client_ip( $remote_addr ) {
		// An explicit LetterRip callback takes precedence even if it keeps REMOTE_ADDR.
		if ( LetterRip_Legacy::state() && false === has_filter( 'letterrip_newsletter_client_ip' ) ) {
			return (string) apply_filters( 'ryochess_newsletter_client_ip', $remote_addr );
		}
		/**
		 * The client address for the rate limit. A site behind a trusted proxy returns the real
		 * address here. X-Forwarded-For is never read by default: a visitor can forge it.
		 *
		 * @param string $remote_addr The REMOTE_ADDR value.
		 */
		return (string) apply_filters( 'letterrip_newsletter_client_ip', $remote_addr );
	}
}
