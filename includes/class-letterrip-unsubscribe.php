<?php
/**
 * One-click unsubscribe. The link in every message carries the subscriber's token;
 * no login is needed. A GET only asks: a mail scanner that opens the link changes
 * nothing, and the person selects a button that posts the token back. The
 * List-Unsubscribe-Post one-click request from a mail client (RFC 8058) posts
 * List-Unsubscribe=One-Click and gets a bare 200.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Unsubscribe {

	public static function init() {
		add_action( 'admin_post_nopriv_' . LetterRip_Sender::UNSUB_ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_' . LetterRip_Sender::UNSUB_ACTION, array( __CLASS__, 'handle' ) );
	}

	/** Unsubscribe the subscriber that owns the token. Returns the notification code. */
	public static function process( $token ) {
		$subscriber = LetterRip_Subscribers::find_by_token( $token );
		if ( ! $subscriber ) {
			return 'unsubscribe_bad';
		}
		if ( LetterRip_Rules::STATUS_UNSUBSCRIBED === $subscriber['status'] ) {
			LetterRip_Subscribers::clear_reopen( (int) $subscriber['id'], $subscriber['token'] ); // Cancels a re-subscribe request. A reason already given is kept.
			LetterRip_Merge::note_opt_out( (int) $subscriber['id'] );
		} else {
			if ( ! LetterRip_Subscribers::set_status( (int) $subscriber['id'], LetterRip_Rules::STATUS_UNSUBSCRIBED, $subscriber['token'] ) ) {
				$current = LetterRip_Subscribers::find_by_token( $token );
				return $current && LetterRip_Rules::STATUS_UNSUBSCRIBED === $current['status'] ? 'unsubscribed' : 'unsubscribe_bad';
			}
			LetterRip_Events::record_exit( 'unsubscribe', (int) $subscriber['id'] );
		}
		return 'unsubscribed';
	}

	/** What a GET shows. Changes nothing. unsubscribe_ask = show the button. */
	public static function ask( $token ) {
		$subscriber = LetterRip_Subscribers::find_by_token( $token );
		if ( ! $subscriber ) {
			return 'unsubscribe_bad';
		}
		return LetterRip_Rules::STATUS_UNSUBSCRIBED === $subscriber['status'] ? 'unsubscribed' : 'unsubscribe_ask';
	}

	public static function ask_html( $token ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( LetterRip_Sender::UNSUB_ACTION ) . '">'
			. '<input type="hidden" name="t" value="' . esc_attr( $token ) . '">'
			. '<p>' . esc_html__( 'Select the button to stop newsletters to this address.', 'letterrip' ) . '</p>'
			. '<p><button type="submit">' . esc_html__( 'Unsubscribe', 'letterrip' ) . '</button></p></form>';
	}

	/** True for the mail client's one-click post, which wants a bare status and no page. */
	public static function is_one_click( array $req ) {
		return isset( $req['List-Unsubscribe'] ) && 'One-Click' === $req['List-Unsubscribe'];
	}

	public static function handle() {
		$token = isset( $_REQUEST['t'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the credential; mail clients post it without a nonce.
		$post  = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
		$one   = $post && self::is_one_click( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.
		$prior = $post ? LetterRip_Subscribers::find_by_token( $token ) : null;
		$code  = $post ? self::process( $token ) : self::ask( $token );
		if ( $prior ) {
			LetterRip_Lifecycle::goodbye_if_due( $prior, $code, $one );
		}
		if ( $one ) {
			status_header( 'unsubscribed' === $code ? 200 : 400 );
			exit;
		}
		if ( 'unsubscribe_ask' === $code ) {
			wp_die( self::ask_html( $token ), esc_html( get_bloginfo( 'name' ) ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by ask_html().
		}
		$n = LetterRip_Notices::build( $code );
		// An unsubscribed address may say why, or subscribe again (through the confirmation email).
		$more = 'unsubscribed' === $code ? LetterRip_Unsub_Reasons::page_html( $token ) : '';
		wp_die( wp_kses_post( $n['html'] ) . $more, esc_html( get_bloginfo( 'name' ) ), array( 'response' => 'unsubscribed' === $code ? 200 : 400 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the notice is kses-filtered and page_html() escapes every value.
	}
}
