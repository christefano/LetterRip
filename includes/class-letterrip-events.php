<?php
/**
 * Newsletter events: sent, open, click, bounce, unsubscribe, and confirm, one row
 * each in letterrip_newsletter_events. Rows are recorded only while the setting
 * "Track opens and clicks" is on. With it off, record() does nothing. Feeds the
 * per-newsletter report and the subscriber Activity list.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Events {

	const TYPES     = array( 'sent', 'open', 'click', 'bounce', 'unsubscribe', 'confirm', 'delivery_failed', 'welcome', 'latest_issue' );
	/** Types saved even when tracking is off: they keep a one-time email to one. */
	const ALWAYS    = array( 'delivery_failed', 'welcome', 'latest_issue' );
	const PAGE_SIZE = 50;
	const MAX_ROWS  = 1000;

	public static function table() {
		return LetterRip_Schema::table( 'newsletter_events' );
	}

	/** Record one event. False when tracking is off, the type is unknown, or there is no subscriber. */
	public static function record( $type, $subscriber_id, $newsletter_id = 0, $url = null ) {
		global $wpdb;
		if ( ( ! in_array( $type, self::ALWAYS, true ) && ! LetterRip_Settings::track() ) || ! in_array( $type, self::TYPES, true ) || (int) $subscriber_id < 1 ) {
			return false;
		}
		return false !== $wpdb->insert(
			self::table(),
			array(
				'subscriber_id' => (int) $subscriber_id,
				'newsletter_id' => (int) $newsletter_id,
				'type'          => $type,
				'url'           => null === $url ? null : substr( (string) $url, 0, 500 ),
				'created_at'    => current_time( 'mysql', true ),
			)
		);
	}

	/** True when the subscriber has an event of this type, for one newsletter when an id is given. */
	public static function exists( $subscriber_id, $type, $newsletter_id = null ) {
		global $wpdb;
		$sql  = 'SELECT 1 FROM %i WHERE subscriber_id = %d AND type = %s';
		$args = array( self::table(), (int) $subscriber_id, (string) $type );
		if ( null !== $newsletter_id ) {
			$sql   .= ' AND newsletter_id = %d';
			$args[] = (int) $newsletter_id;
		}
		return null !== $wpdb->get_var( $wpdb->prepare( $sql . ' LIMIT 1', $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- placeholders are fixed above.
	}

	/** Remove every event of one subscriber (erase request, deleted row). */
	public static function delete_for_subscriber( $subscriber_id ) {
		global $wpdb;
		return false !== $wpdb->delete( self::table(), array( 'subscriber_id' => (int) $subscriber_id ), array( '%d' ) );
	}

	public static function privacy_page( $subscriber_id, $page ) {
		global $wpdb;
		$offset = ( max( 1, (int) $page ) - 1 ) * self::PAGE_SIZE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Stable indexed pages of a subscriber's activity.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT e.id, e.type, e.url, e.created_at, n.subject FROM %i e LEFT JOIN %i n ON n.id = e.newsletter_id WHERE e.subscriber_id = %d ORDER BY e.created_at DESC, e.id DESC LIMIT %d OFFSET %d', self::table(), LetterRip_Store::table(), $subscriber_id, self::PAGE_SIZE + 1, $offset ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			return new \WP_Error( 'letterrip_activity_export', __( 'Newsletter activity could not be exported. Try again.', 'letterrip' ) );
		}
		$more = count( $rows ) > self::PAGE_SIZE;
		$rows = array_slice( $rows, 0, self::PAGE_SIZE );
		foreach ( $rows as &$row ) {
			$row['text'] = self::label( $row );
		}
		return array(
			'rows' => $rows,
			'more' => $more,
		);
	}

	/** Expire only optional opens and clicks, in bounded work, when an administrator enables retention. */
	public static function prune( $days ) {
		global $wpdb;
		if ( $days < 1 ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bounded cleanup of expired optional tracking.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE type IN ('open','click') AND created_at < %s LIMIT 1000", self::table(), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}

	/** Counts for one newsletter. @return array{sent: int, opens: int, clicks: int, links: array[]} unique opens and clicks are per subscriber. */
	public static function report( $newsletter_id ) {
		global $wpdb;
		$t   = self::table();
		$id  = (int) $newsletter_id;
		$sql = "SELECT type, COUNT(*) AS n, COUNT(DISTINCT subscriber_id) AS u FROM {$t} WHERE newsletter_id = %d GROUP BY type";
		$out = array(
			'sent'   => 0,
			'opens'  => 0,
			'clicks' => 0,
			'links'  => array(),
		);
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( $sql, $id ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table name from LetterRip_Schema::table().
			if ( 'sent' === $r['type'] ) {
				$out['sent'] = (int) $r['u'];
			} elseif ( 'open' === $r['type'] ) {
				$out['opens'] = (int) $r['u'];
			} elseif ( 'click' === $r['type'] ) {
				$out['clicks'] = (int) $r['u'];
			}
		}
		$out['links'] = (array) $wpdb->get_results( $wpdb->prepare( "SELECT url, COUNT(*) AS clicks, COUNT(DISTINCT subscriber_id) AS people FROM {$t} WHERE newsletter_id = %d AND type = 'click' AND url IS NOT NULL GROUP BY url ORDER BY clicks DESC, url ASC LIMIT 5", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
		return $out;
	}

	/** The plain report table for a sent newsletter. Escaped. */
	public static function report_html( array $newsletter ) {
		$r = self::report( (int) $newsletter['id'] );
		if ( ! LetterRip_Settings::track() && 0 === $r['sent'] ) {
			return '<h3>' . esc_html__( 'Opens and clicks', 'letterrip' ) . '</h3><p>' . esc_html__( 'Tracking was off for this newsletter. Turn on Track opens and clicks in Settings to record them for the next one.', 'letterrip' ) . '</p>';
		}
		$out  = '<h3>' . esc_html__( 'Opens and clicks', 'letterrip' ) . '</h3>';
		$out .= '<table class="widefat striped" style="max-width:680px;"><tbody>';
		$out .= '<tr><th scope="row">' . esc_html__( 'Sent', 'letterrip' ) . '</th><td>' . (int) $r['sent'] . '</td></tr>';
		$out .= '<tr><th scope="row">' . esc_html__( 'Unique opens', 'letterrip' ) . '</th><td>' . (int) $r['opens'] . '</td></tr>';
		$out .= '<tr><th scope="row">' . esc_html__( 'Unique clicks', 'letterrip' ) . '</th><td>' . (int) $r['clicks'] . '</td></tr>';
		$out .= '</tbody></table>';
		$out .= '<p class="description">' . esc_html__( 'Opens are approximate. Some mail apps load images by themselves, and some block them.', 'letterrip' ) . '</p>';
		if ( $r['links'] ) {
			$out .= '<table class="widefat striped" style="max-width:680px;"><thead><tr><th scope="col">' . esc_html__( 'Top links', 'letterrip' ) . '</th><th scope="col">' . esc_html__( 'Clicks', 'letterrip' ) . '</th><th scope="col">' . esc_html__( 'People', 'letterrip' ) . '</th></tr></thead><tbody>';
			foreach ( $r['links'] as $l ) {
				$out .= '<tr><td style="word-break:break-all;">' . esc_html( $l['url'] ) . '</td><td>' . (int) $l['clicks'] . '</td><td>' . (int) $l['people'] . '</td></tr>';
			}
			$out .= '</tbody></table>';
		}
		return $out;
	}

	/**
	 * Activity rows for one subscriber, newest first: the signup, then each event.
	 *
	 * @return array{rows: array[], more: bool} Each row: at (UTC mysql time), text.
	 */
	public static function activity( array $subscriber, $limit = self::PAGE_SIZE ) {
		global $wpdb;
		$limit = max( 1, min( self::MAX_ROWS, (int) $limit ) );
		$t     = self::table();
		$n     = LetterRip_Store::table();
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT e.type, e.url, e.created_at, n.subject FROM {$t} e LEFT JOIN {$n} n ON n.id = e.newsletter_id WHERE e.subscriber_id = %d ORDER BY e.created_at DESC, e.id DESC LIMIT %d", (int) $subscriber['id'], $limit + 1 ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from LetterRip_Schema::table().
		$more  = count( $rows ) > $limit;
		$rows  = array_slice( $rows, 0, $limit );
		$out   = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'at'   => (string) $r['created_at'],
				'text' => self::label( $r ),
			);
		}
		if ( ! $more && ! empty( $subscriber['created_at'] ) ) {
			$src   = ! empty( $subscriber['consent_source'] ) ? ' (' . $subscriber['consent_source'] . ')' : '';
			$out[] = array(
				'at'   => (string) $subscriber['created_at'],
				'text' => __( 'Signed up', 'letterrip' ) . $src,
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( $b['at'], $a['at'] ); // Stable for equal times in PHP 8, and the query order is kept.
			}
		);
		return array(
			'rows' => $out,
			'more' => $more,
		);
	}

	protected static function label( array $r ) {
		$what = ! empty( $r['subject'] ) ? ': ' . $r['subject'] : '';
		switch ( $r['type'] ) {
			case 'delivery_failed':
				return __( 'Delivery failed or could not be confirmed', 'letterrip' ) . $what;
			case 'sent':
				return __( 'Newsletter sent', 'letterrip' ) . $what;
			case 'open':
				return __( 'Opened', 'letterrip' ) . $what;
			case 'click':
				return __( 'Clicked a link', 'letterrip' ) . $what . ( ! empty( $r['url'] ) ? ' (' . $r['url'] . ')' : '' );
			case 'welcome':
				return __( 'Welcome email sent', 'letterrip' );
			case 'latest_issue':
				return __( 'Latest issue sent after subscribing', 'letterrip' ) . $what;
			case 'bounce':
				return __( 'Marked as bounced', 'letterrip' );
			case 'unsubscribe':
				return __( 'Unsubscribed', 'letterrip' );
			default:
				return __( 'Confirmed the subscription', 'letterrip' );
		}
	}

	/** The Activity block for the subscriber edit screen. Escaped. $limit grows by one page per Show more link. */
	public static function activity_html( array $subscriber, $limit, $more_url ) {
		$a   = self::activity( $subscriber, $limit );
		$out = '<h3>' . esc_html__( 'Activity', 'letterrip' ) . '</h3>';
		if ( ! LetterRip_Settings::track() ) {
			$out .= '<p class="description">' . esc_html__( 'Tracking is off. Only events recorded while Track opens and clicks was on are listed.', 'letterrip' ) . '</p>';
		}
		if ( ! $a['rows'] ) {
			return $out . '<p>' . esc_html__( 'No activity recorded.', 'letterrip' ) . '</p>';
		}
		$out .= '<ul>';
		foreach ( $a['rows'] as $r ) {
			$out .= '<li>' . esc_html( get_date_from_gmt( $r['at'], 'Y-m-d H:i' ) . ' ' . $r['text'] ) . '</li>';
		}
		$out .= '</ul>';
		if ( $a['more'] ) {
			$out .= '<p><a href="' . esc_url( $more_url ) . '">' . esc_html__( 'Show more', 'letterrip' ) . '</a></p>';
		}
		return $out;
	}
}
