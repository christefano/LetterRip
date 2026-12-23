<?php
/**
 * Webhooks: a signed JSON message to each saved address when someone subscribes or
 * unsubscribes, or when an issue finishes sending. Events are queued in a table and
 * sent by WP-Cron with retries. The queue holds ids only, and the message is built
 * when it is sent. See docs/SPEC.md.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Webhooks {

	const HOOK          = 'letterrip_webhooks';
	const SECRET_OPTION = 'letterrip_webhook_secret';
	const MAX_URLS      = 5;
	const TIMEOUT       = 5;
	const KEEP_DAYS     = 30;
	/** Seconds from one failed try to the next. The last failure ends the delivery. */
	const RETRY_AFTER = array( 60, 300, 1800, 7200, 43200 );
	const STATUS_FOR  = array(
		'subscriber.subscribed'   => LetterRip_Rules::STATUS_SUBSCRIBED,
		'subscriber.unsubscribed' => LetterRip_Rules::STATUS_UNSUBSCRIBED,
	);

	private static $wake = false;

	public static function init() {
		add_action( 'letterrip_subscribed', array( __CLASS__, 'on_subscribed' ) );
		add_action( 'letterrip_unsubscribed', array( __CLASS__, 'on_unsubscribed' ) );
		add_action( 'letterrip_issue_finished', array( __CLASS__, 'on_issue_finished' ) );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	public static function table() {
		return LetterRip_Schema::table( 'webhook_deliveries' );
	}

	public static function on_subscribed( $id ) {
		self::queue( 'subscriber.subscribed', $id );
	}

	public static function on_unsubscribed( $id ) {
		self::queue( 'subscriber.unsubscribed', $id );
	}

	public static function on_issue_finished( $id ) {
		self::queue( 'issue.finished', $id );
	}

	/** One row per saved address. */
	private static function queue( $event, $object_id ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		foreach ( self::urls() as $url ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own queue table.
			$wpdb->insert(
				self::table(),
				array(
					'delivery_key' => wp_generate_uuid4(),
					'event'        => $event,
					'object_id'    => (int) $object_id,
					'url'          => $url,
					'next_at'      => $now,
					'created_at'   => $now,
				)
			);
			if ( ! self::$wake ) {
				// After the request, because an event may be queued inside a transaction that rolls back.
				self::$wake = true;
				add_action( 'shutdown', array( __CLASS__, 'wake' ) );
			}
		}
	}

	/** Ask WP-Cron for a pass now. The five-minute maintenance run also makes one. */
	public static function wake() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}
	}

	/** Saved addresses. @return string[] */
	public static function urls() {
		$options = (array) get_option( LetterRip_Settings::OPTION, array() );
		return isset( $options['webhook_urls'] ) && is_array( $options['webhook_urls'] ) ? $options['webhook_urls'] : array();
	}

	/** Addresses from the Settings box, one per line. Null when any line can't be used. */
	public static function parse_urls( $text ) {
		$urls = array();
		foreach ( preg_split( '/\s+/', is_string( $text ) ? $text : '', -1, PREG_SPLIT_NO_EMPTY ) as $line ) {
			$url = esc_url_raw( $line, array( 'https' ) );
			if ( $url !== $line || ! self::allowed_url( $url ) ) {
				return null;
			}
			$urls[ $url ] = $url;
		}
		return count( $urls ) > self::MAX_URLS ? null : array_values( $urls );
	}

	/** Shape only: https, a host name, no sign-in details. The host's address is checked before each request. */
	private static function allowed_url( $url ) {
		$parts = wp_parse_url( $url );
		return is_array( $parts ) && 'https' === strtolower( $parts['scheme'] ?? '' ) && strlen( $url ) <= 500
			&& ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && ! isset( $parts['fragment'] )
			&& in_array( $parts['port'] ?? 443, array( 443, 8080 ), true )
			&& 1 === preg_match( '/\A(?=.*[a-z])[a-z0-9.-]+\z/i', $parts['host'] ?? '' );
	}

	/** True for an address on the public internet. */
	public static function is_public_ip( $ip ) {
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		$long = ip2long( $ip );
		// Special ranges that the PHP filter lets through.
		foreach ( array( '100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4' ) as $range ) {
			list( $base, $bits ) = explode( '/', $range );
			$mask                = -1 << ( 32 - (int) $bits );
			if ( ( $long & $mask ) === ( ip2long( $base ) & $mask ) ) {
				return false;
			}
		}
		return true;
	}

	/** The address to connect to, or '' when the host has none or any of them is internal. */
	private static function resolve( $host ) {
		$ips = gethostbynamel( $host );
		if ( ! $ips || array_filter( $ips, array( __CLASS__, 'is_public_ip' ) ) !== $ips ) {
			return '';
		}
		return $ips[0];
	}

	/** The signing secret. Made the first time it is needed. */
	public static function secret() {
		$secret = get_option( self::SECRET_OPTION );
		return is_string( $secret ) && '' !== $secret ? $secret : self::new_secret();
	}

	public static function new_secret() {
		$secret = bin2hex( random_bytes( 32 ) );
		update_option( self::SECRET_OPTION, $secret, false );
		return $secret;
	}

	public static function signature( $secret, $time, $body ) {
		return 't=' . (int) $time . ',v1=' . hash_hmac( 'sha256', (int) $time . '.' . $body, $secret );
	}

	/** The event data, or null when the delivery is out of date and must not go out. */
	private static function data( array $row ) {
		$id = (int) $row['object_id'];
		if ( 'issue.finished' === $row['event'] ) {
			$issue = LetterRip_Store::get( $id );
			if ( ! $issue || ! in_array( $issue['status'], array( 'sent', 'partial', 'failed' ), true ) ) {
				return null;
			}
			return array(
				'id'          => $id,
				'subject'     => $issue['subject'],
				'status'      => $issue['status'],
				'recipients'  => (int) $issue['recipient_count'],
				'sent'        => (int) $issue['sent_count'],
				'failed'      => (int) $issue['failed_count'],
				'finished_at' => self::iso( $issue['sent_at'] ),
			);
		}
		$subscriber = LetterRip_Subscribers::get( $id );
		// A contact that is gone still counts as an unsubscribe, but never as a new subscription.
		$status = $subscriber ? $subscriber['status'] : LetterRip_Rules::STATUS_UNSUBSCRIBED;
		if ( self::STATUS_FOR[ $row['event'] ] !== $status ) {
			return null;
		}
		return array(
			'id'     => $id,
			'email'  => $subscriber ? $subscriber['email'] : null,
			'status' => $status,
			'source' => $subscriber ? $subscriber['consent_source'] : '',
		);
	}

	private static function iso( $mysql ) {
		return $mysql ? gmdate( 'Y-m-d\TH:i:s\Z', LetterRip_Schedule::from_mysql( $mysql ) ) : null;
	}

	/** Send what is due, one worker at a time. */
	public static function run() {
		global $wpdb;
		if ( ! LetterRip_Lock::acquire( 'webhooks' ) ) {
			return;
		}
		try {
			$start = microtime( true );
			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Indexed work due now.
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'queued' AND next_at <= %s ORDER BY next_at, id LIMIT 1", self::table(), current_time( 'mysql', true ) ), ARRAY_A );
				if ( $row ) {
					self::attempt( $row );
				}
			} while ( $row && microtime( true ) - $start < LetterRip_Rules::NEWSLETTER_TIME_BUDGET && LetterRip_Lock::owns( 'webhooks' ) );
			if ( $row ) {
				self::wake();
			}
		} finally {
			LetterRip_Lock::release( 'webhooks' );
		}
	}

	private static function attempt( array $row ) {
		global $wpdb;
		$data = in_array( $row['url'], self::urls(), true ) ? self::data( $row ) : null;
		if ( null === $data ) {
			self::finish( $row, 'dropped', '' );
			return;
		}
		$tries = (int) $row['attempts'] + 1;
		$wait  = self::RETRY_AFTER[ $tries - 1 ] ?? 0;
		// Saved before the request, so a worker that dies here still uses up the try.
		$saved = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own queue table.
			self::table(),
			array(
				'attempts' => $tries,
				'status'   => $wait ? 'queued' : 'failed',
				'next_at'  => gmdate( 'Y-m-d H:i:s', time() + $wait ),
			),
			array( 'id' => (int) $row['id'] )
		);
		if ( ! $saved ) {
			return;
		}
		$result = self::post(
			$row,
			wp_json_encode(
				array(
					'id'         => $row['delivery_key'],
					'event'      => $row['event'],
					'created_at' => self::iso( $row['created_at'] ),
					'site'       => home_url(),
					'data'       => $data,
				)
			)
		);
		$code   = is_int( $result ) ? $result : 0;
		$note   = is_int( $result ) ? 'HTTP ' . $result : $result;
		if ( $code >= 200 && $code < 300 ) {
			self::finish( $row, 'delivered', $note );
		} elseif ( 410 === $code || ! $wait ) {
			self::finish( $row, 'failed', $note );
		} else {
			$wpdb->update( self::table(), array( 'result' => $note ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( ! wp_next_scheduled( self::HOOK ) ) {
				wp_schedule_single_event( time() + $wait, self::HOOK );
			}
		}
	}

	private static function finish( array $row, $status, $note ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => $status, 'result' => $note ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** One signed request. The HTTP status, or a short reason when there was no answer. */
	private static function post( array $row, $body ) {
		$parts = wp_parse_url( $row['url'] );
		$ip    = self::allowed_url( $row['url'] ) ? self::resolve( $parts['host'] ) : '';
		if ( '' === $ip ) {
			return __( 'The host was not found or is not public.', 'letterrip' );
		}
		$pin = static function ( $handle, $args, $url ) use ( $row, $parts, $ip ) {
			if ( $url === $row['url'] ) {
				// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Pins the connection to the address checked above.
				curl_setopt( $handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4 );
				curl_setopt( $handle, CURLOPT_RESOLVE, array( $parts['host'] . ':' . ( $parts['port'] ?? 443 ) . ':' . $ip ) );
				// phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_setopt
			}
		};
		add_action( 'http_api_curl', $pin, 10, 3 );
		$response = wp_safe_remote_post(
			$row['url'],
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => 1024,
				'user-agent'          => 'LetterRip',
				'body'                => $body,
				'headers'             => array(
					'Content-Type'          => 'application/json',
					'X-LetterRip-Event'     => $row['event'],
					'X-LetterRip-Delivery'  => $row['delivery_key'],
					'X-LetterRip-Signature' => self::signature( self::secret(), time(), $body ),
				),
			)
		);
		remove_action( 'http_api_curl', $pin, 10 );
		return is_wp_error( $response ) ? mb_substr( wp_strip_all_tags( $response->get_error_message() ), 0, 191 ) : (int) wp_remote_retrieve_response_code( $response );
	}

	/** Remove finished rows after 30 days, in bounded work. */
	public static function prune() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bounded cleanup.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status <> 'queued' AND created_at < %s LIMIT 1000", self::table(), gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) );
	}

	public static function register() {
		add_settings_field( 'webhook_urls', __( 'Webhooks', 'letterrip' ), array( __CLASS__, 'field' ), 'letterrip-newsletter-settings', 'letterrip_newsletter_data', array( 'label_for' => 'letterrip-webhook-urls' ) );
	}

	/** The value this class owns, for LetterRip_Settings::sanitize(). */
	public static function sanitize( array $in ) {
		if ( ! empty( $in['webhook_new_secret'] ) ) {
			self::new_secret();
		}
		// An array is a value that was already cleaned: WordPress sanitizes a new option twice.
		$urls = $in['webhook_urls'] ?? '';
		return array( 'webhook_urls' => (array) self::parse_urls( is_array( $urls ) ? implode( "\n", $urls ) : $urls ) );
	}

	/** True when the Settings box has a line that can't be saved. */
	public static function problem( array $in ) {
		return is_string( $in['webhook_urls'] ?? null ) && null === self::parse_urls( $in['webhook_urls'] );
	}

	public static function field() {
		$urls = self::urls();
		printf(
			'<textarea id="letterrip-webhook-urls" class="large-text code" rows="3" name="%1$s[webhook_urls]" aria-describedby="letterrip-webhook-help">%2$s</textarea><p id="letterrip-webhook-help" class="description">%3$s</p>',
			esc_attr( LetterRip_Settings::OPTION ),
			esc_textarea( implode( "\n", $urls ) ),
			esc_html__( 'Optional. Enter one https address per line, up to 5. Each address gets a message when someone subscribes, when someone unsubscribes, and when a newsletter finishes sending. The message includes the subscriber’s email address, so add only services you trust.', 'letterrip' )
		);
		if ( ! $urls ) {
			return;
		}
		printf(
			'<p><label for="letterrip-webhook-secret">%1$s</label><br><input id="letterrip-webhook-secret" type="text" class="large-text code" readonly value="%2$s"></p><p><label><input type="checkbox" name="%3$s[webhook_new_secret]" value="1"> %4$s</label></p>',
			esc_html__( 'Signing secret', 'letterrip' ),
			esc_attr( self::secret() ),
			esc_attr( LetterRip_Settings::OPTION ),
			esc_html__( 'Replace the signing secret when I save. Update the receiving service with the new one.', 'letterrip' )
		);
		self::recent();
	}

	/** The last 10 deliveries. The host only, because the rest of an address may hold a key. */
	private static function recent() {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT event, url, status, attempts, result, created_at FROM %i ORDER BY id DESC LIMIT 10', self::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $rows ) {
			return;
		}
		$labels = array(
			'queued'    => __( 'Waiting', 'letterrip' ),
			'delivered' => __( 'Delivered', 'letterrip' ),
			'failed'    => __( 'Failed', 'letterrip' ),
			'dropped'   => __( 'Skipped (out of date)', 'letterrip' ),
		);
		echo '<table class="widefat striped" style="max-width:680px;"><caption class="screen-reader-text">' . esc_html__( 'Recent webhooks', 'letterrip' ) . '</caption><thead><tr>';
		foreach ( array( __( 'Time', 'letterrip' ), __( 'Event', 'letterrip' ), __( 'Host', 'letterrip' ), __( 'Status', 'letterrip' ), __( 'Tries', 'letterrip' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $r ) {
			printf(
				'<tr><td>%s</td><td><code>%s</code></td><td>%s</td><td>%s</td><td>%d</td></tr>',
				esc_html( get_date_from_gmt( $r['created_at'], 'Y-m-d H:i' ) ),
				esc_html( $r['event'] ),
				esc_html( (string) wp_parse_url( $r['url'], PHP_URL_HOST ) ),
				esc_html( ( $labels[ $r['status'] ] ?? $r['status'] ) . ( '' !== $r['result'] ? ': ' . $r['result'] : '' ) ),
				(int) $r['attempts']
			);
		}
		echo '</tbody></table>';
	}
}
