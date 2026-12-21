<?php
/**
 * Newsletter sender: builds one message for one subscriber and mails it through
 * wp_mail() (so an SMTP plugin works). HTML part, plain text part, and the
 * List-Unsubscribe headers on every message.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Sender {

	const UNSUB_ACTION   = 'letterrip_newsletter_unsub';
	const CONFIRM_ACTION = 'letterrip_newsletter_confirm';

	/** The relay's error text from the last deliver() call, '' when it was accepted. */
	protected static $last_error = '';
	private static $deferred     = false;

	public static function deferred() {
		return self::$deferred;
	}

	public static function last_error() {
		return self::$last_error;
	}

	/**
	 * The X-Mailer header value. Plain ASCII on purpose: a header may only carry
	 * non-ASCII text as an RFC 2047 encoded word, PHPMailer does not encode this
	 * one.
	 */
	public static function x_mailer() {
		return ( LetterRip_Branding::ryochess_active() ? 'Newsletter v' : 'LetterRip v' ) . LETTERRIP_VERSION;
	}

	/** Plain text part, short timeout, and the X-Mailer header on one PHPMailer object. */
	public static function prepare_mailer( $phpmailer, $text ) {
		$phpmailer->AltBody = $text;
		$phpmailer->Timeout = LetterRip_Rules::NEWSLETTER_MAIL_TIMEOUT;
		$phpmailer->XMailer = self::x_mailer();
	}

	public static function unsubscribe_url( $token ) {
		return add_query_arg(
			array(
				'action' => self::UNSUB_ACTION,
				't'      => $token,
			),
			admin_url( 'admin-post.php' )
		);
	}

	public static function confirm_url( $token ) {
		return add_query_arg(
			array(
				'action' => self::CONFIRM_ACTION,
				't'      => $token,
			),
			admin_url( 'admin-post.php' )
		);
	}

	/** True when this message carries the tracking pixel and rewritten links. */
	protected static function tracks( array $newsletter, array $subscriber, $track = true ) {
		return $track && ! empty( $newsletter['id'] ) && ! empty( $subscriber['id'] ) && empty( $subscriber['tracking_optout'] ) && LetterRip_Settings::track();
	}

	/** The utm_campaign value for an issue: the subject as a slug, then the issue id. */
	public static function campaign( array $newsletter ) {
		return sanitize_title( (string) ( $newsletter['subject'] ?? '' ) ) . '-' . (int) ( $newsletter['id'] ?? 0 );
	}

	/** Add campaign tags to each http(s) link in a body, when the setting is on and the issue is saved. */
	public static function tag_links( array $newsletter, $body ) {
		if ( empty( $newsletter['id'] ) || ! LetterRip_Settings::utm() ) {
			return (string) $body;
		}
		$campaign = self::campaign( $newsletter );
		$host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return preg_replace_callback(
			LetterRip_Tracking::LINK_REGEX,
			static function ( $m ) use ( $campaign, $host ) {
				$url = LetterRip_Tracking::eligible( $m[3] );
				return '' === $url ? $m[0] : $m[1] . $m[2] . esc_url( LetterRip_Rules::add_utm( $url, $campaign, $host ) ) . $m[2];
			},
			(string) $body
		);
	}

	/**
	 * Build the message for one subscriber.
	 *
	 * @return array{subject: string, html: string, text: string, headers: string[]}
	 */
	public static function build( array $newsletter, array $subscriber, $track = true ) {
		$unsub     = self::unsubscribe_url( $subscriber['token'] );
		$confirm   = self::confirm_url( $subscriber['token'] );
		$prefs     = LetterRip_Preferences::url( $subscriber['token'] );
		$values    = LetterRip_Rules::tag_values( $subscriber, $unsub, $confirm, $prefs );
		$html_v    = array(
			'first_name'       => esc_html( $values['first_name'] ),
			'last_name'        => esc_html( $values['last_name'] ),
			'unsubscribe_url'  => esc_url( $unsub ),
			'confirm_url'      => esc_url( $confirm ),
			'preferences_url'  => esc_url( $prefs ),
			'years_subscribed' => esc_html( $values['years_subscribed'] ),
		);
		// The Visual editor saves paragraphs as blank lines, so give them back their <p> tags.
		$source    = wpautop( (string) $newsletter['body'] );
		$tagged    = self::tag_links( $newsletter, $source );
		$body      = LetterRip_Rules::apply_tags( LetterRip_Email_Layout::captions( $tagged ), $html_v );
		$html_body = $body;
		$pixel     = '';
		if ( self::tracks( $newsletter, $subscriber, $track ) ) { // Only a real send: a preview or test message has no subscriber id.
			$raw       = LetterRip_Tracking::rewrite( $source, (int) $newsletter['id'], (int) $subscriber['id'] );
			$html_body = LetterRip_Rules::apply_tags( LetterRip_Email_Layout::captions( $raw ), $html_v );
			$pixel     = LetterRip_Tracking::pixel_html( (int) $newsletter['id'], (int) $subscriber['id'] );
		}
		$subject    = LetterRip_Rules::apply_tags( (string) $newsletter['subject'], $values );
		$site       = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$layout     = LetterRip_Email_Layout::clean( $newsletter['email_layout'] ?? '' );
		$footer     = LetterRip_Email_Layout::clean_footer( $newsletter['footer_html'] ?? '' );
		$link_color = LetterRip_Email_Layout::footer_link_color( $layout );
		$opt_out    = LetterRip_Templates::footer( $unsub, $link_color, $prefs );
		$resub      = '';
		$resub_url  = '';
		if ( LetterRip_Settings::show_resubscribe() ) {
			$resub_url = LetterRip_Unsub_Reasons::resubscribe_url( $subscriber['token'] );
			/* translators: %s: the linked word "Resubscribe". */
			$resub    = sprintf( esc_html__( 'Unsubscribed by mistake? %s at any time.', 'letterrip' ), '<a href="' . esc_url( $resub_url ) . '" style="color:' . esc_attr( $link_color ) . ';text-decoration:underline;">' . esc_html__( 'Resubscribe', 'letterrip' ) . '</a>' );
			$opt_out .= ' ' . $resub;
		}
		$footer_text = LetterRip_Rules::html_to_text( $footer );
		$footer     .= '<p style="margin:0;">' . $opt_out . '</p>';
		$html        = '' === $layout
			? LetterRip_Templates::wrap( $html_body . $pixel, $site, $footer )
			: LetterRip_Email_Layout::render( $layout, $site, $subject, $html_body, $footer, $pixel );
		$web_html    = ! empty( $newsletter['id'] ) ? LetterRip_Editions::web_link_html( (int) $newsletter['id'] ) : '';
		if ( '' !== $web_html ) {
			$html = preg_replace( '/(<body\b[^>]*>)/i', '$1' . str_replace( '$', '\\$', $web_html ), $html, 1 );
		}
		$text        = ( ! empty( $newsletter['id'] ) ? LetterRip_Editions::web_link_text( (int) $newsletter['id'] ) : '' ) . LetterRip_Rules::html_to_text( $body );
		$text       .= "\n\n--\n" . ( '' !== $footer_text ? $footer_text . "\n\n" : '' ) . __( 'Unsubscribe: ', 'letterrip' ) . $unsub . "\n" . __( 'Manage preferences: ', 'letterrip' ) . $prefs;
		if ( '' !== $resub_url ) {
			$text .= ' ' . wp_specialchars_decode( wp_strip_all_tags( $resub ), ENT_QUOTES ) . "\n" . $resub_url;
		}
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'List-Unsubscribe: <' . esc_url_raw( $unsub ) . '>',
			'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
		);
		$from    = LetterRip_Settings::from_email();
		if ( '' !== $from ) {
			$headers[] = 'From: ' . str_replace( array( "\r", "\n", '<', '>' ), '', LetterRip_Settings::from_name() ) . ' <' . $from . '>';
		}
		return array(
			'subject' => $subject,
			'html'    => $html,
			'text'    => $text,
			'headers' => $headers,
		);
	}

	/**
	 * Mail one message through wp_mail(), so an SMTP plugin (Admin and Site
	 * Enhancements, for one) carries it. Adds the plain text part and a short
	 * timeout after the SMTP plugin has set up PHPMailer (priority 100000, since ASE runs at 99999 and sets its own X-Mailer), counts the
	 * message against the hourly limit, and keeps the relay's error for Settings.
	 * True when wp_mail() accepted it.
	 */
	public static function deliver( $to, $subject, $html, $text, array $headers ) {
		self::$last_error = '';
		self::$deferred   = ! LetterRip_Rate::reserve();
		if ( self::$deferred ) {
			return false;
		}
		$alt  = function ( $phpmailer ) use ( $text ) {
			self::prepare_mailer( $phpmailer, $text );
		};
		$err  = '';
		$fail = function ( $error ) use ( &$err ) {
			$err = is_wp_error( $error ) ? $error->get_error_message() : '';
		};
		add_action( 'phpmailer_init', $alt, 100000 );
		add_action( 'wp_mail_failed', $fail );
		try {
			$ok = (bool) wp_mail( $to, $subject, $html, $headers );
		} catch ( \Throwable $error ) {
			$err = $error->getMessage();
			$ok  = false;
		} finally {
			remove_action( 'phpmailer_init', $alt, 100000 );
			remove_action( 'wp_mail_failed', $fail );
		}
		self::$last_error = $ok ? '' : $err;
		if ( $ok ) {
			LetterRip_Rate::clear_error();
		} else {
			LetterRip_Rate::remember_error( '' !== $err ? $err : 'wp_mail() returned false.' );
		}
		return $ok;
	}

	/**
	 * Mail one newsletter message to one subscriber. True when wp_mail() accepted it.
	 * A permanent refusal of the address (see LetterRip_Bounce) marks the
	 * subscriber bounced. Only this path does that: test messages and confirmation
	 * emails never change a status.
	 */
	public static function send( array $newsletter, array $subscriber ) {
		$ok = self::send_message( $newsletter, $subscriber );
		if ( $ok && ! empty( $subscriber['id'] ) && ! empty( $newsletter['id'] ) ) {
			LetterRip_Events::record( 'sent', (int) $subscriber['id'], (int) $newsletter['id'] );
		}
		if ( ! $ok && ! self::deferred() ) {
			LetterRip_Bounce::on_send_failure( $subscriber, self::$last_error );
		}
		return $ok;
	}

	protected static function send_message( array $newsletter, array $subscriber ) {
		$m = self::build( $newsletter, $subscriber );
		return self::deliver( $subscriber['email'], wp_strip_all_tags( $m['subject'] ), $m['html'], $m['text'], $m['headers'] );
	}

	/** A test message to one address, with a sample subscriber filling the tags. */
	public static function send_test( array $newsletter, $to_email ) {
		// Also used for a typed address on the preview screen.
		$sample = array(
			'email'      => $to_email,
			'first_name' => __( 'Sample', 'letterrip' ),
			'last_name'  => __( 'Subscriber', 'letterrip' ),
			'token'      => str_repeat( '0', 32 ),
		);
		return self::send_message( $newsletter, $sample );
	}
}
