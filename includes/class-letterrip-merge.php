<?php
/**
 * Merge two contacts into one, and undo it. The contact with the kept address stays.
 * The other row is saved in letterrip_subscriber_merges, where its address and token
 * keep pointing to the merged contact, so an opt-out is never lost. See docs/SPEC.md.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Merge {

	/** Values staff choose. Status, consent, and opt-outs are never a choice. */
	const FIELDS = array( 'first_name', 'last_name', 'phone', 'note', 'tags' );
	/** Fields that can hold both values. */
	const JOINED = array( 'note', 'tags' );
	/** Columns that belong to the status. Undo puts them back together or not at all. */
	const STATUS_FIELDS = array( 'status', 'reopen_requested_at', 'confirm_due', 'confirm_attempts', 'unsub_reason', 'unsub_note' );

	/** True while a merge or an undo announces its own status change. */
	private static $busy = false;

	public static function init() {
		add_action( 'letterrip_unsubscribed', array( __CLASS__, 'note_opt_out' ) );
	}

	public static function table() {
		return LetterRip_Schema::table( 'subscriber_merges' );
	}

	/** Merges that now belong to one contact, newest first. */
	public static function of( $subscriber_id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE owner_id = %d ORDER BY id DESC', self::table(), (int) $subscriber_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** The id of the contact that took over a merged one, by a column of the merged row. 0 when there is none. */
	private static function owner( $column, $value ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT owner_id, %i AS found FROM %i WHERE %i = %s ORDER BY id DESC LIMIT 1', $column, self::table(), $column, $value ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row && (string) $value === (string) $row['found'] ? (int) $row['owner_id'] : 0;
	}

	public static function owner_by_email( $email ) {
		return self::owner( 'gone_email', $email );
	}

	public static function owner_by_token( $token ) {
		return self::owner( 'gone_token', $token );
	}

	/** Follow a merged id to its contact. Any other id is returned as it is. */
	public static function current_id( $id ) {
		$owner = self::owner( 'gone_id', (string) (int) $id );
		return $owner ? $owner : (int) $id;
	}

	/** Addresses that were merged into other contacts, for the import check. @return string[] */
	public static function emails() {
		global $wpdb;
		return (array) $wpdb->get_col( $wpdb->prepare( 'SELECT gone_email FROM %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Someone opted out of a merged contact. Undo must then unsubscribe both. */
	public static function note_opt_out( $subscriber_id ) {
		global $wpdb;
		if ( ! self::$busy ) {
			$wpdb->update( self::table(), array( 'opted_out' => 1 ), array( 'owner_id' => (int) $subscriber_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/** Drop the saved copies of a deleted contact. */
	public static function forget( $subscriber_id ) {
		global $wpdb;
		$done = true;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The copies hold personal data, so they go with the contact.
		foreach ( self::of( $subscriber_id ) as $merge ) {
			$done = false !== $wpdb->delete( $wpdb->options, array( 'option_name' => LetterRip_Custom_Fields::archive_option( $merge['gone_email'] ) ) ) && $done;
		}
		return false !== $wpdb->delete( self::table(), array( 'owner_id' => (int) $subscriber_id ) ) && $done;
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	private static function announce( $id, $before, $after ) {
		self::$busy = true;
		LetterRip_Subscribers::announce( $id, $before, $after );
		self::$busy = false;
	}

	/** The status a merge would give. An opt-out on either side wins. */
	public static function status_after( array $kept, array $gone ) {
		return LetterRip_Rules::STATUS_UNSUBSCRIBED === $gone['status'] ? $gone['status'] : $kept['status'];
	}

	/** Read rows inside the transaction and hold them. Keyed by id. */
	private static function locked( array $ids ) {
		global $wpdb;
		sort( $ids );
		$out = array();
		foreach ( $ids as $id ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', LetterRip_Subscribers::table(), (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $row ) {
				$out[ (int) $id ] = $row;
			}
		}
		return $out;
	}

	private static function transaction( callable $callback ) {
		LetterRip_Subscribers::flush_cache();
		$result = LetterRip_Custom_Fields::change( $callback, 'merge_failed', array( LetterRip_Subscribers::table(), LetterRip_Events::table(), self::table() ) );
		LetterRip_Subscribers::flush_cache();
		return $result;
	}

	/** Stop the transaction when a write failed. */
	private static function must( $written ) {
		if ( false === $written ) {
			throw new \RuntimeException( 'A merge step could not be saved.' );
		}
		return $written;
	}

	/** The value one field gets: 'gone', 'both', or anything else for the kept one. Null when both do not fit. */
	private static function pick( $field, $choice, $kept, $gone ) {
		$kept = (string) $kept;
		$gone = (string) $gone;
		if ( 'both' === $choice && 'note' === $field ) {
			return $kept === $gone ? $kept : trim( $kept . "\n" . $gone );
		}
		if ( 'both' === $choice && 'tags' === $field ) {
			$all = LetterRip_Rules::normalize_tags( $kept . ',' . $gone );
			foreach ( LetterRip_Rules::tag_list( $kept . ',' . $gone ) as $tag ) {
				if ( '' !== $tag && ! LetterRip_Rules::has_tag( $all, $tag ) ) {
					return null;
				}
			}
			return $all;
		}
		return 'gone' === $choice ? $gone : $kept;
	}

	/**
	 * Merge one contact into another.
	 *
	 * @param int   $kept_id The contact whose address is kept.
	 * @param int   $gone_id The contact that goes away.
	 * @param array $choices Field key => kept, gone, or both. Custom fields use custom:<key>.
	 * @return string Notification code.
	 */
	public static function merge( $kept_id, $gone_id, array $choices ) {
		$kept_id = (int) $kept_id;
		$gone_id = (int) $gone_id;
		if ( $kept_id < 1 || $gone_id < 1 || $kept_id === $gone_id ) {
			return 'merge_pick_two';
		}
		$before = '';
		$after  = '';
		$code   = self::transaction(
			static function () use ( $kept_id, $gone_id, $choices, &$before, &$after ) {
				global $wpdb;
				$rows = self::locked( array( $kept_id, $gone_id ) );
				if ( 2 !== count( $rows ) ) {
					return 'merge_pick_two';
				}
				$kept = $rows[ $kept_id ];
				$gone = $rows[ $gone_id ];
				$data = array();
				foreach ( self::FIELDS as $field ) {
					$data[ $field ] = self::pick( $field, $choices[ $field ] ?? '', $kept[ $field ], $gone[ $field ] );
					if ( null === $data[ $field ] ) {
						return 'merge_tags_long';
					}
				}
				if ( LetterRip_Rules::STATUS_BOUNCED === $gone['status'] ) {
					$data['note'] = LetterRip_Bounce::note_with_bounce( $data['note'], $gone['email'], gmdate( 'Y-m-d' ) );
				}
				$data['tracking_optout'] = max( (int) $kept['tracking_optout'], (int) $gone['tracking_optout'] );
				$data['pause_until']     = max( (string) $kept['pause_until'], (string) $gone['pause_until'] ) ?: null;
				$dates                   = array_filter( array( $kept['created_at'], $gone['created_at'] ) );
				$data['created_at']      = $dates ? min( $dates ) : null;
				$before                  = $kept['status'];
				$after                   = self::status_after( $kept, $gone );
				if ( $after !== $before ) {
					$data += array(
						'status'              => $after,
						'reopen_requested_at' => null,
						'confirm_due'         => null,
						'confirm_attempts'    => 0,
						'unsub_reason'        => $gone['unsub_reason'],
						'unsub_note'          => $gone['unsub_note'],
					);
				}

				// Custom values. Only a value taken from the other contact is written.
				$defs        = LetterRip_Custom_Fields::definitions();
				$kept_values = LetterRip_Custom_Fields::stored( $kept_id );
				$gone_values = LetterRip_Custom_Fields::stored( $gone_id );
				$shown       = LetterRip_Custom_Fields::values( $gone, $defs );
				$values      = $kept_values;
				foreach ( array_keys( $defs ) as $key ) {
					if ( 'gone' === ( $choices[ 'custom:' . $key ] ?? '' ) ) {
						$values[ $key ] = $shown[ $key ] ?? '';
					}
				}

				// phpcs:disable WordPress.DB.DirectDatabaseQuery -- One transaction over the plugin's tables.
				self::must( $wpdb->update( LetterRip_Subscribers::table(), $data, array( 'id' => $kept_id ) ) );
				if ( $values !== $kept_values ) {
					self::must( LetterRip_Custom_Fields::store( $kept_id, $values ) );
				}
				$events = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE subscriber_id = %d', LetterRip_Events::table(), $gone_id ) ) );
				self::move_events( $events, $gone_id, $kept_id );
				$older = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE owner_id = %d', self::table(), $gone_id ) ) );
				self::must( $wpdb->update( self::table(), array( 'owner_id' => $kept_id ), array( 'owner_id' => $gone_id ) ) );
				self::must( $wpdb->delete( $wpdb->options, array( 'option_name' => LetterRip_Custom_Fields::VALUE_PREFIX . $gone_id ) ) );
				self::must( $wpdb->delete( LetterRip_Subscribers::table(), array( 'id' => $gone_id ) ) ?: false );
				$snapshot = wp_json_encode(
					array(
						'kept'          => $kept,
						'kept_values'   => $kept_values,
						'gone'          => $gone,
						'gone_values'   => $gone_values,
						'merged'        => self::locked( array( $kept_id ) )[ $kept_id ],
						'merged_values' => $values,
						'events'        => $events,
						'older'         => $older,
					)
				);
				self::must( $snapshot );
				self::must(
					$wpdb->insert(
						self::table(),
						array(
							'kept_id'    => $kept_id,
							'gone_id'    => $gone_id,
							'owner_id'   => $kept_id,
							'gone_email' => $gone['email'],
							'gone_token' => $gone['token'],
							'snapshot'   => $snapshot,
							'author_id'  => get_current_user_id(),
							'created_at' => current_time( 'mysql', true ),
						)
					)
				);
				// phpcs:enable WordPress.DB.DirectDatabaseQuery
				return 'merge_done';
			}
		);
		if ( 'merge_done' === $code ) {
			self::announce( $kept_id, $before, $after );
		}
		return $code;
	}

	private static function move_events( array $ids, $from, $to ) {
		global $wpdb;
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$in = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			self::must( $wpdb->query( $wpdb->prepare( "UPDATE %i SET subscriber_id = %d WHERE subscriber_id = %d AND id IN ({$in})", array_merge( array( LetterRip_Events::table(), $to, $from ), $chunk ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders are fixed above.
		}
	}

	/** Split a merged contact into its two contacts again. @return string Notification code. */
	public static function undo( $merge_id ) {
		$changes = array();
		$code    = self::transaction(
			static function () use ( $merge_id, &$changes ) {
				global $wpdb;
				// phpcs:disable WordPress.DB.DirectDatabaseQuery -- One transaction over the plugin's tables.
				$merge = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', self::table(), (int) $merge_id ), ARRAY_A );
				$saved = $merge ? json_decode( $merge['snapshot'], true ) : null;
				if ( ! is_array( $saved ) ) {
					return 'merge_missing';
				}
				$kept_id = (int) $merge['kept_id'];
				$gone_id = (int) $merge['gone_id'];
				$newest  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE kept_id = %d', self::table(), $kept_id ) );
				if ( (int) $merge['owner_id'] !== $kept_id || $newest !== (int) $merge['id'] ) {
					return 'merge_undo_order';
				}
				$now  = self::locked( array( $kept_id ) )[ $kept_id ] ?? null;
				$used = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d OR email = %s OR token = %s LIMIT 1', LetterRip_Subscribers::table(), $gone_id, $merge['gone_email'], $merge['gone_token'] ) );
				if ( ! $now || $used ) {
					return 'merge_undo_used';
				}
				$was    = $saved['kept'];
				$merged = $saved['merged'];
				$gone   = $saved['gone'];
				$out    = LetterRip_Rules::STATUS_UNSUBSCRIBED;
				$left   = ! empty( $merge['opted_out'] ) || ( $out === $now['status'] && $out !== $merged['status'] );

				// The kept contact: put back what the merge changed, and keep what changed since.
				$data = array();
				foreach ( array_merge( self::FIELDS, array( 'tracking_optout', 'pause_until', 'created_at' ) ) as $field ) {
					if ( (string) $now[ $field ] === (string) $merged[ $field ] ) {
						$data[ $field ] = $was[ $field ];
					}
				}
				if ( ! $left && $was['status'] !== $merged['status'] && $now['status'] === $merged['status'] && $now['email'] === $was['email'] ) {
					$data += array_intersect_key( $was, array_flip( self::STATUS_FIELDS ) );
				}
				if ( $data ) {
					self::must( $wpdb->update( LetterRip_Subscribers::table(), $data, array( 'id' => $kept_id ) ) );
				}
				$defs   = LetterRip_Custom_Fields::definitions();
				$values = LetterRip_Custom_Fields::stored( $kept_id );
				foreach ( array_keys( $defs ) as $key ) {
					if ( ( $values[ $key ] ?? null ) === ( $saved['merged_values'][ $key ] ?? null ) ) {
						unset( $values[ $key ] );
						if ( isset( $saved['kept_values'][ $key ] ) ) {
							$values[ $key ] = $saved['kept_values'][ $key ];
						}
					}
				}
				self::must( LetterRip_Custom_Fields::store( $kept_id, $values ) );

				// The other contact: as it was, plus any opt-out made since the merge.
				$status = $gone['status'];
				$gone   = array_merge( $gone, array( 'confirm_due' => null, 'confirm_attempts' => 0 ) );
				if ( $left && $out !== $status ) {
					$gone = array_merge( $gone, array( 'status' => $out, 'reopen_requested_at' => null ) );
				}
				if ( (int) $now['tracking_optout'] > (int) $merged['tracking_optout'] ) {
					$gone['tracking_optout'] = 1;
				}
				if ( (string) $now['pause_until'] > (string) $merged['pause_until'] ) {
					$gone['pause_until'] = $now['pause_until'];
				}
				self::must( $wpdb->insert( LetterRip_Subscribers::table(), $gone ) );
				$gone_values = array_intersect_key( $saved['gone_values'], $defs );
				if ( $gone_values ) {
					self::must( LetterRip_Custom_Fields::store( $gone_id, $gone_values ) );
				}
				self::move_events( array_map( 'intval', $saved['events'] ), $kept_id, $gone_id );
				foreach ( $saved['older'] as $older ) {
					self::must( $wpdb->update( self::table(), array( 'owner_id' => $gone_id ) + ( $left ? array( 'opted_out' => 1 ) : array() ), array( 'id' => (int) $older ) ) );
				}
				self::must( $wpdb->delete( self::table(), array( 'id' => (int) $merge['id'] ) ) );
				// phpcs:enable WordPress.DB.DirectDatabaseQuery
				$changes = array(
					array( $kept_id, $now['status'], $data['status'] ?? $now['status'] ),
					array( $gone_id, $status, $gone['status'] ),
				);
				return $left ? 'merge_undone_opted_out' : 'merge_undone';
			}
		);
		foreach ( $changes as list( $id, $before, $after ) ) {
			if ( 0 === strpos( $code, 'merge_undone' ) ) {
				self::announce( $id, $before, $after );
			}
		}
		return $code;
	}

	private static function url( array $args ) {
		return LetterRip_Admin::url( array( 'tab' => 'subscribers' ) + $args );
	}

	/** The compare screen address for two contacts. */
	public static function screen_args( array $ids ) {
		return array(
			'sub' => 'merge',
			'a'   => (int) $ids[0],
			'b'   => (int) $ids[1],
		);
	}

	private static function radio( $name, $value, $checked, $text ) {
		return '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $checked, true, false ) . '> ' . ( '' === $text ? '<em>' . esc_html__( 'Blank', 'letterrip' ) . '</em>' : nl2br( esc_html( $text ) ) ) . '</label>';
	}

	/** Two contacts side by side. The form sends contact ids, so the choices don't depend on the column order. */
	public static function screen( $a, $b ) {
		$a = LetterRip_Subscribers::get( $a );
		$b = is_int( $b ) ? LetterRip_Subscribers::get( $b ) : LetterRip_Subscribers::find_by_email( $b );
		echo '<h2>' . esc_html__( 'Merge contacts', 'letterrip' ) . '</h2>';
		if ( ! $a || ! $b || $a['id'] === $b['id'] ) {
			echo '<p>' . esc_html__( 'Select two different contacts on the list, then select Merge in Bulk actions.', 'letterrip' ) . '</p>';
			return;
		}
		// Start with the address that can be mailed.
		$kept = LetterRip_Rules::STATUS_SUBSCRIBED === $b['status'] && LetterRip_Rules::STATUS_SUBSCRIBED !== $a['status'] ? $b : $a;
		$gone = $kept === $a ? $b : $a;
		echo '<p>' . esc_html__( 'Select the values to keep. The merged contact keeps the activity of both. If either contact unsubscribed, the merged contact is unsubscribed. You can undo the merge on the contact’s record.', 'letterrip' ) . '</p>';
		LetterRip_Screens::form_open( 'merge_subscribers' );
		foreach ( array( $a, $b ) as $row ) {
			echo '<input type="hidden" name="ids[]" value="' . (int) $row['id'] . '">';
		}
		echo '<table class="widefat striped letterrip-merge" style="max-width:900px;"><thead><tr><th scope="col">' . esc_html__( 'Field', 'letterrip' ) . '</th><th scope="col">' . esc_html__( 'First contact', 'letterrip' ) . '</th><th scope="col">' . esc_html__( 'Second contact', 'letterrip' ) . '</th><th scope="col">' . esc_html__( 'Combined', 'letterrip' ) . '</th></tr></thead><tbody>';
		$labels = LetterRip_Subscriber_Form::fields();
		echo '<tr><th scope="row">' . esc_html( $labels['email'][0] ) . '</th>';
		foreach ( array( array( $a, $b ), array( $b, $a ) ) as list( $row, $other ) ) {
			/* translators: %s: subscriber status */
			$note = sprintf( __( 'Status after the merge: %s', 'letterrip' ), LetterRip_Rules::subscriber_status_label( self::status_after( $row, $other ) ) );
			echo '<td>' . self::radio( 'keep', $row['id'], $row === $kept, $row['email'] ) . '<br><span class="description">' . esc_html( $note ) . '</span></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in radio().
		}
		echo '<td></td></tr>';
		$defs   = LetterRip_Custom_Fields::definitions();
		$custom = array(
			$a['id'] => LetterRip_Custom_Fields::values( $a, $defs ),
			$b['id'] => LetterRip_Custom_Fields::values( $b, $defs ),
		);
		$lines  = array();
		foreach ( self::FIELDS as $field ) {
			$lines[ $field ] = array( $labels[ $field ][0], $a[ $field ], $b[ $field ] );
		}
		foreach ( $defs as $key => $label ) {
			$lines[ 'custom:' . $key ] = array( $label, $custom[ $a['id'] ][ $key ] ?? '', $custom[ $b['id'] ][ $key ] ?? '' );
		}
		foreach ( $lines as $field => list( $label, $first, $second ) ) {
			$name   = 'pick[' . $field . ']';
			$joined = in_array( $field, self::JOINED, true );
			$start  = $kept === $a ? array( $a['id'], $first, $b['id'] ) : array( $b['id'], $second, $a['id'] );
			$start  = $joined ? 'both' : ( '' === trim( (string) $start[1] ) ? $start[2] : $start[0] );
			// A blank on both sides stays with the kept contact, so nothing is written for it.
			$start = '' === trim( $first . $second ) ? $kept['id'] : $start;
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . self::radio( $name, $a['id'], (string) $start === (string) $a['id'], (string) $first ) . '</td><td>' . self::radio( $name, $b['id'], (string) $start === (string) $b['id'], (string) $second ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in radio().
			echo $joined ? self::radio( $name, 'both', 'both' === $start, __( 'Keep both', 'letterrip' ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in radio().
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		if ( LetterRip_Settings::topics() ) {
			echo '<p class="description">' . esc_html__( 'Readers pick topics by tag. If a reader left a topic on one contact, keeping both sets of tags adds it back.', 'letterrip' ) . '</p>';
		}
		submit_button( __( 'Merge contacts', 'letterrip' ) );
		echo '</form>';
	}

	/** Turn the posted form into a merge. @return array{0: string, 1: int} Notification code and the kept id. */
	public static function from_form( array $req ) {
		$ids  = isset( $req['ids'] ) && is_array( $req['ids'] ) ? array_values( array_unique( array_map( 'intval', $req['ids'] ) ) ) : array();
		$keep = isset( $req['keep'] ) ? (int) $req['keep'] : 0;
		if ( 2 !== count( $ids ) || ! in_array( $keep, $ids, true ) ) {
			return array( 'merge_pick_two', 0 );
		}
		$gone    = $keep === $ids[0] ? $ids[1] : $ids[0];
		$choices = array();
		foreach ( isset( $req['pick'] ) && is_array( $req['pick'] ) ? $req['pick'] : array() as $field => $pick ) {
			$choices[ $field ] = 'both' === $pick ? 'both' : ( (int) $pick === $gone ? 'gone' : 'kept' );
		}
		return array( self::merge( $keep, $gone, $choices ), $keep );
	}

	/** The merge box on a contact's record: earlier merges with Undo, and a way to start one. Escaped. */
	public static function record_box( array $row ) {
		echo '<h3>' . esc_html__( 'Merged contacts', 'letterrip' ) . '</h3>';
		foreach ( self::of( $row['id'] ) as $merge ) {
			LetterRip_Screens::form_open( 'undo_merge' );
			echo '<input type="hidden" name="id" value="' . (int) $row['id'] . '"><input type="hidden" name="merge" value="' . (int) $merge['id'] . '"><p>';
			/* translators: 1: email address, 2: date */
			echo esc_html( sprintf( __( '%1$s, merged %2$s', 'letterrip' ), $merge['gone_email'], get_date_from_gmt( $merge['created_at'], get_option( 'date_format' ) ) ) ) . ' ';
			submit_button( __( 'Undo merge', 'letterrip' ), 'secondary small', 'submit', false, array( 'id' => 'letterrip-undo-' . (int) $merge['id'] ) );
			echo '</p></form>';
		}
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( LetterRip_Admin::PAGE ) . '"><input type="hidden" name="tab" value="subscribers"><input type="hidden" name="sub" value="merge"><input type="hidden" name="a" value="' . (int) $row['id'] . '">';
		echo '<p><label for="letterrip-merge-with">' . esc_html__( 'Merge with the contact at this email address', 'letterrip' ) . '</label><br><input id="letterrip-merge-with" class="regular-text" type="email" name="with" required autocomplete="off"> ';
		submit_button( __( 'Compare', 'letterrip' ), 'secondary', '', false );
		echo '</p></form>';
	}
}
