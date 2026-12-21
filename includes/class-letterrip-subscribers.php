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

	public static function find_by_email( $email ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE email = %s", strtolower( trim( (string) $email ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
	}

	public static function find_by_token( $token ) {
		global $wpdb;
		$t     = self::table();
		$token = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $token ) );
		if ( 32 !== strlen( $token ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE token = %s", $token ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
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
			return substr( $text, 0, 255 );
		}
		return __( 'Subscribed without a confirmation email.', 'letterrip' );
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
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	protected static function text( array $f, $key, $max ) {
		return isset( $f[ $key ] ) ? substr( sanitize_text_field( (string) $f[ $key ] ), 0, $max ) : '';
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
		return 0 < (int) $wpdb->query(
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
		$changed = $wpdb->update( self::table(), $data, $where );
		return null === $token ? false !== $changed : 1 === $changed;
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
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = %s, consent_at = %s, consent_source = %s, consent_text = %s, confirm_due = NULL, confirm_attempts = 0 WHERE status IN ('pending', 'imported') AND id IN ({$in})", $vals ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- placeholders and table name are fixed above.
	}

	/** Double opt-in done: subscribed, with the consent date and source. Clears any reopen request. */
	public static function confirm( array $row, $source ) {
		global $wpdb;
		self::flush_cache();
		return 1 === $wpdb->update(
			self::table(),
			array(
				'status'              => LetterRip_Rules::STATUS_SUBSCRIBED,
				'consent_at'          => current_time( 'mysql', true ),
				'consent_source'      => LetterRip_Rules::clean_source( $source ),
				'consent_text'        => self::consent_wording( LetterRip_Rules::STATUS_SUBSCRIBED, $source ),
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
		return (array) $wpdb->get_col( "SELECT email FROM {$t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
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

	/** Subscribed addresses only (with the tag and without the excluded tag, when given), after $after_id, oldest id first. Never any other status. */
	public static function subscribed_after( $after_id, $limit, $tag = '', $exclude = '' ) {
		global $wpdb;
		$t                 = self::table();
		list( $sql, $add ) = self::segment_clause( (string) $tag, (string) $exclude );
		$vals              = array_merge( array( LetterRip_Rules::STATUS_SUBSCRIBED, (int) $after_id ), $add, array( (int) $limit ) );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE status = %s AND id > %d AND (pause_until IS NULL OR pause_until <= UTC_TIMESTAMP()){$sql} ORDER BY id ASC LIMIT %d", $vals ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders and table name are fixed above.
	}

	/** Subscribed addresses, or only those in the segment. */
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

	public static function count_subscribed( $tag = '', $exclude = '' ) {
		if ( '' === $tag && '' === $exclude ) {
			return (int) self::count_by_status()[ LetterRip_Rules::STATUS_SUBSCRIBED ];
		}
		global $wpdb;
		$t                 = self::table();
		list( $sql, $add ) = self::segment_clause( (string) $tag, (string) $exclude );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE status = %s{$sql}", array_merge( array( LetterRip_Rules::STATUS_SUBSCRIBED ), $add ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders and table name are fixed above.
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
