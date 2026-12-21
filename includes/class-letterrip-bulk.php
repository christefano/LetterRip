<?php
/**
 * Bulk actions on the Subscribers list, except Send confirmation and Subscribe
 * (those live in LetterRip_Actions). Each handler checks the
 * capability and the list's bulk nonce itself, and returns array( code, counts,
 * extra query values ) like the Actions handlers do. Export selected as CSV
 * streams a file, so LetterRip_Admin::bulk() calls selected() and csv().
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Bulk {

	const NONCE = 'bulk-subscribers';

	/** Bulk action slug => handler method. */
	const HANDLERS = array(
		'mark_bounced' => 'do_mark_bounced',
		'unsubscribe'  => 'do_unsubscribe',
		'mark_pending' => 'do_mark_pending',
		'add_tag'      => 'do_add_tag',
		'remove_tag'   => 'do_remove_tag',
		'delete'       => 'do_delete',
	);

	const CSV_HEADER = array( 'email', 'first_name', 'last_name', 'phone', 'note', 'tags', 'status', 'consent_at', 'consent_source' );

	public static function allowed( array $req ) {
		return current_user_can( LetterRip_Actions::CAP ) && isset( $req['_wpnonce'] ) && is_string( $req['_wpnonce'] ) && wp_verify_nonce( $req['_wpnonce'], self::NONCE );
	}

	/** Ticked row ids, or null when the request is refused. */
	public static function selected( array $req ) {
		if ( ! self::allowed( $req ) ) {
			return null;
		}
		return isset( $req['subscriber'] ) ? array_values( array_unique( array_filter( array_map( 'intval', (array) $req['subscriber'] ) ) ) ) : array();
	}

	/** Run a bulk action by its slug. @return array{0: string, 1: int[], 2: array} */
	public static function run( $action, array $req ) {
		if ( ! isset( self::HANDLERS[ $action ] ) ) {
			return array( 'forbidden', array(), array() );
		}
		return call_user_func( array( __CLASS__, self::HANDLERS[ $action ] ), $req );
	}

	protected static function with_ids( array $req, callable $fn ) {
		$ids = self::selected( $req );
		if ( null === $ids ) {
			return array( 'forbidden', array(), array() );
		}
		if ( ! $ids ) {
			return array( 'bulk_none', array(), array() );
		}
		return $fn( $ids );
	}

	public static function do_mark_bounced( array $req ) {
		return self::with_ids(
			$req,
			function ( $ids ) {
				list( $marked, $skipped ) = LetterRip_Bounce::mark_ids( $ids, 'marked as bounced by an administrator' );
				return array( 'bulk_bounced', array( $marked, $skipped ), array() );
			}
		);
	}

	/** Stop mailing every ticked row that is not unsubscribed already. */
	public static function do_unsubscribe( array $req ) {
		return self::with_ids(
			$req,
			function ( $ids ) {
				$done    = 0;
				$skipped = 0;
				foreach ( $ids as $id ) {
					$row = LetterRip_Subscribers::get( $id );
					if ( $row && LetterRip_Rules::STATUS_UNSUBSCRIBED !== $row['status'] && LetterRip_Subscribers::set_status( $id, LetterRip_Rules::STATUS_UNSUBSCRIBED ) ) {
						++$done;
					} else {
						++$skipped;
					}
				}
				return array( 'bulk_unsubscribed', array( $done, $skipped ), array() );
			}
		);
	}

	/**
	 * Undo a wrong Subscribe or a bounce: subscribed and bounced rows go back to
	 * pending and lose the consent date. No email is sent here. The Send
	 * confirmation bulk action mails the link. An opt-out is never undone.
	 */
	public static function do_mark_pending( array $req ) {
		return self::with_ids(
			$req,
			function ( $ids ) {
				$done    = 0;
				$skipped = 0;
				foreach ( $ids as $id ) {
					$row = LetterRip_Subscribers::get( $id );
					if ( $row && in_array( $row['status'], array( LetterRip_Rules::STATUS_SUBSCRIBED, LetterRip_Rules::STATUS_BOUNCED ), true ) && self::set_pending( $id ) ) {
						++$done;
					} else {
						++$skipped;
					}
				}
				return array( 'bulk_pending', array( $done, $skipped ), array() );
			}
		);
	}

	protected static function set_pending( $id ) {
		global $wpdb;
		LetterRip_Subscribers::flush_cache();
		return false !== $wpdb->update(
			LetterRip_Subscribers::table(),
			array(
				'status'     => LetterRip_Rules::STATUS_PENDING,
				'consent_at' => null,
			),
			array( 'id' => (int) $id )
		);
	}

	public static function do_add_tag( array $req ) {
		return self::change_tag( $req, true );
	}

	public static function do_remove_tag( array $req ) {
		return self::change_tag( $req, false );
	}

	protected static function change_tag( array $req, $add ) {
		return self::with_ids(
			$req,
			function ( $ids ) use ( $req, $add ) {
				$tag = LetterRip_Rules::clean_tag( isset( $req['bulk_tag'] ) ? (string) $req['bulk_tag'] : '' );
				if ( '' === $tag ) {
					return array( 'bulk_tag_missing', array(), array() );
				}
				$changed   = 0;
				$unchanged = 0;
				$full      = 0;
				foreach ( $ids as $id ) {
					$row = LetterRip_Subscribers::get( $id );
					if ( ! $row ) {
						++$unchanged;
						continue;
					}
					$new = self::tags_after( $row['tags'], $tag, $add );
					if ( null === $new ) {
						++$full;
					} elseif ( $new === LetterRip_Rules::normalize_tags( $row['tags'] ) || ! LetterRip_Subscribers::set_tags( $id, $new ) ) {
						++$unchanged;
					} else {
						++$changed;
					}
				}
				return array( $add ? 'bulk_tag_added' : 'bulk_tag_removed', array( $changed, $unchanged, $full ), array() );
			}
		);
	}

	/** The tag list after adding or removing one tag (case-insensitive), or null when the list would pass 255 characters. */
	public static function tags_after( $tags, $tag, $add ) {
		$list = LetterRip_Rules::tag_list( $tags );
		$has  = LetterRip_Rules::has_tag( $tags, $tag );
		if ( $add && ! $has ) {
			$list[] = $tag;
		} elseif ( ! $add && $has ) {
			$list = array_values(
				array_filter(
					$list,
					function ( $t ) use ( $tag ) {
						return strtolower( $t ) !== strtolower( $tag );
					}
				)
			);
		}
		$out = LetterRip_Rules::normalize_tags( implode( ', ', $list ) );
		return $add && ! $has && strlen( implode( ', ', $list ) ) > 255 ? null : $out;
	}

	/** Delete the ticked rows. The list asks for a confirmation before it posts. */
	public static function do_delete( array $req ) {
		return self::with_ids(
			$req,
			function ( $ids ) {
				$done    = 0;
				$missing = 0;
				foreach ( $ids as $id ) {
					if ( LetterRip_Subscribers::get( $id ) && LetterRip_Subscribers::delete( $id ) ) {
						++$done;
					} else {
						++$missing;
					}
				}
				return array( 'bulk_deleted', array( $done, $missing ), array() );
			}
		);
	}

	public static function csv_header( array $definitions = array() ) {
		$columns = array_map( static function ( $key ) { return 'custom:' . $key; }, array_keys( $definitions ) );
		return LetterRip_Rules::csv_line( array_merge( self::CSV_HEADER, array( LetterRip_Rules::CSV_ESCAPE_MARKER ), $columns ) );
	}

	public static function csv_row( array $row, array $definitions = array() ) {
		$cells = array();
		foreach ( self::CSV_HEADER as $field ) {
			$cells[] = $row[ $field ] ?? '';
		}
		$cells[] = '1';
		$values = LetterRip_Custom_Fields::values( $row, $definitions );
		foreach ( $definitions as $key => $label ) {
			$cells[] = $values[ $key ] ?? '';
		}
		return LetterRip_Rules::csv_line( $cells, true );
	}

	public static function csv( array $rows ) {
		$definitions = LetterRip_Custom_Fields::definitions();
		$csv = self::csv_header( $definitions );
		foreach ( $rows as $row ) {
			$csv .= self::csv_row( $row, $definitions );
		}
		return $csv;
	}
}
