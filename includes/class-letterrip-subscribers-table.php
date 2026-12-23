<?php
/**
 * Subscribers list table: search, status views, per-row Edit, Send confirmation, Unsubscribe, and Delete. Loaded only on the
 * Subscribers screen, after wp-admin's class-wp-list-table.php.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Subscribers_Table extends \WP_List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'subscriber',
				'plural'   => 'subscribers',
				'ajax'     => false,
			)
		);
	}

	public function get_columns() {
		return array(
			'cb'      => '<input type="checkbox">',
			'email'   => __( 'Email', 'letterrip' ),
			'name'    => __( 'Name', 'letterrip' ),
			'status'  => __( 'Status', 'letterrip' ),
			'tags'    => __( 'Tags', 'letterrip' ),
			'consent' => __( 'Consent', 'letterrip' ),
			'added'   => __( 'Added', 'letterrip' ),
		);
	}

	/** Bulk action slug to confirmation text, for steps that cannot be undone. */
	public static function bulk_confirmations() {
		return array(
			'mark_subscribed' => __( 'Subscribe the selected subscribers with no confirmation email? Use this only for people who asked to receive the newsletter.', 'letterrip' ),
			'unsubscribe'     => __( 'Unsubscribe the selected subscribers? Only the subscribers themselves can subscribe again.', 'letterrip' ),
			'mark_bounced'    => __( 'Mark the selected subscribers as bounced? Bounced addresses are never mailed.', 'letterrip' ),
			'delete'          => __( 'Delete the selected subscribers? This cannot be undone.', 'letterrip' ),
		);
	}

	protected function get_bulk_actions() {
		return array(
			'send_confirmation' => __( 'Send confirmation', 'letterrip' ),
			'mark_subscribed'   => __( 'Subscribe (consent given)', 'letterrip' ),
			'mark_pending'      => __( 'Mark as pending', 'letterrip' ),
			'unsubscribe'       => __( 'Unsubscribe', 'letterrip' ),
			'mark_bounced'      => __( 'Mark as bounced', 'letterrip' ),
			'add_tag'           => __( 'Add tag', 'letterrip' ),
			'remove_tag'        => __( 'Remove tag', 'letterrip' ),
			'merge'             => __( 'Merge', 'letterrip' ),
			'export_selected'   => __( 'Export selected as CSV', 'letterrip' ),
			'delete'            => __( 'Delete', 'letterrip' ),
		);
	}

	/** The tag that Add tag and Remove tag use. It posts with the list, so it sits beside the bulk action menu. */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$cur = $this->current_tag();
		echo '<div class="alignleft actions"><label class="screen-reader-text" for="letterrip-filter-tag">' . esc_html__( 'Filter by tag', 'letterrip' ) . '</label><select name="tag" id="letterrip-filter-tag"><option value="">' . esc_html__( 'All tags', 'letterrip' ) . '</option>';
		foreach ( LetterRip_Subscribers::tag_counts() as $tag => $n ) {
			echo '<option value="' . esc_attr( $tag ) . '"' . selected( strtolower( $cur ), strtolower( $tag ), false ) . '>' . esc_html( sprintf( /* translators: 1: tag, 2: subscribers */ __( '%1$s (%2$d)', 'letterrip' ), $tag, $n['all'] ) ) . '</option>';
		}
		echo '</select><input type="submit" class="button" value="' . esc_attr__( 'Filter', 'letterrip' ) . '"></div>';
		echo '<div class="alignleft actions"><label class="screen-reader-text" for="letterrip-bulk-tag">' . esc_html__( 'Tag for Add tag and Remove tag', 'letterrip' ) . '</label>';
		echo '<input type="text" id="letterrip-bulk-tag" name="bulk_tag" maxlength="80" list="letterrip-bulk-tags" placeholder="' . esc_attr__( 'Tag for Add tag and Remove tag', 'letterrip' ) . '"><datalist id="letterrip-bulk-tags">';
		foreach ( array_keys( LetterRip_Subscribers::tag_counts() ) as $tag ) {
			echo '<option value="' . esc_attr( $tag ) . '">';
		}
		echo '</datalist></div>';
	}

	/** The tag in the filter, from the request. */
	protected function current_tag() {
		return isset( $_GET['tag'] ) ? LetterRip_Rules::clean_tag( sanitize_text_field( wp_unslash( $_GET['tag'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter, no change is made.
	}

	public function column_cb( $item ) {
		return '<input type="checkbox" id="rn-cb-' . (int) $item['id'] . '" name="subscriber[]" value="' . (int) $item['id'] . '"><label class="screen-reader-text" for="rn-cb-' . (int) $item['id'] . '">' . esc_html( sprintf( /* translators: %s: subscriber email address */ __( 'Select %s', 'letterrip' ), $item['email'] ) ) . '</label>';
	}

	protected function get_sortable_columns() {
		return array(
			'email'  => array( 'email', false ),
			'status' => array( 'status', false ),
			'added'  => array( 'created_at', true ),
		);
	}

	protected function get_views() {
		$counts  = LetterRip_Subscribers::count_by_status();
		$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter, no change is made.
		$base    = admin_url( 'admin.php?page=' . LetterRip_Admin::PAGE . '&tab=subscribers' );
		if ( '' !== $this->current_tag() ) {
			$base = add_query_arg( 'tag', rawurlencode( $this->current_tag() ), $base );
		}
		$views = array( 'all' => sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( $base ), '' === $current ? ' class="current" aria-current="page"' : '', esc_html__( 'All', 'letterrip' ), array_sum( $counts ) ) );
		foreach ( $counts as $status => $n ) {
			$views[ $status ] = sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( add_query_arg( 'status', $status, $base ) ), $current === $status ? ' class="current" aria-current="page"' : '', esc_html( LetterRip_Rules::subscriber_status_label( $status ) ), $n );
		}
		return $views;
	}

	public function prepare_items() {
		$per                   = 20;
		$paged                 = max( 1, $this->get_pagenum() );
		$result                = LetterRip_Subscribers::query(
			array(
				'status' => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter, no change is made.
			'tag'        => $this->current_tag(),
			'search'     => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'orderby'    => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'order'      => isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'per_page'   => $per,
			'offset'     => ( $paged - 1 ) * $per,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'email' );
		$this->items           = $result['rows'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per,
			)
		);
	}

	public function no_items() {
		echo esc_html( '' !== $this->current_tag() || ! empty( $_GET['s'] ) ? __( 'No subscribers match.', 'letterrip' ) : __( 'No subscribers yet.', 'letterrip' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter, no change is made.
	}

	public function column_email( $item ) {
		$id   = (int) $item['id'];
		$link = function ( $action ) use ( $id ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=letterrip_newsletter_' . $action . '&id=' . $id ), LetterRip_Actions::nonce_name( $action ) );
		};
		$row  = array(
			'edit' => sprintf(
				'<a href="%s">%s</a>',
				esc_url(
					LetterRip_Admin::url(
						array(
							'tab' => 'subscribers',
							'sub' => 'edit',
							'id'  => $id,
						)
					)
				),
				esc_html__( 'Edit', 'letterrip' )
			),
		);
		if ( LetterRip_Signup_Rules::needs_confirmation( $item['status'] ) ) {
			$row['confirm'] = sprintf( '<a href="%s">%s</a>', esc_url( $link( 'confirm_subscriber' ) ), esc_html__( 'Send confirmation', 'letterrip' ) );
		}
		if ( LetterRip_Rules::STATUS_UNSUBSCRIBED !== $item['status'] ) {
			$row['unsubscribe'] = sprintf( '<a href="%s" data-letterrip-confirm="%s">%s</a>', esc_url( $link( 'unsubscribe_subscriber' ) ), esc_attr__( 'Unsubscribe this subscriber? No newsletters will be sent to this address.', 'letterrip' ), esc_html__( 'Unsubscribe', 'letterrip' ) );
		}
		$row['delete'] = sprintf( '<a href="%s" data-letterrip-confirm="%s">%s</a>', esc_url( $link( 'delete_subscriber' ) ), esc_attr__( 'Delete this subscriber? This cannot be undone.', 'letterrip' ), esc_html__( 'Delete', 'letterrip' ) );
		return '<strong>' . esc_html( $item['email'] ) . '</strong>' . $this->row_actions( $row );
	}

	public function column_default( $item, $column ) {
		switch ( $column ) {
			case 'name':
				return esc_html( trim( $item['first_name'] . ' ' . $item['last_name'] ) );
			case 'status':
				return esc_html( LetterRip_Rules::subscriber_status_label( $item['status'] ) );
			case 'tags':
				$links = array();
				foreach ( LetterRip_Rules::tag_list( $item['tags'] ) as $tag ) {
					/* translators: %s: tag */
					$links[] = sprintf(
						'<a href="%s" aria-label="%s">%s</a>',
						esc_url(
							LetterRip_Admin::url(
								array(
									'tab' => 'subscribers',
									'tag' => $tag,
								)
							)
						),
						/* translators: %s: subscriber tag. */
						esc_attr( sprintf( __( 'Show subscribers with the tag %s', 'letterrip' ), $tag ) ),
						esc_html( $tag )
					);
				}
				return implode( ', ', $links );
			case 'consent':
				return $item['consent_at'] ? esc_html( get_date_from_gmt( $item['consent_at'], 'Y-m-d' ) . ( $item['consent_source'] ? ' (' . $item['consent_source'] . ')' : '' ) ) : '&mdash;';
			case 'added':
				return $item['created_at'] ? esc_html( get_date_from_gmt( $item['created_at'], 'Y-m-d' ) ) : '&mdash;';
		}
		return '';
	}
}
