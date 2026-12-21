<?php
/**
 * Sender ID check for the Settings tab. Looks up the DNS records that tell a
 * receiving mail server the From domain is allowed to send: SPF, DMARC, and DKIM
 * (only when a selector is saved). It sends no mail. The record parsing is pure
 * (no DNS, no WordPress) so tests feed it text. The lookup goes through
 * dns_get_record(); when that is missing the answer is "could not check",
 * never an error page.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Sender_Id {

	const FOUND     = 'found';
	const NOT_FOUND = 'not_found';
	const UNKNOWN   = 'unknown';
	const SKIPPED   = 'skipped';

	const RESULT_TTL = 300;

	/** Domain of an address, lowercase, or an empty string. */
	public static function domain_of( $email ) {
		$email = strtolower( trim( (string) $email ) );
		$at    = strrpos( $email, '@' );
		$d     = false === $at ? '' : substr( $email, $at + 1 );
		return preg_match( '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $d ) && false !== strpos( $d, '.' ) ? $d : '';
	}

	/** A DKIM selector: letters, digits, dots, hyphens, underscores. Anything else is dropped. */
	public static function clean_selector( $selector ) {
		$selector = strtolower( trim( (string) $selector ) );
		return preg_match( '/^[a-z0-9][a-z0-9._-]{0,62}$/', $selector ) ? $selector : '';
	}

	/** Records that start with a tag, ignoring case and leading space. @param string[] $txt */
	protected static function starting_with( array $txt, $prefix ) {
		$out = array();
		foreach ( $txt as $t ) {
			if ( 0 === stripos( ltrim( (string) $t ), $prefix ) ) {
				$out[] = trim( (string) $t );
			}
		}
		return $out;
	}

	/** SPF: found when exactly one TXT record starts with v=spf1. Two records are a fault (receivers ignore both). */
	public static function parse_spf( array $txt ) {
		$m = self::starting_with( $txt, 'v=spf1' );
		if ( ! $m ) {
			return array( self::NOT_FOUND, '' );
		}
		return array( self::FOUND, count( $m ) > 1 ? 'More than one SPF record exists. Keep one.' : '' );
	}

	/** DMARC: found when a TXT record at _dmarc starts with v=DMARC1. The policy (p=) is named. */
	public static function parse_dmarc( array $txt ) {
		$m = self::starting_with( $txt, 'v=dmarc1' );
		if ( ! $m ) {
			return array( self::NOT_FOUND, '' );
		}
		$policy = preg_match( '/(?:^|;)\s*p\s*=\s*([a-z]+)/i', $m[0], $p ) ? strtolower( $p[1] ) : '';
		return array( self::FOUND, '' !== $policy ? 'Policy: ' . $policy . '.' : '' );
	}

	/** DKIM: found when the selector record carries a public key (p=). An empty p= means the key was revoked. */
	public static function parse_dkim( array $txt ) {
		foreach ( $txt as $t ) {
			if ( preg_match( '/(?:^|;)\s*p\s*=\s*[A-Za-z0-9+\/=]+/', (string) $t ) ) { // An empty p= is a revoked key.
				return array( self::FOUND, '' );
			}
		}
		return array( self::NOT_FOUND, '' );
	}

	/** One line per record saying what it does. */
	public static function explain( $key ) {
		$e = array(
			'spf'   => 'SPF lists the servers allowed to send mail for the domain.',
			'dmarc' => 'DMARC tells receivers what to do with mail that fails SPF and DKIM, and where to send reports.',
			'dkim'  => 'DKIM signs each message so a receiver can tell it was not changed on the way.',
		);
		return isset( $e[ $key ] ) ? $e[ $key ] : '';
	}

	/**
	 * Run the three checks. $lookup is function ( string $host ): string[]|false, the TXT strings
	 * at the host, an empty array for none, or false when the lookup could not be made.
	 *
	 * @return array{domain: string, rows: array<string, array{host: string, state: string, detail: string}>}
	 */
	public static function check( $domain, $selector, callable $lookup ) {
		$rows = array();
		$plan = array(
			'spf'   => array( $domain, 'parse_spf' ),
			'dmarc' => array( '_dmarc.' . $domain, 'parse_dmarc' ),
			'dkim'  => array( '' !== $selector ? $selector . '._domainkey.' . $domain : '', 'parse_dkim' ),
		);
		foreach ( $plan as $key => $p ) {
			if ( '' === $p[0] ) {
				$rows[ $key ] = array(
					'host'   => '',
					'state'  => self::SKIPPED,
					'detail' => 'Enter a DKIM selector in the field above to check this record.',
				);
				continue;
			}
			$txt = call_user_func( $lookup, $p[0] );
			if ( false === $txt ) {
				$rows[ $key ] = array(
					'host'   => $p[0],
					'state'  => self::UNKNOWN,
					'detail' => '',
				);
				continue;
			}
			list( $state, $detail ) = call_user_func( array( __CLASS__, $p[1] ), (array) $txt );
			$rows[ $key ]           = array(
				'host'   => $p[0],
				'state'  => $state,
				'detail' => $detail,
			);
		}
		return array(
			'domain' => $domain,
			'rows'   => $rows,
		);
	}

	/** Counts of found, not found, and could not check. Skipped rows are left out. */
	public static function tally( array $result ) {
		$n = array(
			self::FOUND     => 0,
			self::NOT_FOUND => 0,
			self::UNKNOWN   => 0,
		);
		foreach ( $result['rows'] as $r ) {
			if ( isset( $n[ $r['state'] ] ) ) {
				++$n[ $r['state'] ];
			}
		}
		return array_values( $n );
	}

	/** Plain words for a state. */
	public static function state_text( $state ) {
		$t = array(
			self::FOUND     => 'Found',
			self::NOT_FOUND => 'Not found',
			self::UNKNOWN   => 'Could not check',
			self::SKIPPED   => 'Not checked',
		);
		return isset( $t[ $state ] ) ? $t[ $state ] : '';
	}

	/**
	 * The live lookup. TXT strings at a host, [] when the host has none, false when DNS cannot be
	 * asked. dns_get_record() returns false both for "no such name" and for a broken resolver, so a
	 * false is "no records" only when the domain itself still answers.
	 */
	public static function dns_lookup( $host, $domain = '' ) {
		if ( ! function_exists( 'dns_get_record' ) ) {
			return false;
		}
		$rec = @dns_get_record( $host, DNS_TXT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed lookup is reported as "could not check".
		if ( is_array( $rec ) ) {
			$out = array();
			foreach ( $rec as $r ) {
				if ( isset( $r['txt'] ) ) {
					$out[] = (string) $r['txt'];
				} elseif ( isset( $r['entries'] ) && is_array( $r['entries'] ) ) {
					$out[] = implode( '', $r['entries'] );
				}
			}
			return $out;
		}
		$probe = @dns_get_record( '' !== $domain ? $domain : $host, DNS_NS ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- control lookup, as above.
		return is_array( $probe ) && $probe ? array() : false;
	}

	/** The address the check reads: the saved From address, else the WordPress default sender. */
	public static function sender_domain() {
		$from = LetterRip_Settings::from_email();
		if ( '' !== $from ) {
			return self::domain_of( $from );
		}
		$host = wp_parse_url( network_home_url(), PHP_URL_HOST );
		return self::domain_of( 'wordpress@' . ( 0 === strpos( (string) $host, 'www.' ) ? substr( (string) $host, 4 ) : (string) $host ) );
	}

	/** Button handler. Returns array( code, counts, extra ). */
	public static function do_check( array $req ) {
		if ( ! LetterRip_Actions::allowed( $req, 'check_sender_id' ) ) {
			return array( 'forbidden', array(), array() );
		}
		$domain = self::sender_domain();
		if ( '' === $domain ) {
			return array( 'sender_id_nodomain', array(), array() );
		}
		$result = self::check(
			$domain,
			LetterRip_Settings::dkim_selector(),
			static function ( $host ) use ( $domain ) {
				return LetterRip_Sender_Id::dns_lookup( $host, $domain );
			}
		);
		set_transient( self::result_key(), $result, self::RESULT_TTL );
		return array( 'sender_id_done', self::tally( $result ), array() );
	}

	protected static function result_key() {
		return 'letterrip_nl_senderid_' . get_current_user_id();
	}

	/** The button, and the last result when there is one. Printed on the Settings tab. */
	public static function render() {
		$domain = self::sender_domain();
		echo '<h2>' . esc_html__( 'Sender ID check', 'letterrip' ) . '</h2>';
		echo '<p class="description">' . esc_html(
			'' !== $domain
			/* translators: %s: domain */
			? sprintf( __( 'Looks up the SPF, DMARC, and DKIM records for %s. No mail is sent.', 'letterrip' ), $domain )
			: __( 'Save a From email address first. No mail is sent by this check.', 'letterrip' )
		) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="letterrip_newsletter_check_sender_id">';
		wp_nonce_field( LetterRip_Actions::nonce_name( 'check_sender_id' ) );
		submit_button( __( 'Check sender ID', 'letterrip' ), 'secondary', 'submit', false );
		echo '</form>';
		$result = get_transient( self::result_key() );
		if ( is_array( $result ) && ! empty( $result['rows'] ) ) {
			echo self::table_html( $result ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in table_html().
		}
	}

	public static function table_html( array $result ) {
		$out = '<table class="widefat striped" style="max-width:760px;margin-top:12px;"><thead><tr><th scope="col">' . esc_html__( 'Record', 'letterrip' ) . '</th><th scope="col">' . esc_html__( 'Result', 'letterrip' ) . '</th><th scope="col">' . esc_html__( 'What it does', 'letterrip' ) . '</th></tr></thead><tbody>';
		foreach ( $result['rows'] as $key => $r ) {
			$skipped     = self::SKIPPED === $r['state'];
			$result_text = self::state_text( $r['state'] ) . ( ! $skipped && '' !== $r['detail'] ? '. ' . $r['detail'] : '' );
			$what        = self::explain( $key ) . ( $skipped ? ' ' . $r['detail'] : '' );
			$out        .= '<tr><td>' . esc_html( strtoupper( $key ) ) . ( '' !== $r['host'] ? '<br><code>' . esc_html( $r['host'] ) . '</code>' : '' ) . '</td><td>' . esc_html( $result_text ) . '</td><td>' . esc_html( $what ) . '</td></tr>';
		}
		return $out . '</tbody></table>';
	}
}
