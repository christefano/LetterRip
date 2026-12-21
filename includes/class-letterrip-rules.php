<?php
/**
 * Newsletter rules that need no WordPress: addresses, statuses, tags, import
 * planning, send caps, merge tags, and the CSV header map. The rest of the
 * module is $wpdb-bound and calls these, so the rules are tested in
 * tests/rules-unit.php without a database.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Rules {

	/** Limits for one background delivery pass. */
	const NEWSLETTER_BATCH_SIZE   = 20;
	const NEWSLETTER_TIME_BUDGET  = 12;
	const NEWSLETTER_MAIL_TIMEOUT = 10;
	/** Default for messages one site sends in any rolling hour (Newsletter > Settings changes it). */
	const NEWSLETTER_HOUR_CAP     = 200;
	const NEWSLETTER_HOUR_CAP_MAX = 5000;
	/** Failed sends in a row that stop a batch, because the relay has stalled. */
	const NEWSLETTER_STALL_FAILS = 3;

	const STATUS_PENDING      = 'pending';
	const STATUS_SUBSCRIBED   = 'subscribed';
	const STATUS_IMPORTED     = 'imported';
	const STATUS_UNSUBSCRIBED = 'unsubscribed';
	const STATUS_BOUNCED      = 'bounced';

	const SUBSCRIBER_STATUSES = array( 'pending', 'subscribed', 'imported', 'unsubscribed', 'bounced' );
	const CSV_ESCAPE_MARKER   = 'letterrip_spreadsheet_safe';
	const CSV_FIELDS          = array( 'email', 'first_name', 'last_name', 'phone', 'tags' );

	/** Lowercase, trimmed address, or '' when it is not a valid address. */
	public static function normalize_email( $raw ) {
		$email = is_string( $raw ) ? strtolower( trim( $raw ) ) : '';
		if ( '' === $email || strlen( $email ) > 191 || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			return '';
		}
		return $email;
	}

	/** Only a confirmed subscriber is ever mailed. */
	public static function can_receive( $status ) {
		return self::STATUS_SUBSCRIBED === $status;
	}

	/** @param array[] $subscribers Rows with a 'status' key. */
	public static function filter_recipients( array $subscribers ) {
		return array_values(
			array_filter(
				$subscribers,
				function ( $c ) {
					return self::can_receive( isset( $c['status'] ) ? $c['status'] : '' );
				}
			)
		);
	}

	public static function subscriber_status_label( $status ) {
		$labels = array(
			self::STATUS_PENDING      => __( 'Pending', 'letterrip' ),
			self::STATUS_IMPORTED     => __( 'Imported', 'letterrip' ),
			self::STATUS_SUBSCRIBED   => __( 'Subscribed', 'letterrip' ),
			self::STATUS_UNSUBSCRIBED => __( 'Unsubscribed', 'letterrip' ),
			self::STATUS_BOUNCED      => __( 'Bounced', 'letterrip' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	public static function valid_status( $status ) {
		return in_array( $status, self::SUBSCRIBER_STATUSES, true );
	}

	/** A unique random token for the unsubscribe and confirm links. */
	public static function new_token() {
		return bin2hex( random_bytes( 16 ) );
	}

	/** "LAST,FIRST" or "First Last" into array( first, last ). */
	public static function split_name( $name ) {
		$name = trim( (string) $name );
		if ( false !== strpos( $name, ',' ) ) {
			list( $last, $first ) = array_map( 'trim', explode( ',', $name, 2 ) );
		} elseif ( false !== strpos( $name, ' ' ) ) {
			$pos   = strrpos( $name, ' ' );
			$first = trim( substr( $name, 0, $pos ) );
			$last  = trim( substr( $name, $pos + 1 ) );
		} else {
			$first = '';
			$last  = $name;
		}
		return array( self::tidy_case( $first ), self::tidy_case( $last ) );
	}

	/** USCF names are upper case; turn ADA LOVELACE into Ada Lovelace and leave mixed case alone. */
	protected static function tidy_case( $s ) {
		if ( '' !== $s && $s === strtoupper( $s ) ) {
			return ucwords( strtolower( $s ), " -'" );
		}
		return $s;
	}

	/** A consent source: lowercase letters, digits, underscore, hyphen, and colon, at most 40 characters. */
	public static function clean_source( $raw ) {
		return substr( preg_replace( '/[^a-z0-9_:\-]/', '', strtolower( (string) $raw ) ), 0, 40 );
	}

	/** A comma list with blanks and repeats removed, at most 255 characters. */
	public static function normalize_tags( $raw ) {
		$seen = array();
		foreach ( explode( ',', (string) $raw ) as $tag ) {
			$tag = trim( preg_replace( '/\s+/', ' ', $tag ) );
			if ( '' !== $tag && ! in_array( strtolower( $tag ), array_map( 'strtolower', $seen ), true ) ) {
				$seen[] = $tag;
			}
		}
		return substr( implode( ', ', $seen ), 0, 255 );
	}

	/** One tag for a send audience: trimmed, spaces collapsed, no comma, at most 80 characters. */
	public static function clean_tag( $raw ) {
		$list = explode( ',', self::normalize_tags( $raw ) );
		return substr( trim( (string) $list[0] ), 0, 80 );
	}

	/** Tags as a list. */
	public static function tag_list( $tags ) {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) $tags ) ), 'strlen' ) );
	}

	/** True when a subscriber's tags fit an issue: the target tag is held (or none is set), the except tag is not. */
	public static function audience_matches( $tags, $target, $exclude ) {
		return ( '' === (string) $target || self::has_tag( $tags, $target ) ) && ( '' === (string) $exclude || ! self::has_tag( $tags, $exclude ) );
	}

	public static function has_tag( $tags, $tag ) {
		$list = array_map( 'strtolower', array_map( 'trim', explode( ',', (string) $tags ) ) );
		return in_array( strtolower( trim( $tag ) ), $list, true );
	}

	/**
	 * Plan an import. Each candidate is array( email, first_name, last_name ).
	 * Matching is case-insensitive against $existing and inside the candidates.
	 *
	 * @return array{add: array[], duplicates: int, no_email: int}
	 */
	public static function plan_import( array $candidates, array $existing ) {
		$have = array();
		foreach ( $existing as $e ) {
			$have[ strtolower( trim( (string) $e ) ) ] = true;
		}
		$plan = array(
			'add'        => array(),
			'duplicates' => 0,
			'no_email'   => 0,
		);
		foreach ( $candidates as $c ) {
			$email = self::normalize_email( isset( $c['email'] ) ? $c['email'] : '' );
			if ( '' === $email ) {
				++$plan['no_email'];
				continue;
			}
			if ( isset( $have[ $email ] ) ) {
				++$plan['duplicates'];
				continue;
			}
			$have[ $email ] = true;
			$c['email']     = $email;
			$plan['add'][]  = $c;
		}
		return $plan;
	}

	/** The saved hourly limit as a whole number from 1 to the maximum. Blank or bad input gives the default. */
	public static function clean_hour_cap( $value ) {
		$n = (int) $value;
		return $n < 1 ? self::NEWSLETTER_HOUR_CAP : min( self::NEWSLETTER_HOUR_CAP_MAX, $n );
	}

	/** Send times (unix seconds) still inside the rolling hour, oldest first. Anything that is not a list of times is dropped. */
	public static function prune_log( $log, $now ) {
		$out = array();
		foreach ( is_array( $log ) ? $log : array() as $k => $t ) {
			if ( is_int( $k ) && is_numeric( $t ) && (int) $t > $now - 3600 && (int) $t <= $now ) {
				$out[] = (int) $t;
			}
		}
		sort( $out );
		return $out;
	}

	/** When the next message may go: now while under the cap, else when the oldest one that counts leaves the hour. */
	public static function next_slot( array $log, $cap, $now ) {
		$over = count( $log ) - max( 1, (int) $cap );
		return $over < 0 ? (int) $now : (int) $log[ $over ] + 3600;
	}

	/** How many messages this pass may send: the batch cap, held down by what is left of the hour. */
	public static function pass_allowance( $sent_this_hour, $hour_cap = self::NEWSLETTER_HOUR_CAP, $batch = self::NEWSLETTER_BATCH_SIZE ) {
		return max( 0, min( (int) $batch, (int) $hour_cap - (int) $sent_this_hour ) );
	}

	/** True once enough sends in a row have failed that the relay is treated as stalled. */
	public static function relay_stalled( $fails_in_a_row ) {
		return (int) $fails_in_a_row >= self::NEWSLETTER_STALL_FAILS;
	}

	/** Header map for a CSV import: header text to field name, or '' for an unknown column. */
	public static function csv_column( $header ) {
		$h     = strtolower( preg_replace( '/[^a-z0-9]+/i', '_', trim( (string) $header ) ) );
		$h     = trim( $h, '_' );
		$alias = array(
			'e_mail'        => 'email',
			'email_address' => 'email',
			'first'         => 'first_name',
			'firstname'     => 'first_name',
			'last'          => 'last_name',
			'lastname'      => 'last_name',
			'surname'       => 'last_name',
			'phone_number'  => 'phone',
			'tag'           => 'tags',
		);
		$h     = isset( $alias[ $h ] ) ? $alias[ $h ] : $h;
		return ( 'note' === $h || in_array( $h, self::CSV_FIELDS, true ) ) ? $h : '';
	}

	/** CSV text into subscriber arrays. A first row with an email column is the header; otherwise the column order is CSV_FIELDS. */
	public static function parse_csv( $text ) {
		$stream = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Private PHP stream for the CSV record parser.
		if ( ! $stream ) {
			return array();
		}
		fwrite( $stream, (string) $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write to the private CSV parser stream.
		rewind( $stream );
		$map    = null;
		$rows   = array();
		$marker = false;
		while ( false !== ( $cells = fgetcsv( $stream, 0, ',', '"', '' ) ) ) {
			if ( array( null ) === $cells ) {
				continue;
			}
			if ( null === $map ) {
				$cells[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $cells[0] );
				$cols     = array_map(
					static function ( $header ) {
						$header = trim( (string) $header );
						return 0 === strpos( $header, 'custom:' ) ? $header : self::csv_column( $header );
					},
					$cells
				);
				if ( in_array( 'email', $cols, true ) ) {
					$map    = $cols;
					$marker = array_search( self::CSV_ESCAPE_MARKER, $cells, true );
					continue;
				}
				$map = self::CSV_FIELDS;
			}
			$row = array();
			foreach ( $map as $i => $field ) {
				if ( '' === $field || ! isset( $cells[ $i ] ) ) {
					continue;
				}
				$value = $cells[ $i ];
				if ( false !== $marker && '1' === ( $cells[ $marker ] ?? '' ) && "'" === substr( $value, 0, 1 ) ) {
					$value = substr( $value, 1 );
				}
				if ( 0 === strpos( $field, 'custom:' ) ) {
					$row['custom_fields'][ substr( $field, 7 ) ] = trim( $value );
				} else {
					$row[ $field ] = 'note' === $field ? $value : trim( $value );
				}
			}
			$rows[] = $row;
		}
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the private CSV parser stream.
		return $rows;
	}

	/**
	 * Plain text into import rows: every token that holds an @ becomes one row, so
	 * one address per line, a comma or semicolon list, and "Name <a@b.c>" all work.
	 * Tokens with no @ are skipped. A bad address still becomes a row so it is counted as invalid.
	 */
	public static function parse_email_list( $text ) {
		$rows = array();
		foreach ( preg_split( '/[\s,;<>()\[\]"\']+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY ) as $tok ) {
			if ( false !== strpos( $tok, '@' ) ) {
				$rows[] = array( 'email' => rtrim( $tok, '.:' ) );
			}
		}
		return $rows;
	}

	/** One CSV line, quoted so a comma or quote inside a field survives. A leading = + - @ is defused. */
	public static function csv_line( array $cells, $reversible = false ) {
		$out = array();
		foreach ( $cells as $v ) {
			$v = (string) $v;
			if ( preg_match( '/^(?:[\s\p{Cf}]*[=+@-]|[\t\r\n])/u', $v ) || ( $reversible && "'" === substr( $v, 0, 1 ) ) ) {
				$v = "'" . $v;
			}
			$out[] = '"' . str_replace( '"', '""', $v ) . '"';
		}
		return implode( ',', $out ) . "\r\n";
	}

	/**
	 * Add utm_source, utm_medium, and utm_campaign to a link to this site. A link to
	 * another host stays as it is, and a utm value already in the link is never replaced.
	 * Pure string work, so a unit test can run it.
	 */
	public static function add_utm( $url, $campaign, $home_host ) {
		$url      = (string) $url;
		$fragment = '';
		$hash     = strpos( $url, '#' );
		if ( false !== $hash ) {
			$fragment = substr( $url, $hash );
			$url      = substr( $url, 0, $hash );
		}
		$host = parse_url( $url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- also run outside WordPress by the unit test.
		if ( ! is_string( $host ) || '' === $home_host || strtolower( $host ) !== strtolower( (string) $home_host ) ) {
			return $url . $fragment;
		}
		$query = (string) parse_url( $url, PHP_URL_QUERY ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		parse_str( $query, $have );
		$add = array();
		foreach ( array(
			'utm_source'   => 'newsletter',
			'utm_medium'   => 'email',
			'utm_campaign' => (string) $campaign,
		) as $key => $value ) {
			if ( ! isset( $have[ $key ] ) ) {
				$add[] = $key . '=' . rawurlencode( $value );
			}
		}
		if ( ! $add ) {
			return $url . $fragment;
		}
		return $url . ( false === strpos( $url, '?' ) ? '?' : ( '?' === substr( $url, -1 ) || '&' === substr( $url, -1 ) ? '' : '&' ) ) . implode( '&', $add ) . $fragment;
	}

	/** Fill {merge_tags}. Unknown tags stay as they are. Values are used as given: the caller escapes for HTML. */
	public static function apply_tags( $text, array $values ) {
		$pairs = array();
		foreach ( $values as $k => $v ) {
			$pairs[ '{' . $k . '}' ] = (string) $v;
		}
		return strtr( (string) $text, $pairs );
	}

	/** The merge tags a subscriber fills. $urls: unsubscribe, confirm, and preferences links. */
	public static function tag_values( array $subscriber, $unsubscribe_url, $confirm_url, $preferences_url = '' ) {
		return array(
			'first_name'       => isset( $subscriber['first_name'] ) ? $subscriber['first_name'] : '',
			'last_name'        => isset( $subscriber['last_name'] ) ? $subscriber['last_name'] : '',
			'unsubscribe_url'  => $unsubscribe_url,
			'confirm_url'      => $confirm_url,
			'preferences_url'  => $preferences_url,
			'years_subscribed' => (string) self::years_subscribed( $subscriber ),
		);
	}

	/** Whole years since the subscriber consented (or was added). 0 when the date is missing or under a year ago. */
	public static function years_subscribed( array $subscriber, $now = null ) {
		$since = ! empty( $subscriber['consent_at'] ) ? $subscriber['consent_at'] : ( ! empty( $subscriber['created_at'] ) ? $subscriber['created_at'] : '' );
		$ts    = '' === $since ? false : strtotime( $since . ' UTC' );
		$now   = null === $now ? time() : (int) $now;
		if ( ! $ts || $ts > $now ) {
			return 0;
		}
		return (int) floor( ( $now - $ts ) / ( 365.25 * DAY_IN_SECONDS ) );
	}

	/** Domains often typed wrong, and the domain meant. */
	const DOMAIN_TYPOS = array(
		'gmial.com'   => 'gmail.com',
		'gmal.com'    => 'gmail.com',
		'gmail.co'    => 'gmail.com',
		'gnail.com'   => 'gmail.com',
		'gamil.com'   => 'gmail.com',
		'hotmial.com' => 'hotmail.com',
		'hotmal.com'  => 'hotmail.com',
		'hotmai.com'  => 'hotmail.com',
		'yahooo.com'  => 'yahoo.com',
		'yaho.com'    => 'yahoo.com',
		'yahoo.co'    => 'yahoo.com',
		'outlok.com'  => 'outlook.com',
		'outloo.com'  => 'outlook.com',
		'iclod.com'   => 'icloud.com',
		'icoud.com'   => 'icloud.com',
	);

	/** The likely intended address when the domain is a known typo, else ''. The address is never changed here. */
	public static function typo_fix( $email ) {
		$email = strtolower( trim( (string) $email ) );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return '';
		}
		$domain = substr( $email, $at + 1 );
		return isset( self::DOMAIN_TYPOS[ $domain ] ) ? substr( $email, 0, $at + 1 ) . self::DOMAIN_TYPOS[ $domain ] : '';
	}

	/** A plain text part from an HTML body: links keep their address, paragraphs keep their breaks. */
	public static function html_to_text( $html ) {
		$t = preg_replace( '/<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', '$2 ($1)', (string) $html );
		$t = preg_replace( '/<br\s*\/?>|<\/p>|<\/h[1-6]>|<\/tr>|<\/li>/i', "\n", $t );
		$t = html_entity_decode( wp_strip_all_tags( $t ), ENT_QUOTES, 'UTF-8' );
		$t = preg_replace( "/[ \t]+\n/", "\n", $t );
		return trim( preg_replace( "/\n{3,}/", "\n\n", $t ) );
	}
}
