<?php
/**
 * Settings for the emails sent to one subscriber: the confirmation email, the
 * welcome email, the latest issue for new subscribers, the goodbye email, and the
 * opt-in box on the registration form. They live in the same option as the other
 * settings. A blank subject or body means the default text.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Mail_Settings {

	const PAGE = 'letterrip-newsletter-settings';

	public static function options() {
		return (array) get_option( LetterRip_Settings::OPTION, array() );
	}

	public static function on( $key ) {
		$o = self::options();
		return ! empty( $o[ $key ] );
	}

	/** A saved text, or the default when it is blank. */
	public static function text( $key ) {
		$o = self::options();
		$v = isset( $o[ $key ] ) ? trim( (string) $o[ $key ] ) : '';
		return '' !== $v ? $v : self::default_text( $key );
	}

	private static function site() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	public static function default_text( $key ) {
		switch ( $key ) {
			case 'confirm_subject':
				/* translators: %s: site name. */
				return sprintf( __( 'Confirm the %s newsletter subscription', 'letterrip' ), '{site}' );
			case 'confirm_body':
				return '<p>' . esc_html( sprintf( /* translators: %s: site name */ __( 'This address was entered to receive the %s newsletter.', 'letterrip' ), '{site}' ) ) . '</p>'
					. '<p><a href="{confirm_url}" style="color:#1d4ed8;">' . esc_html__( 'Confirm the subscription', 'letterrip' ) . '</a></p>'
					. '<p>' . esc_html__( 'No newsletters are sent until this address is confirmed.', 'letterrip' ) . '</p>';
			case 'welcome_subject':
				/* translators: %s: site name. */
				return sprintf( __( 'Welcome to the %s newsletter', 'letterrip' ), '{site}' );
			case 'welcome_body':
				return '<p>' . esc_html__( 'Thank you for subscribing.', 'letterrip' ) . ' ' . esc_html__( 'The newsletter arrives a few times a month with club news and upcoming events.', 'letterrip' ) . ' '
					. esc_html( sprintf( /* translators: %s: site address */ __( 'Find the club calendar at %s and unsubscribe with the link at the bottom of each newsletter.', 'letterrip' ), '{site_url}' ) ) . '</p>';
			case 'goodbye_subject':
				/* translators: %s: site name. */
				return sprintf( __( 'Unsubscribed from the %s newsletter', 'letterrip' ), '{site}' );
			case 'goodbye_body':
				return '<p>' . esc_html__( 'This address is unsubscribed. No more newsletters will be sent.', 'letterrip' ) . '</p>'
					. '<p>' . esc_html( sprintf( /* translators: %s: site address */ __( 'Unsubscribed by mistake? Subscribe again at %s.', 'letterrip' ), '{site_url}' ) ) . '</p>';
		}
		return '';
	}

	public static function register() {
		add_settings_section( 'letterrip_newsletter_mail', __( 'Subscriber emails', 'letterrip' ), '__return_false', self::PAGE );
		$fields = array(
			'confirm_email' => array( __( 'Confirmation email', 'letterrip' ), 'message', array( 'subject' => 'confirm_subject', 'body' => 'confirm_body', 'help' => __( 'Sent when a signup needs confirmation. The text must hold the {confirm_url} tag. A blank text is the default. Other tags: {first_name}, {last_name}, {site}, and {site_url}.', 'letterrip' ) ) ),
			'welcome'       => array( __( 'Welcome email', 'letterrip' ), 'message', array( 'toggle' => 'welcome', 'label' => __( 'Send a welcome email after a subscription starts', 'letterrip' ), 'subject' => 'welcome_subject', 'body' => 'welcome_body', 'help' => __( 'Off by default. Each subscriber gets one welcome email. Not sent for imported addresses. A blank text is the default.', 'letterrip' ) ) ),
			'latest_issue'  => array( __( 'Latest newsletter', 'letterrip' ), 'check', array( 'key' => 'latest_issue', 'label' => __( 'Send the latest sent newsletter to a new subscriber', 'letterrip' ), 'help' => __( 'Off by default. The newest sent newsletter that matches the subscriber tags goes out once. A newsletter the subscriber already received is skipped.', 'letterrip' ) ) ),
			'goodbye'       => array( __( 'Goodbye email', 'letterrip' ), 'message', array( 'toggle' => 'goodbye', 'label' => __( 'Send a goodbye email after an unsubscribe', 'letterrip' ), 'subject' => 'goodbye_subject', 'body' => 'goodbye_body', 'help' => __( 'Off by default. Sent only after the Unsubscribe button on the unsubscribe page. A mail app one-click unsubscribe gets no email. A blank text is the default.', 'letterrip' ) ) ),
			'register_optin' => array( __( 'Registration form', 'letterrip' ), 'check', array( 'key' => 'register_optin', 'label' => __( 'Add an unchecked Subscribe to the newsletter box to the registration form', 'letterrip' ), 'help' => __( 'Off by default. A ticked box starts a signup with the source signup_registration. The confirmation setting applies.', 'letterrip' ) ) ),
			'checkout_optin' => array( __( 'Checkout', 'letterrip' ), 'check', array( 'key' => 'checkout_optin', 'label' => __( 'Add an unchecked Subscribe to the newsletter box to the WooCommerce checkout', 'letterrip' ), 'help' => __( 'Off by default. The confirmation setting applies.', 'letterrip' ) ) ),
			'checkout_tags' => array( __( 'Checkout tags', 'letterrip' ), 'lines', array( 'key' => 'checkout_tags', 'help' => __( 'One rule on each line, such as category:juniors = Juniors or product:123 = Members. New subscribers get the tags that match what they bought.', 'letterrip' ) ) ),
		);
		foreach ( $fields as $id => $f ) {
			add_settings_field( $id, $f[0], array( __CLASS__, 'field_' . $f[1] ), self::PAGE, 'letterrip_newsletter_mail', $f[2] );
		}
	}

	public static function field_check( $a ) {
		printf(
			'<label><input type="checkbox" name="%1$s[%2$s]" value="1"%3$s> %4$s</label><p class="description">%5$s</p>',
			esc_attr( LetterRip_Settings::OPTION ),
			esc_attr( $a['key'] ),
			checked( self::on( $a['key'] ), true, false ),
			esc_html( $a['label'] ),
			esc_html( $a['help'] )
		);
	}

	public static function field_lines( $a ) {
		printf(
			'<textarea class="large-text code" rows="4" name="%1$s[%2$s]">%3$s</textarea><p class="description">%4$s</p>',
			esc_attr( LetterRip_Settings::OPTION ),
			esc_attr( $a['key'] ),
			esc_textarea( self::text( $a['key'] ) ),
			esc_html( $a['help'] )
		);
	}

	public static function field_message( $a ) {
		$name = LetterRip_Settings::OPTION;
		if ( ! empty( $a['toggle'] ) ) {
			self::field_check(
				array(
					'key'   => $a['toggle'],
					'label' => $a['label'],
					'help'  => '',
				)
			);
		}
		printf(
			'<p><label for="letterrip-mail-%1$s"><strong>%2$s</strong></label><br><input type="text" id="letterrip-mail-%1$s" class="large-text" maxlength="191" name="%3$s[%1$s]" value="%4$s"></p>',
			esc_attr( $a['subject'] ),
			esc_html__( 'Subject', 'letterrip' ),
			esc_attr( $name ),
			esc_attr( self::text( $a['subject'] ) )
		);
		wp_editor(
			self::text( $a['body'] ),
			'letterrip_mail_' . $a['body'],
			LetterRip_Screens::editor_settings( $name . '[' . $a['body'] . ']', 6, true )
		);
		echo '<p class="description">' . esc_html( $a['help'] ) . '</p>';
	}

	/** True when a saved confirmation text lacks the {confirm_url} tag. A blank text is the default and passes. */
	public static function confirm_problem( array $in ) {
		$body = isset( $in['confirm_body'] ) && is_string( $in['confirm_body'] ) ? trim( $in['confirm_body'] ) : '';
		return '' !== $body && false === strpos( $body, '{confirm_url}' );
	}

	/** Send the settings page back with the refusal. Nothing is saved. */
	public static function refuse( $code = 'settings_confirm_url_missing' ) {
		$url                         = LetterRip_Admin::url( array_merge( array( 'tab' => 'settings' ), LetterRip_Notices::query( $code ) ) );
		$_REQUEST['_wp_http_referer'] = wp_slash( $url );
		$_POST['_wp_http_referer']    = wp_slash( $url );
	}

	/** One saved text: a blank stays blank, and the default text is stored as blank. */
	private static function clean_text( array $in, $key, $html ) {
		$v = isset( $in[ $key ] ) && is_string( $in[ $key ] ) ? trim( $in[ $key ] ) : '';
		$v = $html ? LetterRip_Email_Layout::clean_footer( $v ) : mb_substr( sanitize_text_field( $v ), 0, 191 );
		$d = $html ? LetterRip_Email_Layout::clean_footer( self::default_text( $key ) ) : self::default_text( $key );
		return preg_replace( '/\s+/', ' ', $v ) === preg_replace( '/\s+/', ' ', $d ) ? '' : $v;
	}

	/** The values this class owns, for LetterRip_Settings::sanitize(). */
	public static function sanitize( array $in ) {
		return array(
			'confirm_subject' => self::clean_text( $in, 'confirm_subject', false ),
			'confirm_body'    => self::clean_text( $in, 'confirm_body', true ),
			'welcome'         => ! empty( $in['welcome'] ),
			'welcome_subject' => self::clean_text( $in, 'welcome_subject', false ),
			'welcome_body'    => self::clean_text( $in, 'welcome_body', true ),
			'latest_issue'    => ! empty( $in['latest_issue'] ),
			'goodbye'         => ! empty( $in['goodbye'] ),
			'goodbye_subject' => self::clean_text( $in, 'goodbye_subject', false ),
			'goodbye_body'    => self::clean_text( $in, 'goodbye_body', true ),
			'register_optin'  => ! empty( $in['register_optin'] ),
			'checkout_optin'  => ! empty( $in['checkout_optin'] ),
			'checkout_tags'   => sanitize_textarea_field( isset( $in['checkout_tags'] ) && is_string( $in['checkout_tags'] ) ? $in['checkout_tags'] : '' ),
		);
	}

	/**
	 * Fill a subject and a body for one subscriber.
	 *
	 * @param string $subject_tpl Subject text with tags.
	 * @param string $body_tpl    Body HTML with tags.
	 * @param array  $subscriber  Subscriber row.
	 * @param array  $extra       confirm_url, when the message carries one.
	 * @return array{subject: string, html: string, text: string}
	 */
	public static function fill( $subject_tpl, $body_tpl, array $subscriber, array $extra = array() ) {
		$site    = self::site();
		$unsub   = ! empty( $subscriber['token'] ) ? LetterRip_Sender::unsubscribe_url( $subscriber['token'] ) : '';
		$prefs   = ! empty( $subscriber['token'] ) ? LetterRip_Preferences::url( $subscriber['token'] ) : '';
		$confirm = isset( $extra['confirm_url'] ) ? (string) $extra['confirm_url'] : '';
		$values  = LetterRip_Rules::tag_values( $subscriber, $unsub, $confirm, $prefs ) + array(
			'site'     => $site,
			'site_url' => home_url( '/' ),
		);
		$html_v  = array(
			'first_name'       => esc_html( $values['first_name'] ),
			'last_name'        => esc_html( $values['last_name'] ),
			'unsubscribe_url'  => esc_url( $unsub ),
			'confirm_url'      => esc_url( $confirm ),
			'preferences_url'  => esc_url( $prefs ),
			'years_subscribed' => esc_html( $values['years_subscribed'] ),
			'site'             => esc_html( $site ),
			'site_url'         => esc_url( $values['site_url'] ),
		);
		$body    = LetterRip_Rules::apply_tags( $body_tpl, $html_v );
		return array(
			'subject' => trim( wp_strip_all_tags( LetterRip_Rules::apply_tags( $subject_tpl, $values ) ) ),
			'html'    => $body,
			'text'    => LetterRip_Rules::html_to_text( $body ),
		);
	}

	/** Headers for a one-subscriber message. */
	public static function headers( $unsubscribe_url = '' ) {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( '' !== $unsubscribe_url ) {
			$headers[] = 'List-Unsubscribe: <' . esc_url_raw( $unsubscribe_url ) . '>';
			$headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
		}
		$from = LetterRip_Settings::from_email();
		if ( '' !== $from ) {
			$headers[] = 'From: ' . str_replace( array( "\r", "\n", '<', '>' ), '', LetterRip_Settings::from_name() ) . ' <' . $from . '>';
		}
		return $headers;
	}
}
