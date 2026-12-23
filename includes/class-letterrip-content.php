<?php
/**
 * Site content for a newsletter: recent posts and upcoming events (The Events
 * Calendar, when it is active). Feeds the Insert content panel in the editor and
 * the drafts built from a post or from the week. A draft is never sent from here.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Content {

	const ROUTE = 'draft_from_post';

	public static function init() {
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
	}

	/** One item: kind (post or event), title, url, date text, excerpt. */
	private static function item( $kind, $title, $url, $date, $excerpt ) {
		return array(
			'kind'    => $kind,
			'title'   => wp_strip_all_tags( (string) $title ),
			'url'     => (string) $url,
			'date'    => (string) $date,
			'excerpt' => trim( wp_strip_all_tags( (string) $excerpt ) ),
		);
	}

	/** Published posts, newest first. $days 0 means no date limit. $now is a Unix time (the current time when null). */
	public static function posts( $limit, $days = 0, $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$args = array(
			'post_type'        => 'post',
			'post_status'      => 'publish',
			'posts_per_page'   => max( 1, (int) $limit ),
			'orderby'          => 'date',
			'order'            => 'DESC',
			'suppress_filters' => true,
			'has_password'     => false,
		);
		if ( $days > 0 ) {
			$args['date_query'] = array( array( 'after' => gmdate( 'Y-m-d H:i:s', $now - (int) $days * DAY_IN_SECONDS ), 'inclusive' => true, 'column' => 'post_date_gmt' ) );
		}
		$out = array();
		foreach ( get_posts( $args ) as $post ) {
			$out[] = self::item( 'post', get_the_title( $post ), get_permalink( $post ), get_the_date( '', $post ), has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( strip_shortcodes( $post->post_content ), 40 ) );
		}
		return $out;
	}

	/** True when The Events Calendar can list events. */
	public static function events_available() {
		return function_exists( 'tribe_get_events' );
	}

	/** Events that start in the next $days days, soonest first. */
	public static function events( $limit, $days, $now = null ) {
		if ( ! self::events_available() ) {
			return array();
		}
		$now = null === $now ? time() : (int) $now;
		$out = array();
		foreach ( (array) tribe_get_events(
			array(
				'posts_per_page' => max( 1, (int) $limit ),
				'start_date'     => wp_date( 'Y-m-d H:i:s', $now ),
				'end_date'       => wp_date( 'Y-m-d H:i:s', $now + (int) $days * DAY_IN_SECONDS ),
				'eventDisplay'   => 'list',
			)
		) as $event ) {
			$out[] = self::item( 'event', get_the_title( $event ), get_permalink( $event ), function_exists( 'tribe_get_start_date' ) ? tribe_get_start_date( $event, false, get_option( 'date_format' ) ) : '', has_excerpt( $event ) ? $event->post_excerpt : wp_trim_words( strip_shortcodes( $event->post_content ), 30 ) );
		}
		return $out;
	}

	/** Newest items of an RSS or Atom feed, or a WP_Error when it can't be read. WordPress refuses private addresses. */
	public static function feed( $url, $limit ) {
		require_once ABSPATH . WPINC . '/feed.php';
		$minutes = static function () {
			return 5 * MINUTE_IN_SECONDS;
		};
		add_filter( 'wp_feed_cache_transient_lifetime', $minutes, 99 );
		$feed = fetch_feed( $url );
		remove_filter( 'wp_feed_cache_transient_lifetime', $minutes, 99 );
		if ( is_wp_error( $feed ) ) {
			return $feed;
		}
		$plain = static function ( $text ) {
			return html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		};
		$out   = array();
		foreach ( $feed->get_items( 0, max( 1, (int) $limit ) ) as $entry ) {
			$link = $plain( $entry->get_permalink() );
			if ( '' !== $link ) {
				$time  = (int) $entry->get_date( 'U' );
				$out[] = self::item( 'feed', $plain( $entry->get_title() ), $link, $time ? wp_date( get_option( 'date_format' ), $time ) : '', $plain( wp_trim_words( (string) $entry->get_description(), 40 ) ) );
			}
		}
		return $out;
	}

	/** The small block an item inserts: title link, date, excerpt. */
	public static function item_html( array $i ) {
		$html = '<p><strong><a href="' . esc_url( $i['url'] ) . '">' . esc_html( $i['title'] ) . '</a></strong>';
		if ( '' !== $i['date'] ) {
			$html .= '<br><em>' . esc_html( $i['date'] ) . '</em>';
		}
		$html .= '</p>';
		if ( '' !== $i['excerpt'] ) {
			$html .= '<p>' . esc_html( $i['excerpt'] ) . '</p>';
		}
		return $html;
	}

	/** The Insert content panel: one button per item. The editor script inserts the block at the cursor. */
	public static function panel_html() {
		$groups = array(
			__( 'Recent posts', 'letterrip' ) => self::posts( 20 ),
		);
		if ( self::events_available() ) {
			$groups[ __( 'Upcoming events (next 60 days)', 'letterrip' ) ] = self::events( 20, 60 );
		}
		$out = '<details id="letterrip-insert-panel" class="letterrip-insert-panel" style="margin:0 0 12px;max-width:680px;"><summary><strong>' . esc_html__( 'Insert content', 'letterrip' ) . '</strong></summary>';
		foreach ( $groups as $title => $items ) {
			$out .= '<h4>' . esc_html( $title ) . '</h4>';
			if ( ! $items ) {
				$out .= '<p class="description">' . esc_html__( 'Nothing to insert.', 'letterrip' ) . '</p>';
				continue;
			}
			$out .= '<ul style="margin:0 0 8px;">';
			foreach ( $items as $i ) {
				$out .= '<li><button type="button" class="button button-small" data-letterrip-insert="' . esc_attr( self::item_html( $i ) ) . '">' . esc_html( $i['title'] ) . '</button> <span class="description">' . esc_html( $i['date'] ) . '</span></li>';
			}
			$out .= '</ul>';
		}
		return $out . '</details>';
	}

	/** The panel, and its script, on the editor. */
	public static function render_panel() {
		echo self::panel_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in panel_html().
		wp_enqueue_script( 'letterrip-insert-content', LETTERRIP_URL . 'assets/js/insert-content.js', array(), filemtime( LETTERRIP_PATH . 'assets/js/insert-content.js' ), true );
	}

	/** A "Create newsletter draft" link under a published post. */
	public static function row_action( array $actions, $post ) {
		if ( 'post' !== $post->post_type || 'publish' !== $post->post_status || ! current_user_can( LetterRip_Actions::CAP ) || ! current_user_can( 'edit_posts' ) ) {
			return $actions;
		}
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'letterrip_newsletter_' . self::ROUTE,
					'post'   => (int) $post->ID,
				),
				admin_url( 'admin-post.php' )
			),
			LetterRip_Actions::nonce_name( self::ROUTE )
		);
		$actions['letterrip_draft'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Create newsletter draft', 'letterrip' ) . '</a>';
		return $actions;
	}

	/** Save a draft that carries the items. Returns the issue id, or 0 when the subject is empty. */
	public static function save_draft( $subject, $body_html ) {
		return LetterRip_Store::save( 0, $subject, $body_html, 'announcement' );
	}

	/** The draft for one post: its title, its excerpt, and a Read more link. */
	public static function draft_from_post( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status || ! empty( $post->post_password ) ) {
			return -1;
		}
		$excerpt = has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( strip_shortcodes( $post->post_content ), 60 );
		$body    = '<p>' . esc_html( trim( wp_strip_all_tags( $excerpt ) ) ) . '</p><p><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html__( 'Read more', 'letterrip' ) . '</a></p>';
		return self::save_draft( get_the_title( $post ), $body );
	}
}
