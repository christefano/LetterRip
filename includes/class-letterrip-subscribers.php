<?php
/**
 * Newsletter subscribers: every read and write of letterrip_newsletter_subscribers.
 * Addresses are stored lowercase, so the unique key matches case-insensitively.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Subscribers {

	/** Request caches for the two counts the list screens ask for more than once. Every write clears them. */
	protected static $tag_cache    = null;
	protected static $status_cache = null;

	/** Forget the cached counts. Call after any write to the table that does not go through this class. */
	public static function flush_cache() {
		self::$tag_cache    = null;
		wp_cache_delete( 'tag_counts', 'letterrip' );
		self::$status_cache = null;
	}

	public static function table() {
		return LetterRip_Schema::table( 'newsletter_subscribers' );
	}

	public static function get( $id ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
	}

	/** The subscriber with this address, or the one it was merged into. Compare the email when only an exact match will do. */
	public static function find_by_email( $email ) {
		global $wpdb;
		$t     = self::table();
		$email = strtolower( trim( (string) $email ) );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE email = %s", $email ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
		if ( $row || '' === $email || $wpdb->last_error ) {
			return $row;
		}
		$owner = LetterRip_Merge::owner_by_email( $email );
		return $owner ? self::get( $owner ) : null;
	}

	public static function find_by_token( $token ) {
		global $wpdb;
		$t     = self::table();
		$token = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $token ) );
		if ( 32 !== strlen( $token ) ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE token = %s", $token ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
		if ( $row || $wpdb->last_error ) {
			return $row;
		}
		$owner = LetterRip_Merge::owner_by_token( $token ); // A link from before a merge acts on the merged contact.
		return $owner ? self::get( $owner ) : null;
	}

	/**
	 * The wording a person agreed to, saved with the consent date. The confirmation
	 * email text for a confirmed address, a plain statement for the other sources.
	 * Empty when the status is not subscribed.
	 */
	public static function consent_wording( $status, $source ) {
		if ( LetterRip_Rules::STATUS_SUBSCRIBED !== $status ) {
			return '';
		}
		if ( LetterRip_Confirm::CONSENT_SOURCE === $source ) {
			$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( LetterRip_Mail_Settings::text( 'confirm_body' ) ) ) );
			$text = str_replace( '{site}', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $text );
			return mb_substr( $text, 0, 255 );
		}
		return __( 'Subscribed without a confirmation email.', 'letterrip' );
	}

	/** Keep the wording of the consent boxes a new subscriber ticked. */
	public static function agreed_to( $id, $wording ) {
		global $wpdb;
		self::flush_cache();
		$row = self::get( (int) $id );
		if ( ! $row ) {
			return false;
		}
		$text = self::join_wording( $wording, LetterRip_Rules::STATUS_SUBSCRIBED === $row['status'] ? (string) $row['consent_text'] : '' );
		return false !== $wpdb->update( self::table(), array( 'consent_text' => $text ), array( 'id' => (int) $id ) );
	}

	private static function join_wording( $first, $second ) {
		return mb_substr( trim( $first . ' ' . $second ), 0, 255 );
	}

	/**
	 * Add one subscriber. Returns the new id, 0 for an invalid address, or -1 for a duplicate.
	 *
	 * @param array $f email, first_name, last_name, phone, note, tags.
	 */
	public static function add( array $f, $status, $source ) {
		global $wpdb;
		$email = LetterRip_Rules::normalize_email( isset( $f['email'] ) ? $f['email'] : '' );
		if ( '' === $email || ! LetterRip_Rules::valid_status( $status ) ) {
			return 0;
		}
		if ( self::find_by_email( $email ) ) {
			return -1;
		}

		self::flush_cache();
		$ok = $wpdb->insert(
			self::table(),
			array(
				'email'          => $email,
				'first_name'     => self::text( $f, 'first_name', 80 ),
				'last_name'      => self::text( $f, 'last_name', 80 ),
				'phone'          => self::text( $f, 'phone', 40 ),
				'note'           => self::note( $f ),
				'tags'           => LetterRip_Rules::normalize_tags( isset( $f['tags'] ) ? $f['tags'] : '' ),
				'status'         => $status,
				'consent_at'     => LetterRip_Rules::STATUS_SUBSCRIBED === $status ? current_time( 'mysql', true ) : null,
				'consent_source' => LetterRip_Rules::clean_source( $source ),
				'consent_text'   => self::consent_wording( $status, $source ),
				'token'          => LetterRip_Rules::new_token(),

				'created_at'     => current_time( 'mysql', true ),
			)
		);
		$id = $ok ? (int) $wpdb->insert_id : 0;
		self::announce( $id, '', $id ? $status : '' );
		return $id;
	}

	/**
	 * Tell the rest of the site that a saved status changed. Every write of a status ends here.
	 * It may run inside a transaction, so a listener should only queue its work.
	 */
	public static function announce( $id, $before, $after ) {
		if ( $before === $after ) {
			return;
		}
		if ( LetterRip_Rules::STATUS_SUBSCRIBED === $after ) {
			do_action( 'letterrip_subscribed', (int) $id );
		} elseif ( LetterRip_Rules::STATUS_UNSUBSCRIBED === $after && '' !== $before ) {
			do_action( 'letterrip_unsubscribed', (int) $id );
		}
	}

	protected static function text( array $f, $key, $max ) {
		return isset( $f[ $key ] ) ? mb_substr( sanitize_text_field( (string) $f[ $key ] ), 0, $max ) : '';
	}

	/** The free-text note: line breaks kept, no length limit. */
	protected static function note( array $f ) {
		return isset( $f['note'] ) ? sanitize_textarea_field( (string) $f['note'] ) : '';
	}

	/**
	 * Save the editable fields of one subscriber. Status and consent are not touched,
	 * except that a changed address on a subscribed row goes back to pending (the
	 * consent was for the old address).
	 *
	 * @return string Notification code.
	 */
	public static function update( $id, array $f ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return 'subscriber_missing';
		}
		$email = LetterRip_Rules::normalize_email( isset( $f['email'] ) ? $f['email'] : '' );
		if ( '' === $email ) {
			return 'subscriber_edit_invalid';
		}
		$other = self::find_by_email( $email );
		if ( $other && (int) $other['id'] !== (int) $row['id'] ) {
			return 'subscriber_edit_exists';
		}
		$data    = array(
			'email'      => $email,
			'first_name' => self::text( $f, 'first_name', 80 ),
			'last_name'  => self::text( $f, 'last_name', 80 ),
			'phone'      => self::text( $f, 'phone', 40 ),
			'note'       => self::note( $f ),
			'tags'       => LetterRip_Rules::normalize_tags( isset( $f['tags'] ) ? $f['tags'] : '' ),
		);
		$changed = $email !== $row['email'];
		$pending = $changed && in_array( $row['status'], array( LetterRip_Rules::STATUS_SUBSCRIBED, LetterRip_Rules::STATUS_BOUNCED ), true );
		if ( $changed ) {
			$data += array(
				'token'               => LetterRip_Rules::new_token(),
				'consent_at'          => null,
				'consent_source'      => '',
				'consent_text'        => '',
				'reopen_requested_at' => null,
				'confirm_due'         => null,
				'confirm_attempts'    => 0,
				'unsub_reason'        => '',
				'unsub_note'          => '',
			);
		}
		if ( $pending ) {
			$data['status'] = LetterRip_Rules::STATUS_PENDING;
		}
		self::flush_cache();
		if ( false === $wpdb->update(
			self::table(),
			$data,
			array(
				'id'     => (int) $row['id'],
				'token'  => $row['token'],
				'status' => $row['status'],
				'email'  => $row['email'],
			)
		) ) {
			return 'subscriber_save_failed';
		}
		return $pending ? 'subscriber_saved_pending' : 'subscriber_saved';
	}

	/**
	 * Every tag in use, with how many subscribers carry it and how many of those
	 * are subscribed. Sorted by name, case-insensitive. @return array<string, array{all: int, subscribed: int}>
	 */
	public static function tag_counts() {
		if ( null !== self::$tag_cache ) {
			return self::$tag_cache;
		}
		$cached = wp_cache_get( 'tag_counts', 'letterrip' );
		if ( is_array( $cached ) ) {
			self::$tag_cache = $cached;
			return $cached;
		}
		global $wpdb;
		$t    = self::table();
		$out  = array();
		$keys = array();
		foreach ( (array) $wpdb->get_results( "SELECT tags, status, COUNT(*) AS count FROM {$t} WHERE tags <> '' GROUP BY tags, status", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
			foreach ( LetterRip_Rules::tag_list( $r['tags'] ) as $tag ) {
				$k = strtolower( $tag );
				if ( ! isset( $keys[ $k ] ) ) {
					$keys[ $k ]  = $tag;
					$out[ $tag ] = array(
						'all'        => 0,
						'subscribed' => 0,
					);
				}
				$name                 = $keys[ $k ];
				$out[ $name ]['all'] += (int) $r['count'];
				if ( LetterRip_Rules::STATUS_SUBSCRIBED === $r['status'] ) {
					$out[ $name ]['subscribed'] += (int) $r['count'];
				}
			}
		}
		uksort( $out, 'strcasecmp' );
		self::$tag_cache = $out;
		wp_cache_set( 'tag_counts', $out, 'letterrip', MINUTE_IN_SECONDS );
		return $out;
	}

	/** SQL and value that match a whole tag inside the comma list, case-insensitively. @return array{0: string, 1: string} */
	protected static function tag_clause( $tag ) {
		global $wpdb;
		return array( "CONCAT(',', REPLACE(tags, ', ', ','), ',') LIKE %s", '%,' . $wpdb->esc_like( $tag ) . ',%' );
	}

	public static function delete( $id ) {
		global $wpdb;
		self::flush_cache();
		$done = 0 < (int) $wpdb->query(
			$wpdb->prepare(
				'DELETE s, e, o, a FROM %i s
				LEFT JOIN %i e ON e.subscriber_id = s.id
				LEFT JOIN %i o ON o.option_name = %s
				LEFT JOIN %i a ON a.option_name = CONCAT(%s, SHA2(LOWER(TRIM(s.email)), 256))
				WHERE s.id = %d',
				self::table(),
				LetterRip_Events::table(),
				$wpdb->options,
				LetterRip_Custom_Fields::VALUE_PREFIX . (int) $id,
				$wpdb->options,
				LetterRip_Custom_Fields::ARCHIVE_PREFIX,
				(int) $id
			)
		);
		return $done && LetterRip_Merge::forget( $id );
	}

	public static function set_status( $id, $status, $token = null ) {
		global $wpdb;
		if ( ! LetterRip_Rules::valid_status( $status ) ) {
			return false;
		}
		$data = array(
			'status'              => $status,
			'reopen_requested_at' => null,
			'confirm_due'         => null,
			'confirm_attempts'    => 0,
			'unsub_reason'        => '',
			'unsub_note'          => '',
		); // A new status starts without an old reason.
		if ( LetterRip_Rules::STATUS_SUBSCRIBED === $status ) {
			$data['consent_at']   = current_time( 'mysql', true );
			$data['consent_text'] = self::consent_wording( $status, 'admin' );
		}
		self::flush_cache();
		$where = array( 'id' => (int) $id );
		if ( null !== $token ) {
			$where['token'] = $token;
		}
		$before  = self::get( $id );
		$changed = $wpdb->update( self::table(), $data, $where );
		$done    = null === $token ? false !== $changed : 1 === $changed;
		if ( $done && $before ) {
			self::announce( $id, $before['status'], $status );
		}
		return $done;
	}

	/** Save a normalized tag list. */
	public static function set_tags( $id, $tags ) {
		global $wpdb;
		self::flush_cache();
		return false !== $wpdb->update( self::table(), array( 'tags' => LetterRip_Rules::normalize_tags( $tags ) ), array( 'id' => (int) $id ) );
	}

	/** Rows for the given ids, oldest id first. */
	public static function by_ids( array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$t  = self::table();
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE id IN ({$in}) ORDER BY id ASC", $ids ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- placeholders and table name are fixed above.
	}

	/** Subscribe pending and imported rows on the administrator's word. Returns how many changed. */
	public static function mark_subscribed( array $ids, $source ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		self::flush_cache();
		$t    = self::table();
		$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$vals = array_merge( array( LetterRip_Rules::STATUS_SUBSCRIBED, current_time( 'mysql', true ), LetterRip_Rules::clean_source( $source ), self::consent_wording( LetterRip_Rules::STATUS_SUBSCRIBED, $source ) ), $ids );
		$before = array();
		foreach ( self::by_ids( $ids ) as $row ) {
			if ( in_array( $row['status'], array( LetterRip_Rules::STATUS_PENDING, LetterRip_Rules::STATUS_IMPORTED ), true ) ) {
				$before[ (int) $row['id'] ] = $row['status'];
			}
		}
		$done = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = %s, consent_at = %s, consent_source = %s, consent_text = %s, confirm_due = NULL, confirm_attempts = 0 WHERE status IN ('pending', 'imported') AND id IN ({$in})", $vals ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- placeholders and table name are fixed above.
		if ( $done ) {
			foreach ( $before as $id => $status ) {
				self::announce( $id, $status, LetterRip_Rules::STATUS_SUBSCRIBED );
			}
		}
		return $done;
	}

	/** Double opt-in done: subscribed, with the consent date and source. Clears any reopen request. */
	public static function confirm( array $row, $source ) {
		global $wpdb;
		self::flush_cache();
		$done = 1 === $wpdb->update(
			self::table(),
			array(
				'status'              => LetterRip_Rules::STATUS_SUBSCRIBED,
				'consent_at'          => current_time( 'mysql', true ),
				'consent_source'      => LetterRip_Rules::clean_source( $source ),
				'consent_text'        => self::join_wording( LetterRip_Rules::STATUS_PENDING === $row['status'] ? (string) ( $row['consent_text'] ?? '' ) : '', self::consent_wording( LetterRip_Rules::STATUS_SUBSCRIBED, $source ) ),
				'reopen_requested_at' => null,
				'confirm_due'         => null,
				'confirm_attempts'    => 0,
				'unsub_reason'        => '',
				'unsub_note'          => '',
			),
			array(
				'id'                  => (int) $row['id'],
				'email'               => $row['email'],
				'token'               => $row['token'],
				'status'              => $row['status'],
				'reopen_requested_at' => $row['reopen_requested_at'],
			)
		);
		if ( $done && LetterRip_Rules::STATUS_UNSUBSCRIBED === $row['status'] ) {
			LetterRip_Events::returned( (int) $row['id'] );
		}
		if ( $done ) {
			self::announce( (int) $row['id'], $row['status'], LetterRip_Rules::STATUS_SUBSCRIBED );
		}
		return $done;
	}

	/** Keep a confirmation request until the relay accepts it or retry attempts expire. */
	public static function confirmation_due( array $row, $when, $attempts = 0 ) {
		global $wpdb;
		return false !== $wpdb->update(
			self::table(),
			array(
				'confirm_due'      => $when ? gmdate( 'Y-m-d H:i:s', $when ) : null,
				'confirm_attempts' => $attempts,
			),
			array(
				'id'     => (int) $row['id'],
				'token'  => $row['token'],
				'status' => $row['status'],
			)
		);
	}

	public static function confirmations_due() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Indexed pending delivery work.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE confirm_due <= %s ORDER BY confirm_due, id LIMIT %d', self::table(), current_time( 'mysql', true ), LetterRip_Rules::NEWSLETTER_BATCH_SIZE ), ARRAY_A );
	}

	/** An unsubscribed address signed up again. Saves the time and leaves the status alone. */
	public static function request_reopen( $id ) {
		global $wpdb;
		self::flush_cache();
		return false !== $wpdb->update(
			self::table(),
			array( 'reopen_requested_at' => current_time( 'mysql', true ) ),
			array(
				'id'     => (int) $id,
				'status' => LetterRip_Rules::STATUS_UNSUBSCRIBED,
			)
		);
	}

	/** Drop a pending re-subscribe request. The status and any reason stay as they are. */
	public static function clear_reopen( $id, $token = null ) {
		global $wpdb;
		$where = array( 'id' => (int) $id, 'status' => LetterRip_Rules::STATUS_UNSUBSCRIBED );
		if ( null !== $token ) {
			$where['token'] = $token;
		}
		return false !== $wpdb->update( self::table(), array( 'reopen_requested_at' => null, 'confirm_due' => null, 'confirm_attempts' => 0 ), $where );
	}

	/** Save the optional reason an unsubscribed address gave. Never changes the status. */
	public static function set_unsub_reason( $id, $reason, $note ) {
		global $wpdb;
		self::flush_cache();
		return false !== $wpdb->update(
			self::table(),
			array(
				'unsub_reason' => substr( sanitize_key( $reason ), 0, 40 ),
				'unsub_note'   => (string) $note,
			),
			array(
				'id'     => (int) $id,
				'status' => LetterRip_Rules::STATUS_UNSUBSCRIBED,
			)
		);
	}

	/** Unsubscribed rows per saved reason: reason key => count. Rows with no reason are left out. */
	public static function unsub_reason_counts() {
		global $wpdb;
		$t   = self::table();
		$out = array();
		foreach ( (array) $wpdb->get_results( "SELECT unsub_reason, COUNT(*) AS n FROM {$t} WHERE status = 'unsubscribed' AND unsub_reason <> '' GROUP BY unsub_reason", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
			$out[ $r['unsub_reason'] ] = (int) $r['n'];
		}
		return $out;
	}

	/** Lowercase addresses already on the list, for import planning. */
	public static function all_emails() {
		global $wpdb;
		$t = self::table();
		$own = (array) $wpdb->get_col( "SELECT email FROM {$t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
		return array_merge( $own, LetterRip_Merge::emails() );
	}

	public static function count_by_status() {
		if ( null !== self::$status_cache ) {
			return self::$status_cache;
		}
		global $wpdb;
		$t    = self::table();
		$rows = (array) $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$t} GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
		$out  = array_fill_keys( LetterRip_Rules::SUBSCRIBER_STATUSES, 0 );
		foreach ( $rows as $r ) {
			$out[ $r['status'] ] = (int) $r['n'];
		}
		self::$status_cache = $out;
		return $out;
	}

	/** SQL and values for a segment: carries $tag (when given) and does not carry $exclude (when given). @return array{0: string, 1: array} */
	protected static function segment_clause( $tag, $exclude ) {
		$sql  = '';
		$vals = array();
		if ( '' !== $tag ) {
			list( $s, $v ) = self::tag_clause( $tag );
			$sql          .= ' AND ' . $s;
			$vals[]        = $v;
		}
		if ( '' !== $exclude ) {
			list( $s, $v ) = self::tag_clause( $exclude );
			$sql          .= ' AND NOT ( ' . $s . ' )';
			$vals[]        = $v;
		}
		return array( $sql, $vals );
	}

	/** A paused subscriber stays subscribed and is not mailed until the pause ends. */
	private const NOT_PAUSED = '(pause_until IS NULL OR pause_until <= UTC_TIMESTAMP())';

	/** Subscribed addresses only (with the tag and without the excluded tag, when given), after $after_id, oldest id first. Never any other status. */
	public static function subscribed_after( $after_id, $limit, $tag = '', $exclude = '' ) {
		global $wpdb;
		$t                 = self::table();
		list( $sql, $add ) = self::segment_clause( (string) $tag, (string) $exclude );
		$vals              = array_merge( array( LetterRip_Rules::STATUS_SUBSCRIBED, (int) $after_id ), $add, array( (int) $limit ) );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE status = %s AND id > %d AND " . self::NOT_PAUSED . "{$sql} ORDER BY id ASC LIMIT %d", $vals ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders and table name are fixed above.
	}

	/** Subscribed addresses by consent source, most first. @return array<string,int> */
	public static function count_by_source() {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT consent_source, COUNT(*) AS n FROM %i WHERE status = %s GROUP BY consent_source ORDER BY n DESC, consent_source ASC', self::table(), LetterRip_Rules::STATUS_SUBSCRIBED ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ (string) $r['consent_source'] ] = (int) $r['n'];
		}
		return $out;
	}

	/** Subscribed addresses, or only those in the segment. */
	public static function count_subscribed( $tag = '', $exclude = '' ) {
		if ( '' === $tag && '' === $exclude ) {
			return (int) self::count_by_status()[ LetterRip_Rules::STATUS_SUBSCRIBED ];
		}
		global $wpdb;
		$t                 = self::table();
		list( $sql, $add ) = self::segment_clause( (string) $tag, (string) $exclude );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE status = %s{$sql}", array_merge( array( LetterRip_Rules::STATUS_SUBSCRIBED ), $add ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders and table name are fixed above.
	}

	/** The part of count_subscribed() that would be mailed now. */
	public static function count_receiving( $tag = '', $exclude = '' ) {
		global $wpdb;
		$t                 = self::table();
		list( $sql, $add ) = self::segment_clause( (string) $tag, (string) $exclude );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE status = %s AND " . self::NOT_PAUSED . "{$sql}", array_merge( array( LetterRip_Rules::STATUS_SUBSCRIBED ), $add ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders and table name are fixed above.
	}

	/** Filtered rows for the list table. @return array{rows: array[], total: int} */
	public static function query( array $args ) {
		global $wpdb;
		$t     = self::table();
		$where = array( '1=1' );
		$vals  = array();
		if ( ! empty( $args['status'] ) && LetterRip_Rules::valid_status( $args['status'] ) ) {
			$where[] = 'status = %s';
			$vals[]  = $args['status'];
		}
		if ( ! empty( $args['tag'] ) ) {
			list( $tag_sql, $tag_val ) = self::tag_clause( $args['tag'] );
			$where[]                   = $tag_sql;
			$vals[]                    = $tag_val;
		}
		$search = $args['search'] ?? '';
		if ( '' !== $search ) {
			$tags = array_change_key_case( self::tag_counts(), CASE_LOWER );
			if ( isset( $tags[ strtolower( $search ) ] ) ) {
				list( $tag_sql, $tag_val ) = self::tag_clause( $search );
				$where[]                   = $tag_sql;
				$vals[]                    = $tag_val;
			} else {
				$like    = '%' . $wpdb->esc_like( $search ) . '%';
				$where[] = '(email LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR tags LIKE %s)';
				array_push( $vals, $like, $like, $like, $like );
			}
		}
		$order_by = in_array( isset( $args['orderby'] ) ? $args['orderby'] : '', array( 'email', 'last_name', 'status', 'created_at' ), true ) ? $args['orderby'] : 'created_at';
		$order    = ( isset( $args['order'] ) && 'asc' === strtolower( $args['order'] ) ) ? 'ASC' : 'DESC';
		$w        = implode( ' AND ', $where );
		$count    = "SELECT COUNT(*) FROM {$t} WHERE {$w}";
		$total    = (int) ( $vals ? $wpdb->get_var( $wpdb->prepare( $count, $vals ) ) : $wpdb->get_var( $count ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders and table name are fixed above.
		$sql      = "SELECT * FROM {$t} WHERE {$w} ORDER BY {$order_by} {$order} LIMIT %d OFFSET %d";
		$vals[]   = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 20;
		$vals[]   = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		$rows     = (array) $wpdb->get_results( $wpdb->prepare( $sql, $vals ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders, order column and table name are fixed above.
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	public static function export_batch( $after ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bounded keyset export of this plugin's records.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, email, first_name, last_name, phone, note, tags, status, consent_at, consent_source FROM %i WHERE id > %d ORDER BY id ASC LIMIT 250', self::table(), $after ), ARRAY_A );
	}
}
