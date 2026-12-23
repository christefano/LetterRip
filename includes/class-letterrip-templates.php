<?php
/**
 * Newsletter templates: four starting points as PHP strings. Inline CSS only
 * (mail clients drop style blocks). A body is run through wp_kses_post when it
 * is saved; {unsubscribe_url}, {first_name} and the other merge tags are filled
 * per subscriber at send time.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Templates {

	const OPTION = 'letterrip_newsletter_custom_templates';
	const LIMIT  = 50;
	const PREFIX = 'custom-';

	/** The three built-in templates, slug => label. */
	public static function builtin() {
		return array(
			'announcement' => __( 'Plain announcement', 'letterrip' ),
			'results'      => __( 'News recap', 'letterrip' ),
			'invitation'   => __( 'Event invitation', 'letterrip' ),
		);
	}

	/** Saved templates, id => array( id, name, subject, body ). */
	public static function custom() {
		$all = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		$out = array();
		foreach ( is_array( $all ) ? $all : array() as $row ) {
			if ( is_array( $row ) && ! empty( $row['id'] ) && isset( $row['name'] ) ) {
				$out[ (int) $row['id'] ] = array(
					'id'      => (int) $row['id'],
					'name'    => (string) $row['name'],
					'subject' => isset( $row['subject'] ) ? (string) $row['subject'] : '',
					'body'    => isset( $row['body'] ) ? (string) $row['body'] : '',
				);
			}
		}
		return $out;
	}

	public static function custom_get( $id ) {
		$all = self::custom();
		return isset( $all[ (int) $id ] ) ? $all[ (int) $id ] : null;
	}

	/** The saved template behind a slug such as custom-3, or null. */
	public static function custom_for_slug( $slug ) {
		return 0 === strpos( (string) $slug, self::PREFIX ) ? self::custom_get( (int) substr( $slug, strlen( self::PREFIX ) ) ) : null;
	}

	/** Template slug => label: the built-in ones first, then the saved ones in the order they were added. */
	public static function labels() {
		$out = self::builtin();
		foreach ( self::custom() as $id => $row ) {
			$out[ self::PREFIX . $id ] = $row['name'];
		}
		return $out;
	}

	public static function valid( $slug ) {
		return isset( self::labels()[ $slug ] );
	}

	/**
	 * Create (id 0) or update a saved template. Returns the id, 0 when the name is
	 * empty, or -1 when the limit is reached. The body goes through wp_kses_post.
	 */
	public static function custom_save( $id, $name, $subject, $body ) {
		$name = mb_substr( trim( sanitize_text_field( (string) $name ) ), 0, 60 );
		if ( '' === $name ) {
			return 0;
		}
		$all = self::custom();
		$id  = (int) $id;
		if ( $id && ! isset( $all[ $id ] ) ) {
			return 0;
		}
		if ( ! $id ) {
			if ( count( $all ) >= self::LIMIT ) {
				return -1;
			}
			$id = $all ? max( array_keys( $all ) ) + 1 : 1;
		}
		$all[ $id ] = array(
			'id'      => $id,
			'name'    => $name,
			'subject' => mb_substr( sanitize_text_field( (string) $subject ), 0, 191 ),
			'body'    => wp_kses_post( (string) $body ),
		);
		update_option( self::OPTION, array_values( $all ), false );
		return $id;
	}

	public static function custom_delete( $id ) {
		$all = self::custom();
		if ( ! isset( $all[ (int) $id ] ) ) {
			return false;
		}
		unset( $all[ (int) $id ] );
		update_option( self::OPTION, array_values( $all ), false );
		return true;
	}

	/** The starting body for a template, as HTML. */
	public static function starter( $slug ) {
		$saved = self::custom_for_slug( $slug );
		if ( $saved ) {
			return $saved['body'];
		}
		$p = 'margin:0 0 14px;font-size:16px;line-height:1.5;';
		$h = static function ( $title ) {
			return '<h2 style="margin:0 0 14px;font-size:22px;">' . esc_html( $title ) . '</h2>';
		};
		$line = static function ( $text ) use ( $p ) {
			return '<p style="' . $p . '">' . esc_html( $text ) . '</p>';
		};
		$hello = $line( __( 'Hello {first_name},', 'letterrip' ) );
		switch ( $slug ) {
			case 'results':
				return $h( __( 'News recap', 'letterrip' ) ) . $hello
					. $line( __( 'Here is what happened at our last event. Thank you to everyone who joined us.', 'letterrip' ) )
					. '<p style="' . $p . '"><strong>' . esc_html__( 'Highlights:', 'letterrip' ) . '</strong> ' . esc_html__( 'Add the main takeaway here.', 'letterrip' ) . '</p>'
					. $line( __( 'Visit our website for upcoming events.', 'letterrip' ) );
			case 'invitation':
				return $h( __( 'Event invitation', 'letterrip' ) ) . $hello
					. $line( __( 'Join us for our next event.', 'letterrip' ) )
					. '<p style="' . $p . '"><strong>' . esc_html__( 'Date:', 'letterrip' ) . '</strong> ' . esc_html__( 'Day, Month 00', 'letterrip' ) . '<br><strong>' . esc_html__( 'Time:', 'letterrip' ) . '</strong> 00:00<br><strong>' . esc_html__( 'Place:', 'letterrip' ) . '</strong> ' . esc_html__( 'Venue, City', 'letterrip' ) . '<br><strong>' . esc_html__( 'Entry fee:', 'letterrip' ) . '</strong> $00</p>'
					. $line( __( 'Register on our website before the deadline.', 'letterrip' ) );
			default:
				return $h( __( 'News update', 'letterrip' ) ) . $hello
					. $line( __( 'Write the announcement here.', 'letterrip' ) );
		}
	}

	/**
	 * Wrap a body in the shared layout. $footer_html carries the unsubscribe
	 * line; it is already escaped by the caller.
	 */
	public static function wrap( $body_html, $site_name, $footer_html ) {
		return '<!DOCTYPE html><html lang="' . preg_replace( '/[^A-Za-z-]/', '', function_exists( 'get_bloginfo' ) ? str_replace( '_', '-', (string) get_bloginfo( 'language' ) ) : 'en' ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . htmlspecialchars( (string) $site_name, ENT_QUOTES, 'UTF-8' ) . '</title></head>'
			. '<body style="margin:0;padding:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;"><tr><td align="center" style="padding:24px 12px;">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:6px;">'
			. '<tr><td class="rn-email-header" style="padding:18px 28px;border-bottom:1px solid #e5e7eb;font-size:14px;font-weight:bold;color:#374151;">' . htmlspecialchars( (string) $site_name, ENT_QUOTES, 'UTF-8' ) . '</td></tr>'
			. '<tr><td class="rn-body" style="padding:28px;">' . $body_html . '</td></tr>'
			. '<tr><td class="rn-email-footer" style="padding:18px 28px;border-top:1px solid #e5e7eb;font-size:12px;line-height:1.5;color:#6b7280;">' . $footer_html . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	/** The footer line with the unsubscribe link. Both values are escaped here. */
	public static function footer( $unsubscribe_url, $link_color = '#475569', $preferences_url = '' ) {
		$link = '<a href="' . htmlspecialchars( (string) $unsubscribe_url, ENT_QUOTES, 'UTF-8' ) . '" style="color:' . htmlspecialchars( $link_color, ENT_QUOTES, 'UTF-8' ) . ';text-decoration:underline;">' . esc_html__( 'unsubscribe', 'letterrip' ) . '</a>';
		/* translators: %s: the linked word unsubscribe */
		$out = sprintf( esc_html__( 'To stop receiving these messages, %s.', 'letterrip' ), $link );
		if ( '' !== (string) $preferences_url ) {
			$out .= ' <a href="' . htmlspecialchars( (string) $preferences_url, ENT_QUOTES, 'UTF-8' ) . '" style="color:' . htmlspecialchars( $link_color, ENT_QUOTES, 'UTF-8' ) . ';text-decoration:underline;">' . esc_html__( 'Manage preferences', 'letterrip' ) . '</a>.';
		}
		return $out;
	}
}
