<?php
/**
 * Web editions: a chosen issue is mirrored into a public post type, so the
 * schema does not change. The edition holds the body only. Subscriber tags
 * are emptied, links that hold a personal URL lose the link, and tracking is
 * never applied. The issue id lives in the post meta _letterrip_issue_id.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Editions {

	const TYPE = 'letterrip_edition';
	const META = '_letterrip_issue_id';
	const FLAG = 'letterrip_editions_flushed';

	/** Merge tags that name one subscriber or carry a personal link. */
	const PERSONAL = array( 'first_name', 'last_name', 'years_subscribed', 'unsubscribe_url', 'confirm_url', 'preferences_url' );

	/** issue id => post id (0 for none). Cleared whenever an edition changes. */
	private static $cache = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'post_type_link', array( __CLASS__, 'search_link' ), PHP_INT_MAX, 2 ); // Last, so a permalink plugin cannot drop the text fragment.
	}

	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Newsletter editions', 'letterrip' ),
					'singular_name' => __( 'Newsletter edition', 'letterrip' ),
				),
				'public'              => true,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'has_archive'         => 'newsletter',
				'exclude_from_search' => false,
				'rewrite'             => array(
					'slug'       => 'newsletter',
					'with_front' => false,
				),
				'supports'            => array( 'title', 'editor' ),
			)
		);
		add_shortcode( 'letterrip_archive', array( __CLASS__, 'shortcode' ) );
		register_block_type( LETTERRIP_PATH . 'block-archive', array( 'render_callback' => array( __CLASS__, 'block' ) ) );
		if ( '1' !== (string) get_option( self::FLAG ) ) {
			flush_rewrite_rules( false );
			update_option( self::FLAG, '1', false );
		}
	}

	/** The edition post id for an issue, in any status except trash. 0 when none. */
	public static function post_id( $issue_id ) {
		$issue_id = (int) $issue_id;
		if ( ! isset( self::$cache[ $issue_id ] ) ) {
			$ids                       = get_posts(
				array(
					'post_type'      => self::TYPE,
					'post_status'    => array( 'draft', 'publish' ),
					'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lookup by issue id.
					'meta_value'     => $issue_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			self::$cache[ $issue_id ] = $ids ? (int) $ids[0] : 0;
		}
		return self::$cache[ $issue_id ];
	}

	/** True when the issue has an edition, published or not. */
	public static function wanted( $issue_id ) {
		return self::post_id( $issue_id ) > 0;
	}

	/** The public URL, or '' when the edition is not published. */
	public static function url( $issue_id ) {
		$id = self::post_id( $issue_id );
		return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Keep (or create) a draft edition, or drop one that is not published.
	 * A published edition is never removed by this call.
	 */
	public static function want( $issue_id, $on ) {
		$id = self::post_id( $issue_id );
		if ( $on ) {
			if ( ! $id ) {
				$issue = LetterRip_Store::get( $issue_id );
				if ( $issue ) {
					self::write( $issue, 'draft' );
				}
			}
		} elseif ( $id && 'draft' === get_post_status( $id ) ) {
			wp_delete_post( $id, true );
		}
		self::$cache = array();
	}

	/** Publish the edition for an issue, creating it when needed. True when it is public. */
	public static function publish( $issue_id ) {
		$issue = LetterRip_Store::get( $issue_id );
		if ( ! $issue ) {
			return false;
		}
		return self::write( $issue, 'publish' ) > 0;
	}

	/** Take a published edition off the web. It becomes a draft. */
	public static function unpublish( $issue_id ) {
		$id = self::post_id( $issue_id );
		if ( ! $id || 'publish' !== get_post_status( $id ) ) {
			return false;
		}
		$done        = (bool) wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		self::$cache = array();
		return $done;
	}

	/** Called when a send starts: publish the edition the issue asked for. */
	public static function on_send_start( $issue_id ) {
		$id = self::post_id( $issue_id );
		if ( $id && 'draft' === get_post_status( $id ) ) {
			self::publish( $issue_id );
		}
	}

	private static function write( array $issue, $status ) {
		$id   = self::post_id( $issue['id'] );
		$data = array(
			'post_type'    => self::TYPE,
			'post_status'  => $status,
			'post_title'   => self::public_text( $issue['subject'] ),
			'post_content' => self::public_content( $issue['body'] ),
		);
		if ( $id ) {
			$data['ID'] = $id;
			$id         = wp_update_post( $data, true );
		} else {
			$data['post_author'] = get_current_user_id();
			$id                  = wp_insert_post( $data, true );
		}
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		update_post_meta( $id, self::META, (int) $issue['id'] );
		self::$cache = array();
		return (int) $id;
	}

	/** A subject or other short text with the personal merge tags emptied. */
	public static function public_text( $text ) {
		return trim( preg_replace( '/ +,/', ',', self::strip_tags_personal( wp_strip_all_tags( (string) $text ) ) ) );
	}

	/** The body for the public page. No tracking, no personal tag, no personal link. */
	public static function public_content( $html ) {
		$html = wp_kses_post( (string) $html );
		// A link whose address is a personal URL loses the link and keeps its text.
		$html = preg_replace_callback(
			'#<a\b[^>]*>(.*?)</a>#is',
			static function ( $m ) {
				return preg_match( '/\{(unsubscribe_url|confirm_url|preferences_url)\}/', $m[0] ) ? $m[1] : $m[0];
			},
			$html
		);
		return preg_replace( '/ +,/', ',', self::strip_tags_personal( $html ) );
	}

	private static function strip_tags_personal( $text ) {
		return preg_replace( '/\{(?:' . implode( '|', self::PERSONAL ) . ')\}/', '', (string) $text );
	}

	/** Editions, newest first. @return \WP_Post[] */
	public static function latest( $count ) {
		return get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => max( 1, min( 100, (int) $count ) ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
	}

	/** A list of editions: title, date, link. Used by the shortcode and the block. */
	public static function archive_html( $count ) {
		$posts = self::latest( $count );
		if ( ! $posts ) {
			return '<p class="letterrip-archive-empty">' . esc_html__( 'No newsletters are published yet.', 'letterrip' ) . '</p>';
		}
		$out = '<ul class="letterrip-archive">';
		foreach ( $posts as $post ) {
			$out .= '<li><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a> <time datetime="' . esc_attr( get_the_date( 'c', $post ) ) . '">' . esc_html( get_the_date( '', $post ) ) . '</time></li>';
		}
		return $out . '</ul>';
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'count' => 10 ), (array) $atts, 'letterrip_archive' );
		return self::archive_html( (int) $atts['count'] );
	}

	public static function block( $attributes ) {
		$count = isset( $attributes['count'] ) ? (int) $attributes['count'] : 10;
		return '<div ' . get_block_wrapper_attributes() . '>' . self::archive_html( $count ) . '</div>';
	}

	/** On a search results page the link opens the page at the matching text. */
	public static function search_link( $url, $post ) {
		if ( is_admin() || ! $post || self::TYPE !== $post->post_type || ! is_search() ) {
			return $url;
		}
		$term = trim( (string) get_search_query( false ) );
		if ( '' === $term ) {
			return $url;
		}
		return $url . '#:~:text=' . str_replace( '-', '%2D', rawurlencode( $term ) );
	}

	/** The "View this issue on the web" line for the HTML part of an email. */
	public static function web_link_html( $issue_id ) {
		$url = self::url( $issue_id );
		if ( '' === $url ) {
			return '';
		}
		return '<p style="margin:0;padding:8px 12px;text-align:center;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.4;"><a href="' . esc_url( $url ) . '" style="color:#475569;text-decoration:underline;">' . esc_html__( 'View this issue on the web', 'letterrip' ) . '</a></p>';
	}

	/** The same line for the plain text part. */
	public static function web_link_text( $issue_id ) {
		$url = self::url( $issue_id );
		return '' === $url ? '' : __( 'View this issue on the web: ', 'letterrip' ) . $url . "\n\n";
	}
}
