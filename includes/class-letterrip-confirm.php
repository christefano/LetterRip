<?php
/**
 * Double opt-in: the confirmation mail and the link it carries. The link holds
 * the subscriber's token (no login). Confirming sets subscribed, consent_at, and
 * consent_source. A link for a bounced subscriber does nothing. A link for an
 * unsubscribed subscriber works only within a week of a repeat signup.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Confirm {

	const CONSENT_SOURCE = 'confirm_email';

	public static function init() {
		add_action( 'admin_post_nopriv_' . LetterRip_Sender::CONFIRM_ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_' . LetterRip_Sender::CONFIRM_ACTION, array( __CLASS__, 'handle' ) );
	}

	/** Make a confirmation credential distinct from the permanent opt-out token. */
	public static function credential( array $subscriber ) {
		$expiry = time() + 7 * DAY_IN_SECONDS;
		return $subscriber['token'] . '.' . $expiry . '.' . self::signature( $subscriber, $expiry );
	}

	private static function signature( array $row, $expiry ) {
		return wp_hash( implode( '|', array( 'letterrip-confirm', $row['token'], $row['email'], $row['reopen_requested_at'] ?? '', $expiry ) ) );
	}

	private static function subscriber_for_credential( $credential ) {
		if ( ! is_string( $credential ) || ! preg_match( '/\A([0-9a-f]{32})\.([0-9]{1,12})\.([0-9a-f]+)\z/', $credential, $parts ) || (int) $parts[2] < time() ) {
			return null;
		}
		$row = LetterRip_Subscribers::find_by_token( $parts[1] );
		return $row && hash_equals( self::signature( $row, (int) $parts[2] ), $parts[3] ) ? $row : null;
	}

	public static function process( $token ) {
		$subscriber = self::subscriber_for_credential( $token );
		if ( ! $subscriber ) {
			return 'confirm_bad';
		}
		$plan = self::plan( $subscriber );
		if ( 'already' === $plan ) {
			return 'confirmed';
		}
		if ( 'confirm' !== $plan || ! LetterRip_Subscribers::confirm( $subscriber, self::CONSENT_SOURCE ) ) {
			return 'confirm_bad';
		}
		LetterRip_Events::record( 'confirm', (int) $subscriber['id'] );
		do_action( 'letterrip_subscription_active', (int) $subscriber['id'], self::CONSENT_SOURCE );
		return 'confirmed';
	}

	/**
	 * The link in the email only asks. A mail scanner that opens it changes
	 * nothing: the subscription is saved when the person selects the button,
	 * which posts the same token back.
	 */
	public static function handle() {
		$token = isset( $_REQUEST['t'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the credential, as in a password reset link.
		$post  = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
		if ( is_string( $token ) && preg_match( '/\A[0-9a-f]{32}\z/', $token ) ) {
			$row = LetterRip_Subscribers::find_by_token( $token );
			if ( $row && LetterRip_Signup_Rules::needs_confirmation( $row['status'] ) ) {
				if ( ! $post ) {
					wp_die( self::replacement_form( $token ), esc_html( get_bloginfo( 'name' ) ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Form values escaped by replacement_form().
				}
				$cooldown = 'letterrip_nl_cool_' . md5( $row['email'] );
				if ( get_transient( $cooldown ) || LetterRip_Signup::queue_confirmation( $row ) ) {
					set_transient( $cooldown, 1, LetterRip_Signup_Rules::MAIL_COOLDOWN );
					$notice = LetterRip_Notices::build( 'signup_check' );
					wp_die( wp_kses_post( $notice['html'] ), esc_html( get_bloginfo( 'name' ) ), array( 'response' => 200 ) );
				}
			}
		}
		$code = $post ? self::process( $token ) : self::ask( $token );
		if ( 'confirm_ask' === $code ) {
			wp_die( self::ask_html( $token ), esc_html( get_bloginfo( 'name' ) ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by ask_html().
		}
		$n = LetterRip_Notices::build( $code );
		wp_die( wp_kses_post( $n['html'] ), esc_html( get_bloginfo( 'name' ) ), array( 'response' => 'confirmed' === $code ? 200 : 400 ) );
	}

	private static function replacement_form( $token ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( LetterRip_Sender::CONFIRM_ACTION ) . '">'
			. '<input type="hidden" name="t" value="' . esc_attr( $token ) . '">'
			. '<p>' . esc_html__( 'This link uses the old confirmation format. Request a new email to confirm the subscription.', 'letterrip' ) . '</p>'
			. '<p><button type="submit">' . esc_html__( 'Send a new confirmation email', 'letterrip' ) . '</button></p></form>';
	}

	/** What a GET shows. Changes nothing. confirm_ask = show the button. */
	public static function ask( $token ) {
		$subscriber = self::subscriber_for_credential( $token );
		if ( ! $subscriber ) {
			return 'confirm_bad';
		}
		$plan = self::plan( $subscriber );
		return 'confirm' === $plan ? 'confirm_ask' : ( 'already' === $plan ? 'confirmed' : 'confirm_bad' );
	}

	/** confirm_plan() for one subscriber row, with its reopen request. */
	protected static function plan( array $subscriber ) {
		$reopen = isset( $subscriber['reopen_requested_at'] ) ? LetterRip_Signup_Rules::reopen_ts( $subscriber['reopen_requested_at'] ) : null;
		return LetterRip_Signup_Rules::confirm_plan( $subscriber['status'], $reopen );
	}

	public static function ask_html( $token ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( LetterRip_Sender::CONFIRM_ACTION ) . '">'
			. '<input type="hidden" name="t" value="' . esc_attr( $token ) . '">'
			. '<p>' . esc_html__( 'Select the button to confirm the newsletter subscription for this address.', 'letterrip' ) . '</p>'
			. '<p><button type="submit">' . esc_html__( 'Confirm subscription', 'letterrip' ) . '</button></p></form>';
	}

	/** Mail the confirmation link. True when wp_mail() accepted it. The subject and text come from Settings. */
	public static function send_mail( array $subscriber ) {
		$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$url    = LetterRip_Sender::confirm_url( self::credential( $subscriber ) );
		$m      = LetterRip_Mail_Settings::fill( LetterRip_Mail_Settings::text( 'confirm_subject' ), LetterRip_Mail_Settings::text( 'confirm_body' ), $subscriber, array( 'confirm_url' => $url ) );
		$footer = esc_html__( 'If this was not requested, ignore this message. The address stays off the list.', 'letterrip' );
		$html   = LetterRip_Templates::wrap( $m['html'], $site, $footer );
		$text   = $m['text'] . "\n\n" . __( 'If this was not requested, ignore this message.', 'letterrip' );
		return LetterRip_Sender::deliver( $subscriber['email'], $m['subject'], $html, $text, LetterRip_Mail_Settings::headers() );
	}
}
