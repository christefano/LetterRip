<?php
/**
 * The subscriber preferences page. The subscriber token in the link is the
 * credential, as for the unsubscribe link. A GET shows the form. A POST saves it
 * and redirects back with a notification code. The shortcode
 * [letterrip_preferences] shows the same form on a site page.
 *
 * A new address is never saved at once. A signed link goes to the new address.
 * The link holds the token, the new address, an expiry of 7 days, and an HMAC,
 * so nothing is stored. Mail continues to the old address until the link is
 * confirmed.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Preferences {

	const ACTION         = 'letterrip_newsletter_prefs';
	const ADDRESS_ACTION = 'letterrip_newsletter_address';
	const SHORTCODE      = 'letterrip_preferences';
	const MAX_PAUSE_DAYS = 366;

	public static function init() {
		foreach ( array( self::ACTION => 'handle', self::ADDRESS_ACTION => 'handle_address' ) as $action => $method ) {
			add_action( 'admin_post_nopriv_' . $action, array( __CLASS__, $method ) );
			add_action( 'admin_post_' . $action, array( __CLASS__, $method ) );
		}
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
	}

	public static function url( $token ) {
		return add_query_arg(
			array(
				'action' => self::ACTION,
				't'      => $token,
			),
			admin_url( 'admin-post.php' )
		);
	}

	/** The subscriber that owns the token, when the address is still on the list (subscribed or pending). */
	public static function subscriber_for( $token ) {
		$row = LetterRip_Subscribers::find_by_token( $token );
		return $row && in_array( $row['status'], array( LetterRip_Rules::STATUS_SUBSCRIBED, LetterRip_Rules::STATUS_PENDING ), true ) ? $row : null;
	}

	/** The pause date as UTC SQL time, '' for none, or false when it is not a date in the next year. */
	public static function parse_pause( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		$dt = \DateTimeImmutable::createFromFormat( '!Y-m-d', $raw, wp_timezone() );
		if ( ! $dt || $dt->format( 'Y-m-d' ) !== $raw ) {
			return false;
		}
		$ts = $dt->getTimestamp();
		return $ts > time() && $ts <= time() + self::MAX_PAUSE_DAYS * DAY_IN_SECONDS ? gmdate( 'Y-m-d H:i:s', $ts ) : false;
	}

	/**
	 * Save the form for one token. Nothing is written when any value is invalid.
	 *
	 * @param string $token Subscriber token.
	 * @param array  $in    first_name, last_name, custom_fields, topics, pause_until, tracking, new_email.
	 * @return string Notification code.
	 */
	public static function save( $token, array $in ) {
		global $wpdb;
		$row = self::subscriber_for( $token );
		if ( ! $row ) {
			return 'pref_bad';
		}
		$pause = self::parse_pause( $in['pause_until'] ?? '' );
		if ( false === $pause ) {
			return 'pref_pause_invalid';
		}
		$new = '';
		if ( '' !== trim( (string) ( $in['new_email'] ?? '' ) ) ) {
			$new = LetterRip_Rules::normalize_email( $in['new_email'] );
			if ( '' === $new ) {
				return 'pref_address_invalid';
			}
			if ( $new === $row['email'] ) {
				$new = '';
			} elseif ( LetterRip_Subscribers::find_by_email( $new ) ) {
				return 'pref_address_exists';
			}
		}
		$topics = LetterRip_Settings::topics();
		$chosen = array_map( 'strtolower', array_map( 'strval', (array) ( $in['topics'] ?? array() ) ) );
		$tags   = array();
		foreach ( LetterRip_Rules::tag_list( $row['tags'] ) as $tag ) {
			if ( ! in_array( strtolower( $tag ), array_map( 'strtolower', $topics ), true ) ) {
				$tags[] = $tag;
			}
		}
		foreach ( $topics as $topic ) {
			if ( in_array( strtolower( $topic ), $chosen, true ) ) {
				$tags[] = $topic;
			}
		}
		$defs   = LetterRip_Custom_Fields::definitions();
		$values = array_intersect_key( array_map( 'strval', (array) ( $in['custom_fields'] ?? array() ) ), $defs );
		$fields = array(
			'email'      => $row['email'],
			'first_name' => $in['first_name'] ?? $row['first_name'],
			'last_name'  => $in['last_name'] ?? $row['last_name'],
			'phone'      => $row['phone'],
			'note'       => $row['note'],
			'tags'       => implode( ',', $tags ),
		);
		LetterRip_Subscribers::flush_cache();
		$done = $wpdb->update(
			LetterRip_Subscribers::table(),
			array(
				'pause_until'     => '' === $pause ? null : $pause,
				'tracking_optout' => empty( $in['tracking'] ) ? 1 : 0,
			),
			array(
				'id'    => (int) $row['id'],
				'token' => $row['token'],
			)
		);
		if ( false === $done ) {
			return 'pref_failed';
		}
		$code = LetterRip_Custom_Fields::update_subscriber( (int) $row['id'], $fields, $values, $values ? $row['email'] : '' );
		if ( 0 !== strpos( $code, 'subscriber_saved' ) ) {
			return 'pref_failed';
		}
		if ( '' === $new ) {
			return 'pref_saved';
		}
		return self::send_address_link( $row, $new ) ? 'pref_saved_address' : 'pref_address_mail_failed';
	}

	/** A signed credential: token.expiry.hex(new address).signature. */
	public static function address_credential( array $row, $new, $expiry = null ) {
		$expiry = null === $expiry ? time() + 7 * DAY_IN_SECONDS : (int) $expiry;
		return $row['token'] . '.' . $expiry . '.' . bin2hex( $new ) . '.' . self::address_signature( $row['token'], $row['email'], $new, $expiry );
	}

	private static function address_signature( $token, $current, $new, $expiry ) {
		return wp_hash( implode( '|', array( 'letterrip-address', $token, $current, $new, $expiry ) ) );
	}

	/** @return array{0: array, 1: string}|null The subscriber row and the new address, for a valid unexpired credential. */
	private static function parse_address_credential( $credential ) {
		if ( ! is_string( $credential ) || ! preg_match( '/\A([0-9a-f]{32})\.([0-9]{1,12})\.((?:[0-9a-f]{2}){1,191})\.([0-9a-f]+)\z/', $credential, $p ) || (int) $p[2] < time() ) {
			return null;
		}
		$new = hex2bin( $p[3] );
		$row = LetterRip_Subscribers::find_by_token( $p[1] );
		if ( ! $row || '' === LetterRip_Rules::normalize_email( $new ) || ! hash_equals( self::address_signature( $row['token'], $row['email'], $new, (int) $p[2] ), $p[4] ) ) {
			return null;
		}
		return array( $row, $new );
	}

	public static function address_url( $credential ) {
		return add_query_arg(
			array(
				'action' => self::ADDRESS_ACTION,
				'c'      => $credential,
			),
			admin_url( 'admin-post.php' )
		);
	}

	/** Mail the confirmation link to the new address. True when wp_mail() accepted it. */
	public static function send_address_link( array $row, $new ) {
		$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$url    = self::address_url( self::address_credential( $row, $new ) );
		/* translators: %s: site name. */
		$subject = sprintf( __( 'Confirm the new email address for the %s newsletter', 'letterrip' ), $site );
		$body    = '<p>' . esc_html( sprintf( /* translators: %s: site name. */ __( 'A request was made to move the %s newsletter subscription to this address. The link works for 7 days.', 'letterrip' ), $site ) ) . '</p>'
			. '<p><a href="' . esc_url( $url ) . '" style="color:#1d4ed8;">' . esc_html__( 'Confirm the new address', 'letterrip' ) . '</a></p>';
		$footer  = esc_html__( 'If this was not requested, ignore this message. The newsletter stays at the current address.', 'letterrip' );
		$text    = LetterRip_Rules::html_to_text( $body ) . "\n\n" . __( 'If this was not requested, ignore this message.', 'letterrip' );
		return LetterRip_Sender::deliver( $new, $subject, LetterRip_Templates::wrap( $body, $site, $footer ), $text, LetterRip_Mail_Settings::headers() );
	}

	/** What a GET shows for the address link. address_ask = show the button. */
	public static function ask_address( $credential ) {
		return self::parse_address_credential( $credential ) ? 'address_ask' : 'address_bad';
	}

	/** Move the subscription to the new address. Returns the notification code. */
	public static function process_address( $credential ) {
		global $wpdb;
		$parsed = self::parse_address_credential( $credential );
		if ( ! $parsed ) {
			return 'address_bad';
		}
		list( $row, $new ) = $parsed;
		$other = LetterRip_Subscribers::find_by_email( $new );
		if ( $other ) {
			return $new === $other['email'] && (int) $other['id'] === (int) $row['id'] ? 'address_changed' : 'address_exists';
		}
		LetterRip_Subscribers::flush_cache();
		$previous = $wpdb->suppress_errors();
		$done     = $wpdb->update(
			LetterRip_Subscribers::table(),
			array( 'email' => $new ),
			array(
				'id'    => (int) $row['id'],
				'token' => $row['token'],
				'email' => $row['email'],
			)
		);
		$wpdb->suppress_errors( $previous );
		if ( false === $done ) {
			return LetterRip_Subscribers::find_by_email( $new ) ? 'address_exists' : 'address_bad';
		}
		return 1 === $done ? 'address_changed' : 'address_bad';
	}

	public static function handle_address() {
		$credential = isset( $_REQUEST['c'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['c'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the signed credential is the proof, as in a password reset link.
		$post       = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
		$code       = $post ? self::process_address( $credential ) : self::ask_address( $credential );
		if ( 'address_ask' === $code ) {
			$form = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
				. '<input type="hidden" name="action" value="' . esc_attr( self::ADDRESS_ACTION ) . '">'
				. '<input type="hidden" name="c" value="' . esc_attr( $credential ) . '">'
				. '<p>' . esc_html__( 'Select the button to move the newsletter subscription to the new address.', 'letterrip' ) . '</p>'
				. '<p><button type="submit">' . esc_html__( 'Confirm the new address', 'letterrip' ) . '</button></p></form>';
			wp_die( $form, esc_html( get_bloginfo( 'name' ) ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above.
		}
		$n = LetterRip_Notices::build( $code );
		wp_die( wp_kses_post( $n['html'] ), esc_html( get_bloginfo( 'name' ) ), array( 'response' => 'address_changed' === $code ? 200 : 400 ) );
	}

	/** The form and its notification. $return is the page the form posts back to ('' for the admin-post page). */
	public static function page_html( $token, $return = '', $notice = '' ) {
		$row = self::subscriber_for( $token );
		if ( ! $row ) {
			$n = LetterRip_Notices::build( 'pref_bad' );
			return $n['html'];
		}
		$defs   = LetterRip_Custom_Fields::definitions();
		$values = LetterRip_Custom_Fields::values( $row, $defs );
		$labels = LetterRip_Custom_Fields::core_labels();
		$mine   = array_map( 'strtolower', LetterRip_Rules::tag_list( $row['tags'] ) );
		$out    = $notice . '<h1>' . esc_html__( 'Newsletter preferences', 'letterrip' ) . '</h1>'
			. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">'
			. '<input type="hidden" name="t" value="' . esc_attr( $row['token'] ) . '">'
			. '<input type="hidden" name="return" value="' . esc_attr( $return ) . '">';
		foreach ( array(
			'first_name' => $row['first_name'],
			'last_name'  => $row['last_name'],
		) as $key => $val ) {
			$out .= '<p><label>' . esc_html( $labels[ $key ] ) . '<br><input type="text" name="' . esc_attr( $key ) . '" maxlength="80" value="' . esc_attr( $val ) . '"></label></p>';
		}
		foreach ( $defs as $key => $label ) {
			$out .= '<p><label>' . esc_html( $label ) . '<br><input type="text" name="custom_fields[' . esc_attr( $key ) . ']" value="' . esc_attr( $values[ $key ] ?? '' ) . '"></label></p>';
		}
		$topics = LetterRip_Settings::topics();
		if ( $topics ) {
			$out .= '<fieldset><legend>' . esc_html__( 'Topics', 'letterrip' ) . '</legend>';
			foreach ( $topics as $topic ) {
				$out .= '<p><label><input type="checkbox" name="topics[]" value="' . esc_attr( $topic ) . '"' . checked( in_array( strtolower( $topic ), $mine, true ), true, false ) . '> ' . esc_html( $topic ) . '</label></p>';
			}
			$out .= '</fieldset>';
		}
		$pause = '';
		if ( ! empty( $row['pause_until'] ) && strtotime( $row['pause_until'] . ' UTC' ) > time() ) {
			$pause = get_date_from_gmt( $row['pause_until'], 'Y-m-d' );
		}
		$out .= '<p><label>' . esc_html__( 'Pause newsletters until', 'letterrip' ) . '<br><input type="date" name="pause_until" value="' . esc_attr( $pause ) . '"></label><br><small>' . esc_html__( 'Delivery resumes on that date. Leave blank to receive every newsletter.', 'letterrip' ) . '</small></p>'
			. '<p><label><input type="checkbox" name="tracking" value="1"' . checked( empty( $row['tracking_optout'] ), true, false ) . '> ' . esc_html__( 'Allow open and click tracking for this address', 'letterrip' ) . '</label></p>'
			. '<p><label>' . esc_html__( 'New email address', 'letterrip' ) . '<br><input type="email" name="new_email" maxlength="191" value=""></label><br><small>' . esc_html( sprintf( /* translators: %s: current address. */ __( 'A confirmation link goes to the new address. Newsletters keep going to %s until it is confirmed.', 'letterrip' ), $row['email'] ) ) . '</small></p>'
			. '<p><button type="submit">' . esc_html__( 'Save preferences', 'letterrip' ) . '</button></p></form>';
		return $out;
	}

	public static function handle() {
		$token = isset( $_REQUEST['t'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the credential; see LetterRip_Unsubscribe.
		$post  = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
		if ( ! $post ) {
			$notice = LetterRip_Notices::from_request( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			wp_die( wp_kses( self::page_html( $token, '', $notice ), self::allowed_html() ), esc_html( get_bloginfo( 'name' ) ), array( 'response' => 200 ) );
		}
		$in   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the token is the credential.
		$in   = array_map( static function ( $v ) { return is_array( $v ) ? array_map( 'sanitize_text_field', $v ) : sanitize_text_field( $v ); }, $in );
		$code = self::save( $token, $in );
		$back = ! empty( $in['return'] ) ? wp_validate_redirect( esc_url_raw( $in['return'] ), '' ) : '';
		$back = '' !== $back ? $back : self::url( $token );
		wp_safe_redirect( add_query_arg( LetterRip_Notices::query( $code ), $back ) );
		exit;
	}

	private static function allowed_html() {
		$input = array( 'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'maxlength' => true );
		return array(
			'div'      => array( 'class' => true, 'role' => true ),
			'h1'       => array(),
			'p'        => array(),
			'br'       => array(),
			'small'    => array(),
			'label'    => array(),
			'legend'   => array(),
			'fieldset' => array(),
			'button'   => array( 'type' => true ),
			'input'    => $input,
			'form'     => array( 'method' => true, 'action' => true ),
		);
	}

	/** The opt-in record for the subscriber edit screen: date, source, wording, pause, and tracking choice. Escaped. */
	public static function record_html( array $row ) {
		$lines = array();
		if ( ! empty( $row['consent_at'] ) ) {
			$lines[] = esc_html( sprintf( /* translators: %s: date. */ __( 'Date: %s', 'letterrip' ), get_date_from_gmt( $row['consent_at'], 'Y-m-d H:i' ) ) );
			$lines[] = esc_html( sprintf( /* translators: %s: source name. */ __( 'Source: %s', 'letterrip' ), LetterRip_Screen_Subscribers::source_label( $row['consent_source'] ) ) );
			$lines[] = esc_html( sprintf( /* translators: %s: wording the subscriber agreed to. */ __( 'Wording: %s', 'letterrip' ), '' !== (string) $row['consent_text'] ? $row['consent_text'] : __( 'Not recorded', 'letterrip' ) ) );
		} else {
			$lines[] = esc_html__( 'No consent recorded.', 'letterrip' );
		}
		if ( ! empty( $row['pause_until'] ) ) {
			$lines[] = esc_html( sprintf( /* translators: %s: date. */ __( 'Paused until: %s', 'letterrip' ), get_date_from_gmt( $row['pause_until'], 'Y-m-d' ) ) );
		}
		if ( ! empty( $row['tracking_optout'] ) ) {
			$lines[] = esc_html__( 'Opted out of open and click tracking.', 'letterrip' );
		}
		return implode( '<br>', $lines );
	}

	/** [letterrip_preferences]: the form on a site page. The link carries ?t=<token>. */
	public static function shortcode() {
		$token = isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the credential.
		if ( '' === $token ) {
			return '<p>' . esc_html__( 'Open the preferences link from a newsletter email to change preferences.', 'letterrip' ) . '</p>';
		}
		$notice = LetterRip_Notices::from_request( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		return wp_kses( self::page_html( $token, add_query_arg( 't', $token, get_permalink() ), $notice ), self::allowed_html() );
	}
}
