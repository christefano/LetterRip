<?php
/**
 * What the public unsubscribe page offers after an address is unsubscribed: an
 * optional reason, and a "Subscribed by mistake?" button. Both carry the
 * subscriber's token, as the unsubscribe link does (the token is the credential).
 *
 * Feedback is optional and never changes the status. The re-subscribe
 * button never subscribes anyone: it mails the confirmation link through the same
 * reopen path as a repeat signup (Subscribers::request_reopen and the reopen
 * plan in Signup_Rules::repeat_plan), so the address stays unsubscribed until the
 * button in that email is selected.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Unsub_Reasons {

	const REASON_ACTION = 'letterrip_newsletter_reason';
	const RESUB_ACTION  = 'letterrip_newsletter_resubscribe';
	const NOTE_MAX      = 255;

	public static function init() {
		foreach ( array(
			self::REASON_ACTION => 'handle_reason',
			self::RESUB_ACTION  => 'handle_resubscribe',
		) as $action => $method ) {
			add_action( 'admin_post_nopriv_' . $action, array( __CLASS__, $method ) );
			add_action( 'admin_post_' . $action, array( __CLASS__, $method ) );
		}
	}

	/** Reason key => label, in page order. */
	public static function reasons() {
		return array(
			'too_many'     => __( 'Too many emails', 'letterrip' ),
			'not_relevant' => __( 'Not relevant', 'letterrip' ),
			'never_signed' => __( 'Never signed up', 'letterrip' ),
			'other'        => __( 'Other', 'letterrip' ),
		);
	}

	public static function valid_reason( $key ) {
		return is_string( $key ) && isset( self::reasons()[ $key ] );
	}

	/** Trim the required comment to NOTE_MAX characters on one line. */
	public static function clean_note( $note ) {
		$note = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $note ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $note, 0, self::NOTE_MAX ) : substr( $note, 0, self::NOTE_MAX );
	}

	/** Save the reason for the subscriber that owns the token. Returns the notification code. */
	public static function save_reason( $token, $reason, $note ) {
		$subscriber = LetterRip_Subscribers::find_by_token( $token );
		if ( ! $subscriber || LetterRip_Rules::STATUS_UNSUBSCRIBED !== $subscriber['status'] ) {
			return 'reason_bad';
		}
		if ( ! self::valid_reason( $reason ) ) {
			return 'reason_none';
		}
		$note = self::clean_note( $note );
		if ( '' === $note ) {
			return 'reason_note_required';
		}
		return LetterRip_Subscribers::set_unsub_reason( (int) $subscriber['id'], $reason, $note ) ? 'reason_saved' : 'reason_failed';
	}

	/**
	 * Mail the confirmation link to an unsubscribed address, through the reopen path.
	 * The status is not changed here. Returns the notification code.
	 */
	public static function resubscribe( $token ) {
		$subscriber = LetterRip_Subscribers::find_by_token( $token );
		if ( ! $subscriber || 'reopen' !== LetterRip_Signup_Rules::repeat_plan( $subscriber['status'], true ) ) {
			return 'resub_bad';
		}
		$cool_key = 'letterrip_nl_cool_' . md5( $subscriber['email'] );
		if ( get_transient( $cool_key ) ) {
			return 'resub_sent';
		}
		if ( ! LetterRip_Subscribers::request_reopen( (int) $subscriber['id'] ) ) {
			return 'resub_failed';
		}
		$row = LetterRip_Subscribers::get( (int) $subscriber['id'] );
		if ( ! $row || ! LetterRip_Signup::queue_confirmation( $row ) ) {
			return 'resub_failed';
		}
		set_transient( $cool_key, 1, LetterRip_Signup_Rules::MAIL_COOLDOWN );
		return 'resub_sent';
	}

	public static function resubscribe_url( $token ) {
		return add_query_arg(
			array(
				'action' => self::RESUB_ACTION,
				't'      => $token,
			),
			admin_url( 'admin-post.php' )
		);
	}

	/** The reason form and the re-subscribe button, shown under the "unsubscribed" notification. */
	public static function page_html( $token ) {
		$url  = esc_url( admin_url( 'admin-post.php' ) );
		$tok  = '<input type="hidden" name="t" value="' . esc_attr( $token ) . '">';
		$out  = '<form method="post" action="' . $url . '"><input type="hidden" name="action" value="' . esc_attr( self::REASON_ACTION ) . '">' . $tok;
		$out .= '<fieldset><legend>' . esc_html__( 'Unsubscribe feedback (optional)', 'letterrip' ) . '</legend>';
		foreach ( self::reasons() as $key => $label ) {
			$out .= '<p><label><input type="radio" name="reason" required value="' . esc_attr( $key ) . '"> ' . esc_html( $label ) . '</label></p>';
		}
		$out  .= '<p><label for="rn-unsub-note">' . esc_html__( 'Reason details (required)', 'letterrip' ) . '</label><br><textarea id="rn-unsub-note" name="note" rows="3" maxlength="' . (int) self::NOTE_MAX . '" required></textarea></p>';
		$out  .= '</fieldset><p><button type="submit">' . esc_html__( 'Send', 'letterrip' ) . '</button></p></form>';
		$intro = __( 'Subscribed by mistake? Subscribe again.', 'letterrip' ) . ' ' . __( 'A confirmation email is sent first. The address stays unsubscribed until the link in it is confirmed.', 'letterrip' );
		return $out . self::resubscribe_form( $token, $intro );
	}

	private static function resubscribe_form( $token, $intro ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::RESUB_ACTION ) . '">'
			. '<input type="hidden" name="t" value="' . esc_attr( $token ) . '">'
			. '<p>' . esc_html( $intro ) . '</p>'
			. '<p><button type="submit">' . esc_html__( 'Subscribe again', 'letterrip' ) . '</button></p></form>';
	}

	/** Opening the email link displays a form. Only the form POST can request mail. */
	public static function resubscribe_page( $token ) {
		$subscriber = LetterRip_Subscribers::find_by_token( $token );
		if ( $subscriber && LetterRip_Rules::STATUS_SUBSCRIBED === $subscriber['status'] ) {
			return '<p>' . esc_html__( 'This address is already subscribed.', 'letterrip' ) . '</p>';
		}
		return $subscriber && LetterRip_Rules::STATUS_UNSUBSCRIBED === $subscriber['status'] ? self::resubscribe_form( $token, __( 'A confirmation email starts the subscription after the link is confirmed.', 'letterrip' ) ) : '';
	}

	/** Reason counts for the Subscribers screen: key => number of unsubscribed rows. */
	public static function counts() {
		return LetterRip_Subscribers::unsub_reason_counts();
	}

	public static function handle_reason() {
		$token  = isset( $_POST['t'] ) ? sanitize_text_field( wp_unslash( $_POST['t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the token is the credential, as on the unsubscribe link.
		$reason = isset( $_POST['reason'] ) && is_string( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$note   = isset( $_POST['note'] ) && is_string( $_POST['note'] ) ? wp_unslash( $_POST['note'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_note() strips tags.
		self::finish( self::save_reason( $token, $reason, $note ), 'reason_saved', $token );
	}

	public static function handle_resubscribe() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'post' === $method ) {
			$token = isset( $_POST['t'] ) && is_string( $_POST['t'] ) ? sanitize_text_field( wp_unslash( $_POST['t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the token is the credential.
			self::finish( self::resubscribe( $token ), 'resub_sent', $token );
			return;
		}
		if ( 'get' === $method ) {
			$token = isset( $_GET['t'] ) && is_string( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only landing page.
			$page  = self::resubscribe_page( $token );
			if ( '' !== $page ) {
				wp_die( $page, esc_html__( 'Resubscribe', 'letterrip' ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- resubscribe_page() escapes its markup.
				return;
			}
		}
		self::finish( 'resub_bad', 'resub_sent', '' );
	}

	/** Print the notification as the whole page. A non-success keeps the forms so the person can try again. */
	protected static function finish( $code, $ok_code, $token ) {
		$n     = LetterRip_Notices::build( $code );
		$retry = in_array( $code, array( 'reason_none', 'reason_note_required', 'reason_failed', 'resub_busy', 'resub_failed' ), true );
		wp_die( wp_kses_post( $n['html'] ) . ( $retry ? self::page_html( $token ) : '' ), esc_html( get_bloginfo( 'name' ) ), array( 'response' => $code === $ok_code ? 200 : 400 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the notice is kses-filtered and page_html() escapes every value.
	}
}
