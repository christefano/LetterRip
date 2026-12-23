<?php
/**
 * Newsletter button handlers. Each do_* method checks the capability and the
 * nonce itself, does the work, and returns array( code, counts, extra query
 * values ). The admin-post wrapper only redirects with that result, and the
 * next page prints the notification (LetterRip_Notices). Keeping the
 * check inside do_* is what the tests post against.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Actions {

	const CAP = 'manage_options';

	/** admin-post action => handler method and the tab the redirect lands on. */
	const ROUTES = array(
		'correct_edition'          => array( 'do_correct_edition', 'newsletters' ),
		'add_subscriber'           => array( 'do_add_subscriber', 'subscribers' ),
		'edit_subscriber'          => array( 'do_edit_subscriber', 'subscribers' ),
		'unsubscribe_subscriber'   => array( 'do_unsubscribe_subscriber', 'subscribers' ),
		'confirm_subscriber'       => array( 'do_confirm_subscriber', 'subscribers' ),
		'merge_subscribers'        => array( 'do_merge_subscribers', 'subscribers' ),
		'undo_merge'               => array( 'do_undo_merge', 'subscribers' ),
		'delete_subscriber'        => array( 'do_delete_subscriber', 'subscribers' ),

		'import_csv'               => array( 'do_import_csv', 'import' ),
		'import_text'              => array( 'do_import_text', 'import' ),
		'mark_bounced_list'        => array( 'do_mark_bounced_list', 'subscribers' ),
		'save_field'               => array( 'do_save_field', 'fields' ),
		'delete_field'             => array( 'do_delete_field', 'fields' ),
		'save_template'            => array( 'do_save_template', 'templates' ),
		'delete_template'          => array( 'do_delete_template', 'templates' ),
		'template_from_newsletter' => array( 'do_template_from_newsletter', 'templates' ),
		'save'                     => array( 'do_save', 'newsletters' ),
		'trash'                    => array( 'do_trash', 'newsletters' ),
		'restore'                  => array( 'do_restore', 'newsletters' ),
		'restore_revision'         => array( 'do_restore_revision', 'newsletters' ),
		'duplicate'                => array( 'do_duplicate', 'newsletters' ),
		'restore_sent'             => array( 'do_restore_sent', 'newsletters' ),
		'send'                     => array( 'do_send', 'newsletters' ),
		'test_send'                => array( 'do_test_send', 'newsletters' ),
		'test_send_to'             => array( 'do_test_send_to', 'newsletters' ),
		'send_one'                 => array( 'do_send_one', 'newsletters' ),
		'save_as_template'         => array( 'do_save_as_template', 'templates' ),
		'test_message'             => array( 'do_test_message', 'settings' ),
		'schedule'                 => array( 'do_schedule', 'newsletters' ),
		'cancel_schedule'          => array( 'do_cancel_schedule', 'newsletters' ),
		'send_state'               => array( 'do_send_state', 'newsletters' ),
		'publish_web'              => array( 'do_publish_web', 'newsletters' ),
		'remove_web'               => array( 'do_remove_web', 'newsletters' ),
		'draft_from_post'          => array( 'do_draft_from_post', 'newsletters' ),
		'check_sender_id'          => array( 'do_check_sender_id', 'settings' ),
	);

	public static function nonce_name( $action ) {
		return 'letterrip_newsletter_' . $action;
	}

	public static function allowed( array $req, $action ) {
		return current_user_can( self::CAP )
			&& isset( $req['_wpnonce'] ) && is_string( $req['_wpnonce'] )
			&& wp_verify_nonce( (string) $req['_wpnonce'], self::nonce_name( $action ) );
	}

	protected static function forbidden() {
		return array( 'forbidden', array(), array() );
	}

	protected static function field( array $req, $key ) {
		return isset( $req[ $key ] ) && is_scalar( $req[ $key ] ) ? (string) $req[ $key ] : '';
	}

	public static function do_save_field( array $req ) {
		if ( ! self::allowed( $req, 'save_field' ) ) {
			return self::forbidden();
		}
		$key   = self::field( $req, 'field_key' );
		$label = self::field( $req, 'field_label' );
		$existing = '1' === self::field( $req, 'field_existing' );
		$core     = in_array( $key, LetterRip_Subscriber_Form::EDITABLE_LABELS, true );
		if ( ! ( $core ? $existing : LetterRip_Field_Validation::valid_key( $key ) ) || ! LetterRip_Custom_Fields::valid_label( $label ) ) {
			return array( 'field_invalid', array(), array() );
		}
		$required = null;
		if ( ! $existing || '1' === self::field( $req, 'field_required_present' ) ) {
			$required = '1' === self::field( $req, 'field_required' );
		}
		$saved = LetterRip_Custom_Fields::save_definition( $key, $label, $existing, $required );
		return array( $saved ? 'field_saved' : 'field_save_failed', array(), array() );
	}

	public static function do_delete_field( array $req ) {
		if ( ! self::allowed( $req, 'delete_field' ) ) {
			return self::forbidden();
		}
		if ( '1' !== self::field( $req, 'field_confirm' ) ) {
			return array( 'field_delete_failed', array(), array() );
		}
		$deleted = LetterRip_Custom_Fields::delete_definition( self::field( $req, 'field_key' ) );
		return array( $deleted ? 'field_deleted' : 'field_delete_failed', array(), array() );
	}

	public static function do_add_subscriber( array $req ) {
		if ( ! self::allowed( $req, 'add_subscriber' ) ) {
			return self::forbidden();
		}
		$f = array();
		foreach ( array_keys( LetterRip_Subscriber_Form::fields() ) as $k ) {
			$f[ $k ] = self::field( $req, $k );
		}
		$f['email'] = LetterRip_Rules::normalize_email( $f['email'] );
		if ( '' === $f['email'] ) {
			return array( 'subscriber_invalid', array(), array( 'sub' => 'add' ) );
		}
		// A administrator who ticks the box vouches for consent. Otherwise the subscriber waits for the double opt-in.
		$status = ! empty( $req['consent'] ) ? LetterRip_Rules::STATUS_SUBSCRIBED : LetterRip_Rules::STATUS_PENDING;
		$values = $req['custom_fields'] ?? array();
		if ( ! LetterRip_Field_Validation::valid_values( $values, LetterRip_Custom_Fields::definitions() ) ) {
			return array( 'field_invalid', array(), array( 'sub' => 'add' ) );
		}
		$required = array_diff_key( LetterRip_Custom_Fields::required_fields(), array( 'email' => true ) );
		if ( ! LetterRip_Field_Validation::has_required_values( $f + $values, $required ) ) {
			return array( 'subscriber_required', array(), array( 'sub' => 'add' ) );
		}
		$values = array_filter( $values, static function ( $value ) { return '' !== sanitize_text_field( $value ); } );
		$id     = LetterRip_Custom_Fields::add_subscriber( $f, $values, $status, 'admin' );
		if ( $id > 0 ) {
			$fix = LetterRip_Rules::typo_fix( $f['email'] );
			$pending = LetterRip_Rules::STATUS_PENDING === $status;
			if ( '' === $fix ) {
				return array( $pending ? 'subscriber_added_pending' : 'subscriber_added', array(), array() );
			}
			return array( $pending ? 'subscriber_added_pending_typo' : 'subscriber_added_typo', array(), array( 'fix' => $fix ) );
		}
		// An insert can also lose a race to another request for the same address.
		$row = LetterRip_Subscribers::find_by_email( $f['email'] );
		if ( $row && $f['email'] === $row['email'] ) {
			$code = LetterRip_Custom_Fields::update_subscriber( (int) $row['id'], $f, $values, $row['email'], array(), true );
			if ( 'subscriber_saved' === $code ) {
				return array( 'subscriber_updated_existing', array(), array() );
			}
		} elseif ( $row ) {
			return array( 'subscriber_merged', array(), array( 'sub' => 'edit', 'id' => (int) $row['id'] ) );
		}
		return array( 'subscriber_save_failed', array(), array( 'sub' => 'add' ) );
	}

	/** Edit one subscriber. A failure goes back to the edit screen; a save goes back to the list. */
	public static function do_edit_subscriber( array $req ) {
		if ( ! self::allowed( $req, 'edit_subscriber' ) ) {
			return self::forbidden();
		}
		$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$f  = array();
		foreach ( array_keys( LetterRip_Subscriber_Form::fields() ) as $k ) {
			$f[ $k ] = self::field( $req, $k );
		}
		$values = $req['custom_fields'] ?? array();
		$required = array_diff_key( LetterRip_Custom_Fields::required_fields(), array( 'email' => true ) );
		if ( $id > 0 && is_array( $values ) && ! LetterRip_Field_Validation::has_required_values( $f + $values, $required ) ) {
			return array( 'subscriber_required', array(), array( 'sub' => 'edit', 'id' => $id ) );
		}
		$code = $id > 0 ? LetterRip_Custom_Fields::update_subscriber(
			$id,
			$f,
			$values,
			self::field( $req, 'field_email' ),
			isset( $req['field_inherited'] ) && is_array( $req['field_inherited'] ) ? $req['field_inherited'] : array()
		) : 'subscriber_missing';
		return array(
			$code,
			array(),
			0 === strpos( $code, 'subscriber_saved' ) || 'subscriber_missing' === $code ? array() : array(
				'sub' => 'edit',
				'id'  => $id,
			),
		);
	}

	/** Row action: stop mailing one subscriber. The row stays, so the address is not added again by an import. */
	public static function do_unsubscribe_subscriber( array $req ) {
		if ( ! self::allowed( $req, 'unsubscribe_subscriber' ) ) {
			return self::forbidden();
		}
		$id  = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$row = $id > 0 ? LetterRip_Subscribers::get( $id ) : null;
		if ( ! $row ) {
			return array( 'subscriber_missing', array(), array() );
		}
		if ( LetterRip_Rules::STATUS_UNSUBSCRIBED === $row['status'] ) {
			return array( 'subscriber_already_unsubscribed', array(), array() );
		}
		return array( LetterRip_Subscribers::set_status( $id, LetterRip_Rules::STATUS_UNSUBSCRIBED ) ? 'subscriber_unsub_done' : 'subscriber_save_failed', array(), array() );
	}

	/** Row action: mail the confirmation link to one pending or imported subscriber. */
	public static function do_confirm_subscriber( array $req ) {
		if ( ! self::allowed( $req, 'confirm_subscriber' ) ) {
			return self::forbidden();
		}
		$id  = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$row = $id > 0 ? LetterRip_Subscribers::get( $id ) : null;
		if ( ! $row ) {
			return array( 'subscriber_missing', array(), array() );
		}
		if ( ! LetterRip_Signup_Rules::needs_confirmation( $row['status'] ) ) {
			return array( 'confirm_sent', array( 0, 1, 0 ), array() );
		}
		return LetterRip_Confirm::send_mail( $row ) ? array( 'confirm_sent', array( 1, 0, 0 ), array() ) : array( self::mail_failure_code( 'confirm_failed' ), array(), array() );
	}

	/**
	 * Bulk action on the Subscribers list: mail the confirmation link to pending
	 * and imported subscribers, at most one batch per click.
	 */
	public static function do_send_confirmation( array $req ) {
		if ( ! LetterRip_Bulk::allowed( $req ) ) {
			return self::forbidden();
		}
		$ids = isset( $req['subscriber'] ) ? array_values( array_unique( array_filter( array_map( 'intval', (array) $req['subscriber'] ) ) ) ) : array();
		if ( ! $ids ) {
			return array( 'confirm_none', array(), array() );
		}
		$cap     = LetterRip_Rules::NEWSLETTER_BATCH_SIZE;
		$sent    = 0;
		$skipped = 0;
		$failed  = 0;
		foreach ( array_slice( $ids, 0, $cap ) as $id ) {
			$c = LetterRip_Subscribers::get( $id );
			if ( ! $c || ! LetterRip_Signup_Rules::needs_confirmation( $c['status'] ) ) {
				++$skipped;
			} elseif ( LetterRip_Confirm::send_mail( $c ) ) {
				++$sent;
			} else {
				++$failed;
			}
		}
		if ( $failed > 0 ) {
			return array( 'confirm_partial', array( $sent, $failed, $skipped ), array() );
		}
		return array( 'confirm_sent', array( $sent, $skipped, max( 0, count( $ids ) - $cap ) ), array() );
	}

	/**
	 * Bulk action on the Subscribers list: the administrator vouches for consent (a
	 * sign-in sheet, for one), so pending and imported subscribers become subscribed
	 * with no confirmation email. Unsubscribed and bounced are never changed.
	 */
	public static function do_mark_subscribed( array $req ) {
		if ( ! LetterRip_Bulk::allowed( $req ) ) {
			return self::forbidden();
		}
		$ids = isset( $req['subscriber'] ) ? array_values( array_unique( array_filter( array_map( 'intval', (array) $req['subscriber'] ) ) ) ) : array();
		if ( ! $ids ) {
			return array( 'confirm_none', array(), array() );
		}
		$done = LetterRip_Subscribers::mark_subscribed( $ids, 'admin-consent' );
		return array( 'subscribed_marked', array( $done, count( $ids ) - $done ), array() );
	}

	/** Import tab: addresses pasted from a bounce message are marked bounced. Unknown and unsubscribed addresses are left alone. */
	public static function do_mark_bounced_list( array $req ) {
		if ( ! self::allowed( $req, 'mark_bounced_list' ) ) {
			return self::forbidden();
		}
		$rows = LetterRip_Rules::parse_email_list( self::field( $req, 'emails' ) );
		if ( ! $rows ) {
			return array( 'bounce_list_empty', array(), array( 'sub' => 'bounced' ) );
		}
		$emails = array();
		foreach ( $rows as $r ) {
			$emails[] = $r['email'];
		}
		return array( 'bounce_list_done', LetterRip_Bounce::mark_emails( $emails, 'reported as bounced by an administrator' ), array() );
	}

	/** Templates tab: create (id 0) or update a saved template. */
	public static function do_save_template( array $req ) {
		if ( ! self::allowed( $req, 'save_template' ) ) {
			return self::forbidden();
		}
		$id    = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$saved = LetterRip_Templates::custom_save( $id, self::field( $req, 'name' ), self::field( $req, 'subject' ), self::field( $req, 'body' ) );
		if ( $saved > 0 ) {
			return array(
				'tpl_saved',
				array(),
				array(
					'tpl' => 'edit',
					'id'  => $saved,
				),
			);
		}
		if ( -1 === $saved ) {
			return array( 'tpl_limit', array(), array() );
		}
		return array(
			$id && ! LetterRip_Templates::custom_get( $id ) ? 'tpl_missing' : 'tpl_name_missing',
			array(),
			$id && LetterRip_Templates::custom_get( $id ) ? array(
				'tpl' => 'edit',
				'id'  => $id,
			) : ( $id ? array() : array( 'tpl' => 'edit' ) ),
		);
	}

	public static function do_delete_template( array $req ) {
		if ( ! self::allowed( $req, 'delete_template' ) ) {
			return self::forbidden();
		}
		$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
		return array( $id && LetterRip_Templates::custom_delete( $id ) ? 'tpl_deleted' : 'tpl_missing', array(), array() );
	}

	/** Templates tab: copy a saved newsletter's subject and body into a new template. */
	public static function do_template_from_newsletter( array $req ) {
		if ( ! self::allowed( $req, 'template_from_newsletter' ) ) {
			return self::forbidden();
		}
		$nl = isset( $req['newsletter'] ) ? LetterRip_Store::get( (int) $req['newsletter'] ) : null;
		if ( ! $nl || ! empty( $nl['trashed'] ) ) {
			return array( 'nl_missing', array(), array() );
		}
		$name = '' !== trim( self::field( $req, 'name' ) ) ? self::field( $req, 'name' ) : $nl['subject'];
		$id   = LetterRip_Templates::custom_save( 0, $name, $nl['subject'], $nl['body'] );
		if ( $id > 0 ) {
			return array(
				'tpl_from_newsletter',
				array(),
				array(
					'tpl' => 'edit',
					'id'  => $id,
				),
			);
		}
		return array( -1 === $id ? 'tpl_limit' : 'tpl_name_missing', array(), array() );
	}

	/** Merge the two contacts from the compare screen. */
	public static function do_merge_subscribers( array $req ) {
		if ( ! self::allowed( $req, 'merge_subscribers' ) ) {
			return self::forbidden();
		}
		list( $code, $kept ) = LetterRip_Merge::from_form( $req );
		return array(
			$code,
			array(),
			$kept ? array(
				'sub' => 'edit',
				'id'  => $kept,
			) : array(),
		);
	}

	public static function do_undo_merge( array $req ) {
		if ( ! self::allowed( $req, 'undo_merge' ) ) {
			return self::forbidden();
		}
		return array(
			LetterRip_Merge::undo( isset( $req['merge'] ) ? (int) $req['merge'] : 0 ),
			array(),
			array(
				'sub' => 'edit',
				'id'  => isset( $req['id'] ) ? (int) $req['id'] : 0,
			),
		);
	}

	public static function do_delete_subscriber( array $req ) {
		if ( ! self::allowed( $req, 'delete_subscriber' ) ) {
			return self::forbidden();
		}
		$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
		if ( $id < 1 || ! LetterRip_Subscribers::get( $id ) ) {
			return array( 'subscriber_missing', array(), array() );
		}
		return array( LetterRip_Subscribers::delete( $id ) ? 'subscriber_deleted' : 'subscriber_missing', array(), array() );
	}

	public static function do_import_csv( array $req, $csv = '' ) {
		if ( ! self::allowed( $req, 'import_csv' ) ) {
			return self::forbidden();
		}
		list( $code, $counts ) = LetterRip_Import::csv( $csv, ! empty( $req['consent'] ) );
		return array( $code, $counts, array() );
	}

	/** @param string $text Pasted text plus any uploaded .txt file, joined by the caller. */
	public static function do_import_text( array $req, $text = '' ) {
		if ( ! self::allowed( $req, 'import_text' ) ) {
			return self::forbidden();
		}
		list( $code, $counts ) = LetterRip_Import::text( $text, ! empty( $req['consent'] ) );
		return array( $code, $counts, array() );
	}

	public static function do_save( array $req ) {
		if ( ! self::allowed( $req, 'save' ) ) {
			return self::forbidden();
		}
		$id     = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$body   = self::field( $req, 'body' );
		$blocks = null;
		$failed = false;
		if ( array_key_exists( 'blocks', $req ) ) {
			$old    = $id ? LetterRip_Store::get( $id ) : null;
			$list   = LetterRip_Blocks::clean( self::field( $req, 'blocks' ) );
			$body   = LetterRip_Blocks::render( $list, LetterRip_Blocks::decode( $old['blocks'] ?? '' ), $failed );
			$blocks = wp_json_encode( $list );
		}
		$saved = LetterRip_Store::save(
			$id,
			self::field( $req, 'subject' ),
			$body,
			self::field( $req, 'template' ),
			self::field( $req, 'target_tag' ),
			self::field( $req, 'exclude_tag' ),
			array_key_exists( 'email_layout', $req ) ? self::field( $req, 'email_layout' ) : LetterRip_Email_Layout::DEFAULT_LAYOUT,
			array_key_exists( 'footer_html', $req ) ? self::field( $req, 'footer_html' ) : null,
			$blocks
		);
		if ( $saved ) {
			if ( array_key_exists( 'web_edition_field', $req ) ) {
				LetterRip_Editions::want( $saved, ! empty( $req['web_edition'] ) );
			}
			return array(
				$failed ? 'nl_saved_feed' : 'nl_saved',
				array(),
				array(
					'nl' => 'edit',
					'id' => $saved,
				),
			);
		}
		$row = $id ? LetterRip_Store::get( $id ) : null;
		return array(
			$row && 'draft' !== $row['status'] ? 'nl_locked' : 'nl_save_failed',
			array(),
			$id ? array(
				'nl' => 'edit',
				'id' => $id,
			) : array( 'nl' => 'edit' ),
		);
	}

	/** Publish an issue that was already sent as a page on the web. */
	public static function do_publish_web( array $req ) {
		if ( ! self::allowed( $req, 'publish_web' ) ) {
			return self::forbidden();
		}
		$id    = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$row   = $id ? LetterRip_Store::get( $id ) : null;
		$extra = array(
			'nl' => 'preview',
			'id' => $id,
		);
		if ( ! $row || ! empty( $row['trashed'] ) ) {
			return array( 'nl_missing', array(), array() );
		}
		if ( ! in_array( $row['status'], array( 'sent', 'partial' ), true ) ) {
			return array( 'nl_web_failed', array(), $extra );
		}
		return array( LetterRip_Editions::publish( $id ) ? 'nl_web_published' : 'nl_web_failed', array(), $extra );
	}

	/** Save a correction to the web page of a sent issue. Nothing is mailed. */
	public static function do_correct_edition( array $req ) {
		if ( ! self::allowed( $req, 'correct_edition' ) ) {
			return self::forbidden();
		}
		$id    = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$extra = array(
			'nl' => 'edit',
			'id' => $id,
		);
		$done  = LetterRip_Editions::correct( $id, sanitize_text_field( $req['title'] ?? '' ), (string) ( $req['body'] ?? '' ) );
		return array( $done ? 'nl_web_corrected' : 'nl_web_failed', array(), $extra );
	}

	/** A newsletter draft from one published post: its title, its excerpt, and a Read more link. */
	public static function do_draft_from_post( array $req ) {
		if ( ! self::allowed( $req, 'draft_from_post' ) || ! current_user_can( 'edit_posts' ) ) {
			return self::forbidden();
		}
		$id = LetterRip_Content::draft_from_post( isset( $req['post'] ) ? (int) $req['post'] : 0 );
		if ( $id > 0 ) {
			return array(
				'nl_saved',
				array(),
				array(
					'nl' => 'edit',
					'id' => $id,
				),
			);
		}
		return array( 'nl_draft_post_failed', array(), array() );
	}

	/** Take a published edition off the web. */
	public static function do_remove_web( array $req ) {
		if ( ! self::allowed( $req, 'remove_web' ) ) {
			return self::forbidden();
		}
		$id    = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$row   = $id ? LetterRip_Store::get( $id ) : null;
		$extra = array(
			'nl' => 'preview',
			'id' => $id,
		);
		if ( ! $row ) {
			return array( 'nl_missing', array(), array() );
		}
		return array( LetterRip_Editions::unpublish( $id ) ? 'nl_web_removed' : 'nl_web_failed', array(), $extra );
	}

	public static function do_restore( array $req ) {
		if ( ! self::allowed( $req, 'restore' ) ) {
			return self::forbidden();
		}
		$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
		return array( $id && LetterRip_Store::restore( $id ) ? 'nl_restored' : 'nl_missing', array(), array() );
	}

	/** Put an earlier version of a draft back. */
	public static function do_restore_revision( array $req ) {
		if ( ! self::allowed( $req, 'restore_revision' ) ) {
			return self::forbidden();
		}
		$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
		return array(
			LetterRip_Revisions::restore( $id, isset( $req['rev'] ) ? (int) $req['rev'] : 0 ) ? 'nl_version_restored' : 'nl_version_failed',
			array(),
			array(
				'nl' => 'edit',
				'id' => $id,
			),
		);
	}

	public static function do_trash( array $req ) {
		if ( ! self::allowed( $req, 'trash' ) ) {
			return self::forbidden();
		}
		$id  = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$row = $id ? LetterRip_Store::get( $id ) : null;
		if ( ! $row ) {
			return array( 'nl_missing', array(), array() );
		}
		if ( 'scheduled' === $row['status'] ) {
			return array( 'nl_is_scheduled', array(), array() );
		}
		if ( 'sending' === $row['status'] ) {
			return array( 'nl_locked', array(), array() );
		}
		return array( LetterRip_Store::trash( $id ) ? 'nl_trashed' : 'nl_missing', array(), array() );
	}

	/** Newsletters: put a reopened draft back to the newsletter that was sent. */
	public static function do_restore_sent( array $req ) {
		if ( ! self::allowed( $req, 'restore_sent' ) ) {
			return self::forbidden();
		}
		$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
		return array( $id && LetterRip_Store::restore_sent( $id ) ? 'nl_restored_sent' : 'nl_restore_sent_failed', array(), array() );
	}

	/** Copy a newsletter and open the copy in the editor. */
	public static function do_duplicate( array $req ) {
		if ( ! self::allowed( $req, 'duplicate' ) ) {
			return self::forbidden();
		}
		$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$copy = $id ? LetterRip_Store::duplicate( $id ) : 0;
		if ( ! $copy ) {
			return array( 'nl_missing', array(), array() );
		}
		return array(
			'nl_duplicated',
			array(),
			array(
				'nl' => 'edit',
				'id' => $copy,
			),
		);
	}

	public static function do_send( array $req ) {
		if ( ! self::allowed( $req, 'send' ) ) {
			return self::forbidden();
		}
		$id  = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$row = $id ? LetterRip_Store::get( $id ) : null;
		if ( ! $row || ! empty( $row['trashed'] ) ) {
			return array( 'nl_missing', array(), array() );
		}
		if ( 'scheduled' === $row['status'] ) {
			return array(
				'nl_is_scheduled',
				array(),
				array(
					'nl' => 'preview',
					'id' => $id,
				),
			);
		}
		if ( 'draft' === $row['status'] && empty( $row['previewed_at'] ) ) {
			return array(
				'nl_not_previewed',
				array(),
				array(
					'nl' => 'preview',
					'id' => $id,
				),
			);
		}
		if ( 'draft' === $row['status'] && LetterRip_Presend::blocks( LetterRip_Presend::check( $row ) ) ) {
			return array(
				'nl_check_failed',
				array(),
				array(
					'nl' => 'preview',
					'id' => $id,
				),
			);
		}
		list( $code, $sent, $total ) = LetterRip_Batch::run( $id );
		return array(
			$code,
			array( $sent, $total ),
			array(
				'nl' => 'preview',
				'id' => $id,
			),
		);
	}

	public static function do_send_state( array $req ) {
		if ( ! self::allowed( $req, 'send_state' ) ) {
			return self::forbidden();
		}
		$id   = absint( self::field( $req, 'id' ) );
		$row  = LetterRip_Store::get( $id );
		$back = array(
			'nl' => 'preview',
			'id' => $id,
		);
		if ( ! $row || 'sending' !== $row['status'] ) {
			return array( 'nl_locked', array(), $back );
		}
		$pause = 'pause' === self::field( $req, 'state' );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Persist the pause without blocking a current relay call.
		$updated = $wpdb->update(
			LetterRip_Store::table(),
			array( 'paused' => (int) $pause ),
			array(
				'id'     => $id,
				'status' => 'sending',
			)
		);
		if ( false === $updated ) {
			return array( 'nl_progress_error', array(), $back );
		}
		if ( $pause ) {
			LetterRip_Batch::clear_resume( $id );
			return array( 'nl_paused', array(), $back );
		}
		$when   = LetterRip_Schedule::from_mysql( $row['retry_at'] );
		$queued = LetterRip_Batch::schedule_resume( $id, $when );
		return array( $queued ? 'nl_resumed' : 'nl_resume_failed', array(), $back );
	}

	/** Preview screen: schedule a previewed draft for a date and time in the site time zone. */
	public static function do_schedule( array $req ) {
		if ( ! self::allowed( $req, 'schedule' ) ) {
			return self::forbidden();
		}
		$id  = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$row = $id ? LetterRip_Store::get( $id ) : null;
		if ( $row && 'draft' === $row['status'] && LetterRip_Presend::blocks( LetterRip_Presend::check( $row ) ) ) {
			return array(
				'nl_check_failed',
				array(),
				array(
					'nl' => 'preview',
					'id' => $id,
				),
			);
		}
		return array(
			$id ? LetterRip_Schedule::schedule( $id, self::field( $req, 'send_at' ), self::field( $req, 'occurrence' ) ) : 'nl_missing',
			array(),
			$id ? array(
				'nl' => 'preview',
				'id' => $id,
			) : array(),
		);
	}

	/** Preview screen: return a scheduled newsletter to draft. */
	public static function do_cancel_schedule( array $req ) {
		if ( ! self::allowed( $req, 'cancel_schedule' ) ) {
			return self::forbidden();
		}
		$id = isset( $req['id'] ) ? (int) $req['id'] : 0;
		return array(
			$id ? LetterRip_Schedule::cancel( $id ) : 'nl_missing',
			array(),
			$id ? array(
				'nl' => 'preview',
				'id' => $id,
			) : array(),
		);
	}

	/** Settings tab: look up SPF, DMARC, and DKIM for the From domain. Sends no mail. */
	public static function do_check_sender_id( array $req ) {
		return LetterRip_Sender_Id::do_check( $req );
	}

	private static function mail_failure_code( $fallback ) {
		return LetterRip_Sender::deferred() ? 'mail_hour_cap' : $fallback;
	}

	/**
	 * A test message from the Settings tab, to any address, with built-in sample
	 * text. Needs no saved newsletter, so mail can be checked before one exists.
	 */
	public static function do_test_message( array $req ) {
		if ( ! self::allowed( $req, 'test_message' ) ) {
			return self::forbidden();
		}
		$to = LetterRip_Rules::normalize_email( self::field( $req, 'to' ) );
		if ( '' === $to ) {
			return array( 'test_message_invalid', array(), array() );
		}
		$sample = array(
			'subject'      => LetterRip_Branding::ryochess_active() ? __( 'Newsletter test message', 'letterrip' ) : __( 'Test message from LetterRip', 'letterrip' ),
			'body'         => '<p>' . esc_html__( 'This is a test message. If it arrived, mail from this site works.', 'letterrip' ) . '</p>',
			'email_layout' => LetterRip_Email_Layout::DEFAULT_LAYOUT,
		);
		$ok     = LetterRip_Sender::send_test( $sample, $to );
		return array( $ok ? 'test_message_sent' : self::mail_failure_code( 'test_failed' ), array(), array() );
	}

	/** Preview screen: the test message goes to a typed address instead of the signed-in user. */
	public static function do_test_send_to( array $req ) {
		if ( ! self::allowed( $req, 'test_send_to' ) ) {
			return self::forbidden();
		}
		$id  = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$row = $id ? LetterRip_Store::get( $id ) : null;
		if ( ! $row ) {
			return array( 'nl_missing', array(), array() );
		}
		$to = LetterRip_Rules::normalize_email( self::field( $req, 'to' ) );
		if ( '' === $to ) {
			return array(
				'test_to_invalid',
				array(),
				array(
					'nl' => 'preview',
					'id' => $id,
				),
			);
		}
		return array(
			LetterRip_Sender::send_test( $row, $to ) ? 'test_sent_to' : self::mail_failure_code( 'test_failed' ),
			array(),
			array(
				'nl' => 'preview',
				'id' => $id,
			),
		);
	}

	/**
	 * A sent newsletter's screen: send it to one address. A new address is added as
	 * pending, so the unsubscribe link works and later newsletters skip it.
	 */
	public static function do_send_one( array $req ) {
		if ( ! self::allowed( $req, 'send_one' ) ) {
			return self::forbidden();
		}
		$id  = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$row = $id ? LetterRip_Store::get( $id ) : null;
		if ( ! $row || ! empty( $row['trashed'] ) || ! in_array( $row['status'], array( 'sent', 'partial' ), true ) ) {
			return array( 'nl_missing', array(), array() );
		}
		$back  = array(
			'nl' => 'view',
			'id' => $id,
		);
		$email = LetterRip_Rules::normalize_email( self::field( $req, 'to' ) );
		if ( '' === $email ) {
			return array( 'send_one_invalid', array(), $back );
		}
		$subscriber = LetterRip_Subscribers::find_by_email( $email );
		$added      = false;
		if ( ! $subscriber ) {
			$added      = LetterRip_Subscribers::add( array( 'email' => $email ), LetterRip_Rules::STATUS_PENDING, 'admin' ) > 0;
			$subscriber = LetterRip_Subscribers::find_by_email( $email );
		}
		if ( ! $subscriber ) {
			return array( 'send_one_failed', array(), $back );
		}
		// A merged address resolves to the contact that absorbed it. Don't mail a different address.
		if ( $email !== $subscriber['email'] ) {
			return array( 'send_one_merged', array(), $back );
		}
		if ( ! LetterRip_Bounce::can_mark( $subscriber['status'] ) ) {
			return array( 'send_one_blocked', array(), $back );
		}
		if ( ! LetterRip_Sender::send( $row, $subscriber ) ) {
			return array( self::mail_failure_code( 'send_one_failed' ), array(), $back );
		}
		// Keeps the automatic latest-issue email from sending this one again when they subscribe.
		LetterRip_Events::record( 'latest_issue', (int) $subscriber['id'], $id );
		return array( $added ? 'send_one_added' : 'send_one_sent', array(), $back );
	}

	/** Newsletters list row action: save the newsletter's subject and text as a template, then open it. */
	public static function do_save_as_template( array $req ) {
		if ( ! self::allowed( $req, 'save_as_template' ) ) {
			return self::forbidden();
		}
		$nl = isset( $req['id'] ) ? LetterRip_Store::get( (int) $req['id'] ) : null;
		if ( ! $nl || ! empty( $nl['trashed'] ) ) {
			return array( 'nl_missing', array(), array() );
		}
		$id = LetterRip_Templates::custom_save( 0, $nl['subject'], $nl['subject'], $nl['body'] );
		if ( $id > 0 ) {
			return array(
				'tpl_from_row',
				array(),
				array(
					'tpl' => 'edit',
					'id'  => $id,
				),
			);
		}
		return array( -1 === $id ? 'tpl_limit' : 'tpl_name_missing', array(), array() );
	}

	public static function do_test_send( array $req ) {
		if ( ! self::allowed( $req, 'test_send' ) ) {
			return self::forbidden();
		}
		$id   = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$row  = $id ? LetterRip_Store::get( $id ) : null;
		$user = wp_get_current_user();
		if ( ! $row || ! $user->exists() ) {
			return array( 'nl_missing', array(), array() );
		}
		$ok = LetterRip_Sender::send_test( $row, $user->user_email );
		return array(
			$ok ? 'test_sent' : self::mail_failure_code( 'test_failed' ),
			array(),
			array(
				'nl' => 'preview',
				'id' => $id,
			),
		);
	}
}
