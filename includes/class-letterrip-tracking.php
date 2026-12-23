<?php
/**
 * Open and click tracking. Everything here is off unless the setting "Track
 * opens and clicks" is on. A 1x1 image records an open. Each link in the HTML body
 * goes through a redirect that records the click. Every URL carries a signature
 * (wp_hash) over its kind, newsletter, subscriber, and link number, so it cannot
 * be forged. A redirect never takes a URL from the request: it reads the link
 * number from the stored newsletter body, so a request for any other address
 * goes to the home page (no open redirect). Unsubscribe and confirm links are
 * never rewritten. Plain text parts stay as they are.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Tracking {

	const OPEN_ACTION  = 'letterrip_newsletter_open';
	const CLICK_ACTION = 'letterrip_newsletter_click';
	const LINK_REGEX   = '/(<a\b[^>]*?\shref=)(["\'])(https?:\/\/[^"\']+)\2/i';
	const MAX_URL      = 500;

	public static function init() {
		foreach ( array(
			self::OPEN_ACTION  => 'handle_open',
			self::CLICK_ACTION => 'handle_click',
		) as $action => $method ) {
			add_action( 'admin_post_nopriv_' . $action, array( __CLASS__, $method ) );
			add_action( 'admin_post_' . $action, array( __CLASS__, $method ) );
		}
	}

	/** The URL a link points to when it may be tracked, or ''. Merge tags, unsubscribe, confirm, and long URLs stay as they are. */
	public static function eligible( $href ) {
		$url = html_entity_decode( (string) $href, ENT_QUOTES, 'UTF-8' );
		if ( '' === $url || strlen( $url ) > self::MAX_URL || false !== strpos( $url, '{' ) ) {
			return '';
		}
		if ( false !== strpos( $url, 'action=letterrip_newsletter_' ) || false !== strpos( $url, 'action=ryochess_newsletter_' ) ) { // The unsubscribe, confirm, open, and click routes.
			return '';
		}
		return $url;
	}

	/** The trackable URLs of a body, in order. The position is the link number in a redirect. @return string[] */
	public static function links( $body ) {
		$out = array();
		if ( preg_match_all( self::LINK_REGEX, (string) $body, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $one ) {
				$url = self::eligible( $one[3] );
				if ( '' !== $url ) {
					$out[] = $url;
				}
			}
		}
		return $out;
	}

	/**
	 * The link list that redirect numbers refer to: the links saved when a sent
	 * newsletter was reopened, then any new link of the current body. Delivered
	 * mail keeps its numbers. @return string[]
	 */
	public static function links_for( array $row ) {
		$now   = self::links( $row['body'] ?? '' );
		$saved = json_decode( (string) ( $row['sent_links'] ?? '' ), true );
		if ( ! is_array( $saved ) || ! $saved ) {
			return $now;
		}
		foreach ( $now as $url ) {
			if ( ! in_array( $url, $saved, true ) ) {
				$saved[] = $url;
			}
		}
		return $saved;
	}

	/** Rewrite each trackable link to its redirect URL, numbered by its place in links_for(). */
	public static function rewrite( $body, array $newsletter, $subscriber_id ) {
		$links         = self::links_for( $newsletter );
		$newsletter_id = (int) $newsletter['id'];
		return preg_replace_callback(
			self::LINK_REGEX,
			static function ( $m ) use ( $links, $newsletter_id, $subscriber_id ) {
				$link = self::eligible( $m[3] );
				$n    = '' === $link ? false : array_search( $link, $links, true );
				if ( false === $n ) {
					return $m[0];
				}
				$url = self::click_url( $newsletter_id, $subscriber_id, $n );
				return $m[1] . $m[2] . esc_url( $url ) . $m[2];
			},
			(string) $body
		);
	}

	public static function sig( $kind, $newsletter_id, $subscriber_id, $n = 0 ) {
		return substr( wp_hash( 'letterrip_newsletter_track|' . $kind . '|' . (int) $newsletter_id . '|' . (int) $subscriber_id . '|' . (int) $n ), 0, 24 );
	}

	public static function open_url( $newsletter_id, $subscriber_id ) {
		return add_query_arg(
			array(
				'action' => self::OPEN_ACTION,
				'n'      => (int) $newsletter_id,
				's'      => (int) $subscriber_id,
				'g'      => self::sig( 'open', $newsletter_id, $subscriber_id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	public static function click_url( $newsletter_id, $subscriber_id, $n ) {
		return add_query_arg(
			array(
				'action' => self::CLICK_ACTION,
				'n'      => (int) $newsletter_id,
				's'      => (int) $subscriber_id,
				'l'      => (int) $n,
				'g'      => self::sig( 'click', $newsletter_id, $subscriber_id, $n ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/** The 1x1 image tag appended to the HTML part. */
	public static function pixel_html( $newsletter_id, $subscriber_id ) {
		return '<img src="' . esc_url( self::open_url( $newsletter_id, $subscriber_id ) ) . '" width="1" height="1" alt="" style="display:none;border:0;">';
	}

	/** True when the signature in $req matches. Constant-time compare. */
	public static function valid( $kind, array $req ) {
		$n = isset( $req['n'] ) ? (int) $req['n'] : 0;
		$s = isset( $req['s'] ) ? (int) $req['s'] : 0;
		$l = isset( $req['l'] ) ? (int) $req['l'] : 0;
		$g = isset( $req['g'] ) ? (string) $req['g'] : '';
		if ( $n < 1 || $s < 1 || '' === $g ) {
			return false;
		}
		$l      = 'click' === $kind ? $l : 0;
		$action = current_action();
		if ( in_array( $action, array( 'admin_post_ryochess_newsletter_' . $kind, 'admin_post_nopriv_ryochess_newsletter_' . $kind ), true ) ) {
			$migration = LetterRip_Legacy::state();
			if ( $n > ( $migration['max_issue'] ?? 0 ) || $s > ( $migration['max_subscriber'] ?? 0 ) ) {
				return false;
			}
			$expected = substr( wp_hash( 'ryochess_newsletter_track|' . $kind . '|' . $n . '|' . $s . '|' . $l ), 0, 24 );
			return hash_equals( $expected, $g );
		}
		return hash_equals( self::sig( $kind, $n, $s, $l ), $g );
	}

	/**
	 * Handle an open request. Returns true when an open was recorded. A request
	 * that is unsigned, unknown, or made while tracking is off records nothing.
	 */
	public static function process_open( array $req ) {
		if ( ! LetterRip_Settings::track() || ! self::valid( 'open', $req ) ) {
			return false;
		}
		$n = (int) $req['n'];
		$s = LetterRip_Merge::current_id( $req['s'] );
		if ( ! LetterRip_Store::get( $n ) || ! LetterRip_Subscribers::get( $s ) ) {
			return false;
		}
		return LetterRip_Events::record( 'open', $s, $n );
	}

	/**
	 * Handle a click request. Returns the URL to go to: the stored link when the
	 * signature and the link number are good, else the home page. A deleted
	 * subscriber still reaches the link, and nothing is recorded.
	 */
	public static function process_click( array $req ) {
		$home = home_url( '/' );
		if ( ! self::valid( 'click', $req ) ) {
			return $home;
		}
		$n  = (int) $req['n'];
		$s  = LetterRip_Merge::current_id( $req['s'] );
		$nl = LetterRip_Store::get( $n );
		if ( ! $nl ) {
			return $home;
		}
		$links = self::links_for( $nl );
		$l     = (int) ( $req['l'] ?? 0 );
		if ( ! isset( $links[ $l ] ) ) {
			return $home;
		}
		if ( LetterRip_Subscribers::get( $s ) ) {
			LetterRip_Events::record( 'click', $s, $n, $links[ $l ] );
		}
		return LetterRip_Settings::utm() ? LetterRip_Rules::add_utm( $links[ $l ], LetterRip_Sender::campaign( $nl ), (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) : $links[ $l ];
	}

	public static function handle_open() {
		self::process_open( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a signed link from an email, no login.
		nocache_headers();
		header( 'Content-Type: image/gif' );
		echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a fixed 43-byte transparent GIF.
		exit;
	}

	public static function handle_click() {
		$to = self::process_click( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a signed link from an email, no login.
		nocache_headers();
		wp_redirect( $to ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the target is a link stored in the sent newsletter or the home page, never a request value.
		exit;
	}
}
