<?php
/**
 * Saved newsletters: every read and write of letterrip_newsletters.
 * Statuses: draft, scheduled (send_at holds the UTC time; see LetterRip_Schedule), sending, sent.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Store {

	const STATUSES = array( 'draft', 'scheduled', 'sending', 'sent', 'partial', 'failed' );

	public static function table() {
		return LetterRip_Schema::table( 'newsletters' );
	}

	public static function get( $id ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
	}

	/** Body goes through wp_kses_post on every save. */
	public static function clean_body( $html ) {
		return wp_kses_post( (string) $html );
	}

	/** Create (id 0) or update. Returns the id, or 0 when the subject is empty. A locked row is never changed. $blocks is the JSON behind the body, or null for an HTML draft. */
	public static function save( $id, $subject, $body, $template, $tag = '', $exclude = '', $layout = LetterRip_Email_Layout::DEFAULT_LAYOUT, $footer = null, $blocks = null ) {
		if ( ! $id ) {
			return self::save_issue( $id, $subject, $body, $template, $tag, $exclude, $layout, $footer, $blocks );
		}
		$scope = 'issue_' . (int) $id;
		if ( ! LetterRip_Lock::acquire( $scope ) ) {
			return 0;
		}
		try {
			return self::save_issue( $id, $subject, $body, $template, $tag, $exclude, $layout, $footer, $blocks );
		} finally {
			LetterRip_Lock::release( $scope );
		}
	}

	private static function save_issue( $id, $subject, $body, $template, $tag, $exclude, $layout, $footer, $blocks ) {
		global $wpdb;
		$subject = mb_substr( sanitize_text_field( (string) $subject ), 0, 191 );
		if ( '' === $subject ) {
			return 0;
		}
		$data = array(
			'subject'      => $subject,
			'body'         => self::clean_body( $body ),
			'template'     => LetterRip_Templates::valid( $template ) ? $template : 'announcement',
			'target_tag'   => LetterRip_Rules::clean_tag( $tag ),
			'email_layout' => LetterRip_Email_Layout::clean( $layout ),
			'footer_html'  => LetterRip_Email_Layout::clean_footer( $footer ?? ( $id ? '' : LetterRip_Settings::footer_html() ) ),
			'exclude_tag'  => LetterRip_Rules::clean_tag( $exclude ),
			'blocks'       => '' === (string) $blocks ? null : (string) $blocks,
			'updated_at'   => current_time( 'mysql', true ),
		);
		if ( $id ) {
			$row = self::get( $id );
			if ( ! $row || 'draft' !== $row['status'] ) {
				return 0;
			}
			if ( null === $footer ) {
				unset( $data['footer_html'] );
			}
			LetterRip_Revisions::baseline( $row );
			$data['previewed_at'] = null; // an edited message is previewed again before it is sent
			$updated              = $wpdb->update(
				self::table(),
				$data,
				array(
					'id'     => (int) $id,
					'status' => 'draft',
				)
			);
			if ( false === $updated ) {
				return 0;
			}
			LetterRip_Revisions::record( $id );
			return (int) $id;
		}
		$data['created_at'] = $data['updated_at'];
		$data['status']     = 'draft';
		$wpdb->insert( self::table(), $data );
		$new = (int) $wpdb->insert_id;
		LetterRip_Revisions::record( $new );
		return $new;
	}

	/**
	 * Undo the 1.1.0 "Edit and resend": a draft with delivery events becomes sent again.
	 * The counts come from the events, and the text from the revision that was current at the send.
	 */
	public static function restore_sent( $id ) {
		global $wpdb;
		$scope = 'issue_' . (int) $id;
		if ( ! LetterRip_Lock::acquire( $scope ) ) {
			return false;
		}
		try {
			$row = self::get( $id );
			if ( ! $row || ! empty( $row['trashed'] ) || 'draft' !== $row['status'] ) {
				return false;
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The plugin's own tables.
			$events = LetterRip_Events::table();
			$sent   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT subscriber_id) AS n, MAX(created_at) AS at FROM %i WHERE newsletter_id = %d AND type = 'sent'", $events, (int) $id ), ARRAY_A );
			if ( ! $sent || ! (int) $sent['n'] ) {
				return false;
			}
			$failed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT subscriber_id) FROM %i WHERE newsletter_id = %d AND type = 'delivery_failed' AND subscriber_id NOT IN ( SELECT subscriber_id FROM %i WHERE newsletter_id = %d AND type = 'sent' )", $events, (int) $id, $events, (int) $id ) );
			$revs   = LetterRip_Revisions::table();
			$text   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE newsletter_id = %d AND created_at <= %s ORDER BY id DESC LIMIT 1', $revs, (int) $id, $sent['at'] ), ARRAY_A );
			if ( ! $text ) { // Sent before revisions were kept: the oldest copy is the text from before the first edit.
				$text = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE newsletter_id = %d ORDER BY id ASC LIMIT 1', $revs, (int) $id ), ARRAY_A );
			}
			$data = $text ? array_intersect_key( $text, array_flip( LetterRip_Revisions::FIELDS ) ) : array();
			if ( isset( $data['blocks'] ) && '' === $data['blocks'] ) {
				$data['blocks'] = null;
			}
			return (bool) $wpdb->update(
				self::table(),
				$data + array(
					'status'          => $failed ? 'partial' : 'sent',
					'sent_count'      => (int) $sent['n'],
					'failed_count'    => $failed,
					'recipient_count' => (int) $sent['n'] + $failed,
					'sent_at'         => $sent['at'],
					'updated_at'      => current_time( 'mysql', true ),
				),
				array(
					'id'     => (int) $id,
					'status' => 'draft',
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery
		} finally {
			LetterRip_Lock::release( $scope );
		}
	}

	public static function duplicate( $id ) {
		$row = self::get( $id );
		return $row ? self::save(
			0,
			sprintf( /* translators: %s: newsletter subject */ __( '%s (copy)', 'letterrip' ), $row['subject'] ),
			$row['body'],
			$row['template'],
			$row['target_tag'],
			$row['exclude_tag'] ?? '',
			$row['email_layout'] ?? '',
			$row['footer_html'] ?? '',
			$row['blocks'] ?? null
		) : 0;
	}

	public static function trash( $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return false;
		}
		if ( in_array( $row['status'], array( 'sending', 'scheduled' ), true ) ) {
			return false;
		}
		$done = false !== $wpdb->update(
			self::table(),
			array( 'trashed' => 1 ),
			array(
				'id'     => (int) $id,
				'status' => $row['status'],
			)
		);
		if ( $done ) {
			LetterRip_Missed_Schedules::forget( $id );
		}
		return $done;
	}

	public static function restore( $id ) {
		global $wpdb;
		return (bool) $wpdb->update( self::table(), array( 'trashed' => 0 ), array( 'id' => (int) $id, 'trashed' => 1 ) );
	}

	public static function count_trashed() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE trashed = 1', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function status_label( $status ) {
		$labels = array(
			'draft'     => __( 'Draft', 'letterrip' ),
			'scheduled' => __( 'Scheduled', 'letterrip' ),
			'sending'   => __( 'Sending', 'letterrip' ),
			'sent'      => __( 'Sent', 'letterrip' ),
			'partial'   => __( 'Partially sent', 'letterrip' ),
			'failed'    => __( 'Failed', 'letterrip' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	public static function mark_previewed( $id ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'previewed_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $id ) );
	}

	public static function update_progress( $id, array $data ) {
		global $wpdb;
		return false !== $wpdb->update( self::table(), $data, array( 'id' => (int) $id ) );
	}

	/** Filtered rows for the list table. @return array{rows: array[], total: int} */
	public static function query( array $args ) {
		global $wpdb;
		$t     = self::table();
		$where = array( ! empty( $args['trashed'] ) ? 'trashed = 1' : 'trashed = 0' );
		$vals  = array();
		if ( ! empty( $args['status'] ) && in_array( $args['status'], self::STATUSES, true ) ) {
			$where[] = 'status = %s';
			$vals[]  = $args['status'];
		}
		if ( ! empty( $args['search'] ) ) {
			$where[] = 'subject LIKE %s';
			$vals[]  = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}
		$w      = implode( ' AND ', $where );
		$count  = "SELECT COUNT(*) FROM {$t} WHERE {$w}";
		$total  = (int) ( $vals ? $wpdb->get_var( $wpdb->prepare( $count, $vals ) ) : $wpdb->get_var( $count ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders and table name are fixed above.
		$vals[] = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 20;
		$vals[] = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$w} ORDER BY id DESC LIMIT %d OFFSET %d", $vals ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders and table name are fixed above.
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	public static function count_by_status() {
		global $wpdb;
		$t   = self::table();
		$out = array_fill_keys( self::STATUSES, 0 );
		foreach ( (array) $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$t} WHERE trashed = 0 GROUP BY status", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from LetterRip_Schema::table().
			$out[ $r['status'] ] = (int) $r['n'];
		}
		return $out;
	}
}
