<?php
/**
 * Saved newsletters list table, styled like the Tournaments list: search,
 * status views (All, Draft, Scheduled, Sending, Sent), row actions Edit, Open,
 * Duplicate, Send, Trash. Loaded only on the Newsletters screen.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_List_Table extends \WP_List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'newsletter',
				'plural'   => 'newsletters',
				'ajax'     => false,
			)
		);
	}

	public function get_columns() {
		return array(
			'subject'  => __( 'Subject', 'letterrip' ),
			'status'   => __( 'Status', 'letterrip' ),
			'audience' => __( 'Send to', 'letterrip' ),
			'sent'     => __( 'Sent', 'letterrip' ),
			'failed'   => __( 'Failed', 'letterrip' ),
			'date'     => __( 'Date', 'letterrip' ),
		);
	}

	protected function get_views() {
		$counts  = LetterRip_Store::count_by_status();
		$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter, no change is made.
		$base    = admin_url( 'admin.php?page=' . LetterRip_Admin::PAGE . '&tab=newsletters' );
		$views   = array( 'all' => sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( $base ), '' === $current ? ' class="current" aria-current="page"' : '', esc_html__( 'All', 'letterrip' ), array_sum( $counts ) ) );
		foreach ( $counts as $status => $n ) {
			$views[ $status ] = sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( add_query_arg( 'status', $status, $base ) ), $current === $status ? ' class="current" aria-current="page"' : '', esc_html( LetterRip_Store::status_label( $status ) ), $n );
		}
		$trashed = LetterRip_Store::count_trashed();
		if ( $trashed > 0 ) {
			$views['trash'] = sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( add_query_arg( 'status', 'trash', $base ) ), 'trash' === $current ? ' class="current" aria-current="page"' : '', esc_html__( 'Trash', 'letterrip' ), $trashed );
		}
		return $views;
	}

	public function prepare_items() {
		$per                   = 20;
		$paged                 = max( 1, $this->get_pagenum() );
		$status                = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter, no change is made.
		$result                = LetterRip_Store::query(
			array(
				'status'   => 'trash' === $status ? '' : $status,
				'trashed'  => 'trash' === $status,
			'search'     => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'per_page'   => $per,
			'offset'     => ( $paged - 1 ) * $per,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'subject' );
		$this->items           = $result['rows'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per,
			)
		);
	}

	public function no_items() {
		esc_html_e( 'No newsletters yet.', 'letterrip' );
	}

	public function column_subject( $item ) {
		$id   = (int) $item['id'];
		$page = LetterRip_Admin::PAGE;
		$link = function ( $action ) use ( $id ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=letterrip_newsletter_' . $action . '&id=' . $id ), LetterRip_Actions::nonce_name( $action ) );
		};
		// The nl_ prefix keeps WordPress and other plugins from styling these by class name (core floats .preview right).
		$actions = array();
		if ( ! empty( $item['trashed'] ) ) {
			$actions['restore'] = sprintf( '<a href="%s">%s</a>', esc_url( $link( 'restore' ) ), esc_html__( 'Restore', 'letterrip' ) );
			return '<strong>' . esc_html( $item['subject'] ) . '</strong>' . $this->row_actions( $actions );
		}
		if ( 'draft' === $item['status'] ) {
			$actions['nl_edit'] = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( "admin.php?page={$page}&tab=newsletters&nl=edit&id={$id}" ) ), esc_html__( 'Edit', 'letterrip' ) );
		}
		$actions['nl_preview']       = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( "admin.php?page={$page}&tab=newsletters&nl=view&id={$id}" ) ), esc_html__( 'Open', 'letterrip' ) );
		if ( in_array( $item['status'], array( 'sent', 'partial' ), true ) ) {
			$actions['nl_send_one'] = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( "admin.php?page={$page}&tab=newsletters&nl=view&id={$id}#letterrip-send-one" ) ), esc_html__( 'Send to one person', 'letterrip' ) );
		}
		$actions['save_as_template'] = sprintf( '<a href="%s">%s</a>', esc_url( $link( 'save_as_template' ) ), esc_html__( 'Save as template', 'letterrip' ) );
		$actions['nl_duplicate']     = sprintf( '<a href="%s">%s</a>', esc_url( $link( 'duplicate' ) ), esc_html__( 'Duplicate', 'letterrip' ) );
		if ( 'draft' === $item['status'] && LetterRip_Events::report( $id )['sent'] ) {
			$actions['nl_restore_sent'] = sprintf( '<a href="%s" data-letterrip-confirm="%s">%s</a>', esc_url( $link( 'restore_sent' ) ), esc_attr__( 'Restore this newsletter as sent? Changes made since it was reopened are replaced by the text that was sent.', 'letterrip' ), esc_html__( 'Restore as sent', 'letterrip' ) );
		}
		if ( in_array( $item['status'], array( 'draft', 'sending' ), true ) ) {
			$actions['nl_send'] = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( "admin.php?page={$page}&tab=newsletters&nl=preview&id={$id}" ) ), 'sending' === $item['status'] ? esc_html__( 'Continue sending', 'letterrip' ) : esc_html__( 'Send', 'letterrip' ) );
		}
		if ( 'scheduled' === $item['status'] ) {
			$actions['nl_schedule'] = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( "admin.php?page={$page}&tab=newsletters&nl=preview&id={$id}" ) ), esc_html__( 'Schedule', 'letterrip' ) );
		}
		if ( ! in_array( $item['status'], array( 'sending', 'scheduled' ), true ) ) {
			$actions['trash'] = sprintf( '<a href="%s">%s</a>', esc_url( $link( 'trash' ) ), esc_html__( 'Trash', 'letterrip' ) );
		}
		return '<strong>' . esc_html( $item['subject'] ) . '</strong>' . $this->row_actions( $actions );
	}

	public function column_default( $item, $column ) {
		switch ( $column ) {
			case 'status':
				return esc_html( LetterRip_Store::status_label( $item['status'] ) );
			case 'audience':
				return '' === (string) $item['target_tag'] ? esc_html__( 'All subscribers', 'letterrip' ) : esc_html( sprintf( /* translators: %s: tag */ __( 'Tag: %s', 'letterrip' ), $item['target_tag'] ) );
			case 'sent':
				return in_array( $item['status'], array( 'draft', 'scheduled' ), true ) ? '&mdash;' : esc_html( (int) $item['sent_count'] . ' / ' . (int) $item['recipient_count'] );
			case 'failed':
				return in_array( $item['status'], array( 'sent', 'partial', 'failed' ), true ) ? esc_html( (string) (int) $item['failed_count'] ) : '&mdash;';
			case 'date':
				if ( 'scheduled' === $item['status'] && ! empty( $item['send_at'] ) ) {
					return esc_html( LetterRip_Schedule::label( $item['send_at'] ) );
				}
				$when = $item['sent_at'] ? $item['sent_at'] : $item['updated_at'];
				return $when ? esc_html( get_date_from_gmt( $when, 'Y-m-d' ) ) : '&mdash;';
		}
		return '';
	}
}
