<?php
/**
 * Newsletter settings: from name and from email, saved through the Settings API
 * under LetterRip's own option.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Settings {

	const OPTION = 'letterrip_newsletter_settings';
	const GROUP  = 'letterrip_newsletter';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);
		add_settings_section( 'letterrip_newsletter_sender', '', '__return_false', 'letterrip-newsletter-settings' );
		add_settings_field(
			'from_name',
			__( 'From name', 'letterrip' ),
			array( __CLASS__, 'field' ),
			'letterrip-newsletter-settings',
			'letterrip_newsletter_sender',
			array(
				'label_for' => 'letterrip-newsletter-from_name',
				'key'       => 'from_name',
				'type'      => 'text',
				'help'      => __( 'The name shown as the sender. If blank, the site title is used.', 'letterrip' ),
			)
		);
		add_settings_field(
			'from_email',
			__( 'From email address', 'letterrip' ),
			array( __CLASS__, 'field' ),
			'letterrip-newsletter-settings',
			'letterrip_newsletter_sender',
			array(
				'label_for' => 'letterrip-newsletter-from_email',
				'key'       => 'from_email',
				'type'      => 'email',
				'help'      => __( 'If blank, the WordPress default sender is used. Mail goes out through wp_mail() (an SMTP plugin such as Admin and Site Enhancements carries it). If that plugin sets the sender, leave this blank.', 'letterrip' ),
			)
		);
		add_settings_field( 'hour_cap', __( 'Newsletter emails per hour', 'letterrip' ), array( __CLASS__, 'hour_cap_field' ), 'letterrip-newsletter-settings', 'letterrip_newsletter_sender', array( 'label_for' => 'letterrip-newsletter-hour_cap' ) );
		add_settings_field( 'double_opt_in', __( 'Email confirmation', 'letterrip' ), array( __CLASS__, 'opt_in_field' ), 'letterrip-newsletter-settings', 'letterrip_newsletter_sender' );
		add_settings_field(
			'dkim_selector',
			__( 'DKIM selector', 'letterrip' ),
			array( __CLASS__, 'field' ),
			'letterrip-newsletter-settings',
			'letterrip_newsletter_sender',
			array(
				'label_for' => 'letterrip-newsletter-dkim_selector',
				'key'       => 'dkim_selector',
				'type'      => 'text',
				'help'      => __( 'Optional. The selector names the DKIM key the mail service signs messages with. The service lists it with the DKIM record (for example x, s1, k1, or default). The check looks for that record at selector._domainkey.domain, so it needs the selector. Leave blank to skip the DKIM check.', 'letterrip' ),
			)
		);
		add_settings_field( 'signup_tag', __( 'Tag new signups with', 'letterrip' ), array( __CLASS__, 'signup_tag_field' ), 'letterrip-newsletter-settings', 'letterrip_newsletter_sender', array( 'label_for' => 'letterrip-newsletter-signup_tag' ) );
		add_settings_field( 'topics', __( 'Topics readers may choose', 'letterrip' ), array( __CLASS__, 'topics_field' ), 'letterrip-newsletter-settings', 'letterrip_newsletter_sender', array( 'label_for' => 'letterrip-newsletter-topics' ) );
		add_settings_field( 'track', __( 'Track opens and clicks', 'letterrip' ), array( __CLASS__, 'track_field' ), 'letterrip-newsletter-settings', 'letterrip_newsletter_sender' );
		add_settings_field( 'utm', __( 'Campaign tags', 'letterrip' ), array( __CLASS__, 'utm_field' ), 'letterrip-newsletter-settings', 'letterrip_newsletter_sender' );
		add_settings_field( 'show_resubscribe', __( 'Resubscribe link', 'letterrip' ), array( __CLASS__, 'resubscribe_field' ), 'letterrip-newsletter-settings', 'letterrip_newsletter_sender' );
		add_settings_field( 'footer_html', __( 'Email footer', 'letterrip' ), array( __CLASS__, 'footer_field' ), 'letterrip-newsletter-settings', 'letterrip_newsletter_sender', array( 'label_for' => 'letterrip_newsletter_default_footer' ) );
		LetterRip_Mail_Settings::register();
		LetterRip_Weekly::register();
		add_settings_section( 'letterrip_newsletter_data', '', '__return_false', 'letterrip-newsletter-settings' );
		add_settings_field( 'retention_days', __( 'Open and click retention', 'letterrip' ), array( __CLASS__, 'retention_field' ), 'letterrip-newsletter-settings', 'letterrip_newsletter_data', array( 'label_for' => 'letterrip-retention-days' ) );
		LetterRip_Webhooks::register();
		add_settings_field( 'delete_data', __( 'Delete newsletter data', 'letterrip' ), array( __CLASS__, 'delete_field' ), 'letterrip-newsletter-settings', 'letterrip_newsletter_data' );
	}

	/** Default footer used when composing a new issue. */
	public static function footer_html() {
		$options = (array) get_option( self::OPTION, array() );
		return LetterRip_Email_Layout::clean_footer( $options['footer_html'] ?? '' );
	}

	public static function footer_field() {
		wp_editor(
			self::footer_html(),
			'letterrip_newsletter_default_footer',
			LetterRip_Screens::editor_settings( self::OPTION . '[footer_html]', 4, true )
		);
		echo '<p class="description">' . esc_html__( 'Copied into each new newsletter. Edit or clear it in the newsletter editor. The unsubscribe link is added automatically.', 'letterrip' ) . '</p>';
	}

	public static function hour_cap_field() {
		printf(
			'<input type="number" id="letterrip-newsletter-hour_cap" class="small-text" min="1" max="%1$d" step="1" name="%2$s[hour_cap]" value="%3$d"><p class="description">%4$s</p>',
			(int) LetterRip_Rules::NEWSLETTER_HOUR_CAP_MAX,
			esc_attr( self::OPTION ),
			(int) self::hour_cap(),
			esc_html__( 'The most messages sent in any 60 minutes. Newsletters, test messages, and confirmation emails all count. Set it at or below the hourly limit of the mail service. A send that reaches the limit pauses and resumes when the hour allows.', 'letterrip' )
		);
	}

	public static function signup_tag_field() {
		printf(
			'<input type="text" id="letterrip-newsletter-signup_tag" class="regular-text" maxlength="80" name="%1$s[signup_tag]" value="%2$s"><p class="description">%3$s</p>',
			esc_attr( self::OPTION ),
			esc_attr( self::signup_tag() ),
			esc_html__( 'Optional. One tag added to each new subscriber from the signup block or shortcode. Leave blank to add none.', 'letterrip' )
		);
	}

	public static function topics_field() {
		printf(
			'<input type="text" id="letterrip-newsletter-topics" class="large-text" maxlength="255" name="%1$s[topics]" value="%2$s"><p class="description">%3$s</p>',
			esc_attr( self::OPTION ),
			esc_attr( implode( ', ', self::topics() ) ),
			esc_html__( 'Optional. A comma list of tags. The preferences page shows each one as a checkbox. A subscriber who selects a topic gets that tag.', 'letterrip' )
		);
	}

	/** The tags a subscriber may choose on the preferences page. @return string[] */
	public static function topics() {
		$o = (array) get_option( self::OPTION, array() );
		return LetterRip_Rules::tag_list( LetterRip_Rules::normalize_tags( isset( $o['topics'] ) ? (string) $o['topics'] : '' ) );
	}

	/** The saved DKIM selector, or an empty string. */
	public static function dkim_selector() {
		$o = (array) get_option( self::OPTION, array() );
		return LetterRip_Sender_Id::clean_selector( isset( $o['dkim_selector'] ) ? (string) $o['dkim_selector'] : '' );
	}

	/** The tag added to new signups, or an empty string. */
	public static function signup_tag() {
		$o = (array) get_option( self::OPTION, array() );
		return LetterRip_Rules::clean_tag( isset( $o['signup_tag'] ) ? (string) $o['signup_tag'] : '' );
	}

	/** Saved hourly limit, or the default of 200. */
	public static function hour_cap() {
		$o = (array) get_option( self::OPTION, array() );
		return LetterRip_Rules::clean_hour_cap( isset( $o['hour_cap'] ) ? $o['hour_cap'] : 0 );
	}

	/** One line on the Settings screen: messages in the last hour, and the last mail error if there is one. */
	public static function status_html() {
		$html = '<p>' . esc_html( sprintf( /* translators: 1: messages sent, 2: limit */ __( 'Sent in the last hour: %1$d of %2$d.', 'letterrip' ), LetterRip_Rate::used(), LetterRip_Rate::cap() ) ) . '</p>';
		$err  = LetterRip_Rate::last_error();
		if ( $err ) {
			$html .= '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( /* translators: 1: date, 2: error text */ __( 'The last message that failed (%1$s): %2$s', 'letterrip' ), wp_date( 'Y-m-d H:i', $err['at'] ), $err['message'] ) ) . '</p></div>';
		}
		return $html;
	}

	public static function track_field() {
		printf(
			'<label><input type="checkbox" name="%1$s[track]" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( self::track(), true, false ),
			esc_html__( 'Track opens and clicks', 'letterrip' ),
			esc_html__( 'Off by default. When on, each newsletter carries a one-pixel image, and its links go through a redirect on this site. Sent, open, click, bounce, unsubscribe, and confirmation events are saved with the subscriber. When off, nothing is added to a message and no open or click is saved. Opens are approximate (some mail apps load images on their own, and some block them).', 'letterrip' )
		);
	}

	public static function utm_field() {
		printf(
			'<label><input type="checkbox" name="%1$s[utm]" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( self::utm(), true, false ),
			esc_html__( 'Add campaign tags to links', 'letterrip' ),
			esc_html__( 'Off by default. When on, links to this site get utm_source, utm_medium, and utm_campaign values, so analytics can count visits from each newsletter. Links to other sites and links that already carry a utm value stay as they are.', 'letterrip' )
		);
	}

	/** Off unless the administrator switched it on. */
	public static function utm() {
		$o = (array) get_option( self::OPTION, array() );
		return ! empty( $o['utm'] );
	}

	public static function resubscribe_field() {
		printf(
			'<label><input type="checkbox" name="%1$s[show_resubscribe]" value="1"%2$s> %3$s</label>',
			esc_attr( self::OPTION ),
			checked( self::show_resubscribe(), true, false ),
			esc_html__( 'Show the Resubscribe link next to the unsubscribe link.', 'letterrip' )
		);
	}

	public static function show_resubscribe() {
		$options = (array) get_option( self::OPTION, array() );
		return ! array_key_exists( 'show_resubscribe', $options ) || ! empty( $options['show_resubscribe'] );
	}

	/** Off unless the administrator switched it on. */
	public static function track() {
		$o = (array) get_option( self::OPTION, array() );
		return ! empty( $o['track'] );
	}

	public static function opt_in_field() {
		printf(
			'<label><input type="checkbox" name="%1$s[double_opt_in]" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( self::double_opt_in(), true, false ),
			esc_html__( 'Require email confirmation (double opt-in). Recommended.', 'letterrip' ),
			esc_html__( 'On: a signup stays pending until the link in the confirmation email is opened. Off: a signup is subscribed at once, and anyone can add an address that is not theirs. Imported addresses still require consent.', 'letterrip' )
		);
	}

	/** On unless the administrator switched it off. A site that never saved the setting stays on. */
	public static function double_opt_in() {
		$o = (array) get_option( self::OPTION, array() );
		return ! array_key_exists( 'double_opt_in', $o ) || ! empty( $o['double_opt_in'] );
	}

	public static function delete_field() {
		$o = (array) get_option( self::OPTION, array() );
		printf(
			'<label><input type="checkbox" name="%1$s[delete_data]" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( ! empty( $o['delete_data'] ), true, false ),
			esc_html__( 'Delete newsletter data when the plugin is deleted', 'letterrip' ),
			esc_html__( 'Off by default. When on, deleting the plugin from the Plugins screen drops the subscriber, newsletter, and tracking tables. Deactivation keeps the stored data.', 'letterrip' )
		);
	}

	public static function retention_days() {
		$options = (array) get_option( self::OPTION, array() );
		return min( 3650, absint( $options['retention_days'] ?? 0 ) );
	}

	public static function retention_field() {
		printf(
			'<input id="letterrip-retention-days" type="number" class="small-text" name="%1$s[retention_days]" min="0" max="3650" value="%2$s" aria-describedby="letterrip-retention-help"><p id="letterrip-retention-help" class="description">%3$s</p>',
			esc_attr( self::OPTION ),
			esc_attr( (string) self::retention_days() ),
			esc_html__( 'Days to keep open and click records. Use 0 to keep them until removed through the privacy tools. Consent and delivery records have separate retention.', 'letterrip' )
		);
	}

	public static function delete_data() {
		$o = (array) get_option( self::OPTION, array() );
		return ! empty( $o['delete_data'] );
	}

	public static function sanitize( $in ) {
		$in = is_array( $in ) ? $in : array();
		if ( LetterRip_Mail_Settings::confirm_problem( $in ) ) {
			LetterRip_Mail_Settings::refuse();
			return (array) get_option( self::OPTION, array() ); // Nothing is saved.
		}
		if ( LetterRip_Webhooks::problem( $in ) ) {
			LetterRip_Mail_Settings::refuse( 'settings_webhook_invalid' );
			return (array) get_option( self::OPTION, array() ); // Nothing is saved.
		}
		$email = isset( $in['from_email'] ) ? LetterRip_Rules::normalize_email( $in['from_email'] ) : '';
		return array(
			'from_name'        => isset( $in['from_name'] ) ? mb_substr( sanitize_text_field( $in['from_name'] ), 0, 80 ) : '',
			'from_email'       => $email,
			'footer_html'      => LetterRip_Email_Layout::clean_footer( is_string( $in['footer_html'] ?? null ) ? $in['footer_html'] : '' ),
			'hour_cap'         => LetterRip_Rules::clean_hour_cap( isset( $in['hour_cap'] ) ? $in['hour_cap'] : 0 ),
			'signup_tag'       => LetterRip_Rules::clean_tag( isset( $in['signup_tag'] ) ? (string) $in['signup_tag'] : '' ),
			'dkim_selector'    => LetterRip_Sender_Id::clean_selector( isset( $in['dkim_selector'] ) ? (string) $in['dkim_selector'] : '' ),
			'topics'           => LetterRip_Rules::normalize_tags( isset( $in['topics'] ) ? sanitize_text_field( (string) $in['topics'] ) : '' ),
			'double_opt_in'    => ! empty( $in['double_opt_in'] ),
			'track'            => ! empty( $in['track'] ),
			'utm'              => ! empty( $in['utm'] ),
			'show_resubscribe' => ! empty( $in['show_resubscribe'] ),
			'retention_days'   => min( 3650, absint( $in['retention_days'] ?? 0 ) ),
			'delete_data'      => ! empty( $in['delete_data'] ),
		) + LetterRip_Mail_Settings::sanitize( $in ) + LetterRip_Weekly::sanitize( $in ) + LetterRip_Webhooks::sanitize( $in );
	}

	public static function field( $args ) {
		$o = (array) get_option( self::OPTION, array() );
		printf(
			'<input type="%1$s" id="letterrip-newsletter-%3$s" class="regular-text" name="%2$s[%3$s]" value="%4$s"><p class="description">%5$s</p>',
			esc_attr( $args['type'] ),
			esc_attr( self::OPTION ),
			esc_attr( $args['key'] ),
			esc_attr( isset( $o[ $args['key'] ] ) ? (string) $o[ $args['key'] ] : '' ),
			esc_html( $args['help'] )
		);
	}

	public static function from_name() {
		$o = (array) get_option( self::OPTION, array() );
		return ! empty( $o['from_name'] ) ? (string) $o['from_name'] : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	public static function from_email() {
		$o = (array) get_option( self::OPTION, array() );
		return ! empty( $o['from_email'] ) ? (string) $o['from_email'] : '';
	}

	public static function render() {
		echo self::status_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in status_html().
		echo '<form method="post" action="options.php">';
		settings_fields( self::GROUP );
		// options.php returns to this address. The code makes the page top show the saved notification.
		echo '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( LetterRip_Admin::url( array_merge( array( 'tab' => 'settings' ), LetterRip_Notices::query( 'settings_saved' ) ) ) ) . '">';
		do_settings_sections( 'letterrip-newsletter-settings' );
		submit_button( __( 'Save settings', 'letterrip' ) );
		echo '</form>';
		self::test_form();
		LetterRip_Sender_Id::render();
	}

	/** A test message to any address, so mail can be checked before a newsletter exists. */
	protected static function test_form() {
		$user = wp_get_current_user();
		echo '<h2>' . esc_html__( 'Send a test message', 'letterrip' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Sends a short sample message through the same mail path as a newsletter. It counts toward the hourly limit. No newsletter is needed.', 'letterrip' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="letterrip_newsletter_test_message">';
		wp_nonce_field( LetterRip_Actions::nonce_name( 'test_message' ) );
		echo '<p><label for="letterrip-newsletter-test-to">' . esc_html__( 'Send to', 'letterrip' ) . '</label> <input type="email" id="letterrip-newsletter-test-to" class="regular-text" name="to" required value="' . esc_attr( $user->exists() ? $user->user_email : '' ) . '"> ';
		submit_button( __( 'Send test message', 'letterrip' ), 'secondary', 'submit', false );
		echo '</p></form>';
	}
}
