<?php
/**
 * Emails and signups that follow one subscriber's own action: the welcome
 * email, the latest issue for a new subscriber, the goodbye email, and the
 * opt-in box on the registration form. Each is off by default (see
 * LetterRip_Mail_Settings). The welcome email and the latest issue are sent
 * once, from a single cron event, and never to an address that is not subscribed.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Lifecycle {

	const WELCOME_HOOK = 'letterrip_newsletter_welcome';
	const LATEST_HOOK  = 'letterrip_newsletter_latest';
	const MAX_TRIES    = 3;

	public static function init() {
		add_action( 'letterrip_subscription_active', array( __CLASS__, 'on_active' ), 10, 2 );
		add_action( self::WELCOME_HOOK, array( __CLASS__, 'send_welcome' ), 10, 2 );
		add_action( self::LATEST_HOOK, array( __CLASS__, 'send_latest' ), 10, 2 );
		add_action( 'register_form', array( __CLASS__, 'register_box' ) );
		add_action( 'user_register', array( __CLASS__, 'on_register' ) );
	}

	/** A subscription became active: queue the welcome email and the latest issue. Imports and bulk consent never reach here. */
	public static function on_active( $subscriber_id, $source = '' ) {
		$id = (int) $subscriber_id;
		if ( $id < 1 ) {
			return;
		}
		if ( LetterRip_Mail_Settings::on( 'welcome' ) ) {
			self::queue( self::WELCOME_HOOK, $id, time() + 15 );
		}
		if ( LetterRip_Mail_Settings::on( 'latest_issue' ) ) {
			self::queue( self::LATEST_HOOK, $id, time() + 90 ); // After the welcome email.
		}
	}

	private static function queue( $hook, $id, $when, $try = 1 ) {
		if ( ! wp_next_scheduled( $hook, array( $id, $try ) ) ) {
			wp_schedule_single_event( (int) $when, $hook, array( $id, $try ) );
		}
	}

	/** After a send that was deferred or failed, ask for another try. */
	private static function again( $hook, $id, $try ) {
		if ( LetterRip_Sender::deferred() ) {
			self::queue( $hook, $id, max( time() + 60, LetterRip_Rate::next_slot() + 5 ), $try );
		} elseif ( $try < self::MAX_TRIES ) {
			self::queue( $hook, $id, time() + 300 * $try, $try + 1 );
		}
	}

	/** The subscriber row, only while it is subscribed. */
	private static function active_row( $id ) {
		$row = LetterRip_Subscribers::get( (int) $id );
		return $row && LetterRip_Rules::STATUS_SUBSCRIBED === $row['status'] ? $row : null;
	}

	public static function send_welcome( $id, $try = 1 ) {
		$id = (int) $id;
		if ( ! LetterRip_Mail_Settings::on( 'welcome' ) || ! self::active_row( $id ) || LetterRip_Events::exists( $id, 'welcome' ) ) {
			return false;
		}
		if ( ! LetterRip_Lock::acquire( 'welcome_' . $id ) ) {
			self::queue( self::WELCOME_HOOK, $id, time() + 60, $try );
			return false;
		}
		try {
			$row = self::active_row( $id );
			if ( ! $row || LetterRip_Events::exists( $id, 'welcome' ) ) {
				return false;
			}
			$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$unsub  = LetterRip_Sender::unsubscribe_url( $row['token'] );
			$m      = LetterRip_Mail_Settings::fill( LetterRip_Mail_Settings::text( 'welcome_subject' ), LetterRip_Mail_Settings::text( 'welcome_body' ), $row );
			$html   = LetterRip_Templates::wrap( $m['html'], $site, LetterRip_Templates::footer( $unsub ) );
			$text   = $m['text'] . "\n\n--\n" . __( 'Unsubscribe: ', 'letterrip' ) . $unsub;
			$sent   = LetterRip_Sender::deliver( $row['email'], $m['subject'], $html, $text, LetterRip_Mail_Settings::headers( $unsub ) );
			if ( $sent ) {
				LetterRip_Events::record( 'welcome', $id ); // Saved even with tracking off: it is what keeps the email to one.
				return true;
			}
			self::again( self::WELCOME_HOOK, $id, (int) $try );
			return false;
		} finally {
			LetterRip_Lock::release( 'welcome_' . $id );
		}
	}

	/** The newest sent or partly sent issue, not in the trash, that the subscriber's tags match. */
	public static function latest_issue_for( array $subscriber ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status IN ('sent', 'partial') AND trashed = 0 ORDER BY id DESC LIMIT 50", LetterRip_Store::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $issue ) {
			if ( LetterRip_Rules::audience_matches( (string) $subscriber['tags'], (string) $issue['target_tag'], (string) ( $issue['exclude_tag'] ?? '' ) ) ) {
				return $issue;
			}
		}
		return null;
	}

	public static function send_latest( $id, $try = 1 ) {
		$id = (int) $id;
		if ( ! LetterRip_Mail_Settings::on( 'latest_issue' ) || ! self::active_row( $id ) ) {
			return false;
		}
		if ( ! LetterRip_Lock::acquire( 'latest_' . $id ) ) {
			self::queue( self::LATEST_HOOK, $id, time() + 60, $try );
			return false;
		}
		try {
			$row   = self::active_row( $id );
			$issue = $row ? self::latest_issue_for( $row ) : null;
			if ( ! $issue || LetterRip_Events::exists( $id, 'sent', (int) $issue['id'] ) || LetterRip_Events::exists( $id, 'latest_issue', (int) $issue['id'] ) ) {
				return false;
			}
			if ( LetterRip_Sender::send( $issue, $row ) ) {
				LetterRip_Events::record( 'latest_issue', $id, (int) $issue['id'] ); // Saved even with tracking off: it keeps the issue to one.
				return true;
			}
			self::again( self::LATEST_HOOK, $id, (int) $try );
			return false;
		} finally {
			LetterRip_Lock::release( 'latest_' . $id );
		}
	}

	/**
	 * The page button unsubscribed an address: send the goodbye email once.
	 * $before is the row as it was before the click. A mail app one-click request
	 * gets no email (RFC 8058), and neither does an address that was not receiving mail.
	 */
	public static function goodbye_if_due( array $before, $code, $one_click ) {
		if ( ! LetterRip_Mail_Settings::on( 'goodbye' ) || $one_click || 'unsubscribed' !== $code ) {
			return false;
		}
		if ( ! in_array( $before['status'], array( LetterRip_Rules::STATUS_SUBSCRIBED, LetterRip_Rules::STATUS_PENDING ), true ) ) {
			return false;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$m    = LetterRip_Mail_Settings::fill( LetterRip_Mail_Settings::text( 'goodbye_subject' ), LetterRip_Mail_Settings::text( 'goodbye_body' ), $before );
		return LetterRip_Sender::deliver( $before['email'], $m['subject'], LetterRip_Templates::wrap( $m['html'], $site, '' ), $m['text'], LetterRip_Mail_Settings::headers() );
	}

	public static function register_box() {
		if ( LetterRip_Mail_Settings::on( 'register_optin' ) ) {
			echo '<p class="letterrip-register-optin"><label><input type="checkbox" name="letterrip_register_optin" value="1"> ' . esc_html__( 'Subscribe to the newsletter', 'letterrip' ) . '</label></p>';
		}
	}

	/** A new user ticked the box: run the usual signup, so the confirmation setting applies. Returns the notification code, or '' when nothing ran. */
	public static function on_register( $user_id, $req = null ) {
		$req = null === $req ? wp_unslash( $_POST ) : $req; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the public registration form has no nonce. The signup runs its own checks.
		if ( ! LetterRip_Mail_Settings::on( 'register_optin' ) || empty( $req['letterrip_register_optin'] ) ) {
			return '';
		}
		$user = get_userdata( (int) $user_id );
		if ( ! $user ) {
			return '';
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return LetterRip_Signup::process(
			array(
				'email'      => $user->user_email,
				'first_name' => (string) $user->first_name,
				'last_name'  => (string) $user->last_name,
				'rn_source'  => 'registration',
			),
			$ip
		);
	}
}
