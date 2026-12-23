<?php
/**
 * The Subscribers tab: list, add, bounced, CSV, and editor. Output only; every button posts to an admin-post route in LetterRip_Admin.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Screen_Subscribers {

	public static function subscribers() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once __DIR__ . '/class-letterrip-subscribers-table.php';
		LetterRip_Subscriber_Form::enqueue();
		$edit = isset( $_GET['sub'] ) && 'edit' === $_GET['sub'] ? ( isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0 ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a screen choice, no change is made.
		if ( $edit ) {
			self::subscriber_editor( $edit );
			return;
		}
		$sub = isset( $_GET['sub'] ) ? sanitize_key( wp_unslash( $_GET['sub'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a screen choice, no change is made.
		self::subtabs( $sub );
		if ( 'merge' === $sub ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only comparison.
			$with = isset( $_GET['with'] ) && is_string( $_GET['with'] ) ? sanitize_email( wp_unslash( $_GET['with'] ) ) : absint( $_GET['b'] ?? 0 );
			LetterRip_Merge::screen( absint( $_GET['a'] ?? 0 ), $with );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( 'add' === $sub ) {
			self::subscriber_add();
			return;
		}
		if ( 'bounced' === $sub ) {
			self::bounced();
			return;
		}
		if ( 'csv' === $sub ) {
			self::download_csv();
			return;
		}
		$bounced = LetterRip_Subscribers::count_by_status()[ LetterRip_Rules::STATUS_BOUNCED ];
		if ( $bounced > 0 ) {
			$viewing = isset( $_GET['status'] ) && LetterRip_Rules::STATUS_BOUNCED === sanitize_key( wp_unslash( $_GET['status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter, no change is made.
			echo '<p class="description">' . esc_html( sprintf( /* translators: %d: bounced addresses */ _n( '%d bounced address to fix.', '%d bounced addresses to fix.', $bounced, 'letterrip' ), $bounced ) ) . ' ' . esc_html__( 'Bounced addresses are never mailed. To mail one again, select Edit under the address and fix it (the status becomes pending). Or delete the row.', 'letterrip' );
			if ( ! $viewing ) {
				echo ' <a href="' . esc_url(
					LetterRip_Admin::url(
						array(
							'tab'    => 'subscribers',
							'status' => LetterRip_Rules::STATUS_BOUNCED,
						)
					)
				) . '">' . esc_html__( 'Show bounced addresses', 'letterrip' ) . '</a>';
			}
			echo '</p>';
		}
		self::tag_chips();
		$table = new LetterRip_Subscribers_Table();
		$table->prepare_items();
		echo '<form id="letterrip-subscribers-form" data-letterrip-bulk-confirm="' . esc_attr( wp_json_encode( LetterRip_Subscribers_Table::bulk_confirmations() ) ) . '" method="get"><input type="hidden" name="page" value="' . esc_attr( LetterRip_Admin::PAGE ) . '"><input type="hidden" name="tab" value="subscribers">';
		if ( ! empty( $_GET['status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter, no change is made.
			echo '<input type="hidden" name="status" value="' . esc_attr( sanitize_key( wp_unslash( $_GET['status'] ) ) ) . '">'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$table->views();
		$table->search_box( __( 'Search email, name, or tag', 'letterrip' ), 'letterrip-newsletter-subscriber-search' );
		$table->display();
		echo '</form>';
		wp_enqueue_script( 'letterrip-subscribers', LETTERRIP_URL . 'assets/js/subscribers.js', array(), filemtime( LETTERRIP_PATH . 'assets/js/subscribers.js' ), true );
	}

	/** The name of a consent source. A signup form shows the title of the page it sits on. */
	public static function source_label( $key ) {
		if ( preg_match( '/\Asignup_(block|shortcode|widget):([0-9]+)\z/', (string) $key, $m ) ) {
			$title = get_the_title( (int) $m[2] );
			$kinds = array(
				'block'     => __( 'Signup block', 'letterrip' ),
				'shortcode' => __( 'Signup shortcode', 'letterrip' ),
				'widget'    => __( 'Signup widget', 'letterrip' ),
			);
			$kind  = $kinds[ $m[1] ];
			/* translators: 1: kind of form, 2: page title or a note that the page is gone, 3: page id */
			return sprintf( __( '%1$s on %2$s (page %3$d)', 'letterrip' ), $kind, '' !== $title ? $title : __( 'a page that no longer exists', 'letterrip' ), (int) $m[2] );
		}
		$names = array(
			'signup_block'        => __( 'Signup block', 'letterrip' ),
			'signup_shortcode'    => __( 'Signup shortcode', 'letterrip' ),
			'signup_registration' => __( 'Registration form', 'letterrip' ),
			'signup_widget'       => __( 'Signup widget', 'letterrip' ),
			'signup_contact_form' => __( 'Contact form', 'letterrip' ),
			'signup_checkout'     => __( 'Checkout', 'letterrip' ),
			'rest_api'            => __( 'REST API', 'letterrip' ),
			'confirm_email'       => __( 'Confirmation email', 'letterrip' ),
			'admin-consent'       => __( 'Marked subscribed by an administrator', 'letterrip' ),
		);
		return isset( $names[ $key ] ) ? $names[ $key ] : ( '' === (string) $key ? __( 'Not recorded', 'letterrip' ) : (string) $key );
	}

	/** First-time and returning readers, counted apart. */
	public static function returning_html() {
		$returning = LetterRip_Events::returning_count();
		$counts    = LetterRip_Subscribers::count_by_source();
		$out       = '<h2>' . esc_html__( 'First-time and returning readers', 'letterrip' ) . '</h2>';
		$out      .= '<p>' . esc_html( sprintf( /* translators: 1: number of first-time readers, 2: number of returning readers. */ __( 'First-time: %1$d. Returning: %2$d.', 'letterrip' ), max( 0, array_sum( $counts ) - $returning ), $returning ) ) . '</p>';
		if ( ! $returning ) {
			return $out;
		}
		$out .= '<table class="widefat striped" style="max-width:720px;"><thead><tr><th scope="col">' . esc_html__( 'Brought back by', 'letterrip' ) . '</th><th scope="col">' . esc_html__( 'Newsletter', 'letterrip' ) . '</th><th scope="col">' . esc_html__( 'Readers', 'letterrip' ) . '</th></tr></thead><tbody>';
		foreach ( LetterRip_Events::returns() as $row ) {
			$issue = $row['newsletter_id'] ? LetterRip_Store::get( (int) $row['newsletter_id'] ) : null;
			$out  .= '<tr><td>' . esc_html( self::source_label( $row['source'] ) ) . '</td><td>' . esc_html( $issue ? $issue['subject'] : __( 'Not known', 'letterrip' ) ) . '</td><td>' . (int) $row['readers'] . '</td></tr>';
		}
		return $out . '</tbody></table>';
	}

	/** Subscribed addresses by source, shown on the Reports tab. */
	public static function sources_html() {
		$counts = LetterRip_Subscribers::count_by_source();
		$out    = '<h2>' . esc_html__( 'Signup sources', 'letterrip' ) . '</h2>';
		if ( ! $counts ) {
			return $out . '<p>' . esc_html__( 'No subscribed addresses yet.', 'letterrip' ) . '</p>';
		}
		$out .= '<p class="description">' . esc_html__( 'Subscribed addresses by the form or step that started the subscription.', 'letterrip' ) . '</p>';
		$out .= '<table class="widefat striped" style="max-width:720px;"><thead><tr><th scope="col">' . esc_html__( 'Source', 'letterrip' ) . '</th><th scope="col">' . esc_html__( 'Subscribed', 'letterrip' ) . '</th></tr></thead><tbody>';
		foreach ( $counts as $key => $n ) {
			$out .= '<tr><td>' . esc_html( self::source_label( $key ) ) . '</td><td>' . (int) $n . '</td></tr>';
		}
		return $out . '</tbody></table>';
	}

	/** One line on the Reports tab: how many unsubscribed addresses gave each reason. Hidden when none did. */
	public static function reason_counts() {
		$counts = LetterRip_Unsub_Reasons::counts();
		if ( ! $counts ) {
			return;
		}
		$labels = LetterRip_Unsub_Reasons::reasons();
		$parts  = array();
		foreach ( $counts as $key => $n ) {
			$parts[] = ( isset( $labels[ $key ] ) ? $labels[ $key ] : $key ) . ': ' . (int) $n;
		}
		echo '<p class="description">' . esc_html__( 'Unsubscribe reasons', 'letterrip' ) . ' &mdash; ' . esc_html( implode( ', ', $parts ) ) . '</p>';
	}

	/** One chip per tag with its count of subscribers. A click filters the list by that tag. */
	public static function tag_chips() {
		$counts = LetterRip_Subscribers::tag_counts();
		if ( ! $counts ) {
			return;
		}
		$cur = isset( $_GET['tag'] ) ? LetterRip_Rules::clean_tag( sanitize_text_field( wp_unslash( $_GET['tag'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter, no change is made.
		echo '<p class="letterrip-nl-tag-chips" role="group" aria-label="' . esc_attr__( 'Tags', 'letterrip' ) . '" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:8px 0;"><strong>' . esc_html__( 'Tags', 'letterrip' ) . ':</strong>';
		foreach ( $counts as $tag => $n ) {
			$on = '' !== $cur && strtolower( $cur ) === strtolower( $tag );
			printf(
				'<a class="button button-small%s" style="margin:0;"%s href="%s">%s (%d)</a>',
				$on ? ' button-primary' : '',
				$on ? ' aria-current="true"' : '',
				esc_url(
					LetterRip_Admin::url(
						array(
							'tab' => 'subscribers',
							'tag' => $tag,
						)
					)
				),
				esc_html( $tag ),
				(int) $n['all']
			);
		}
		echo '</p>';
	}

	/** The sections under the Subscribers tab. $current is the sub value, '' for the list. */
	public static function subtabs( $current ) {
		$items = array(
			''        => __( 'All subscribers', 'letterrip' ),
			'bounced' => __( 'Add bounced addresses', 'letterrip' ),
			'csv'     => __( 'Export CSV', 'letterrip' ),
		);
		echo '<div class="wp-filter"><ul class="filter-links">';
		foreach ( $items as $slug => $label ) {
			printf(
				'<li><a href="%s"%s>%s</a></li>',
				esc_url(
					LetterRip_Admin::url(
						array_filter(
							array(
								'tab' => 'subscribers',
								'sub' => $slug,
							)
						)
					)
				),
				$slug === $current ? ' class="current" aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</ul></div>';
	}

	public static function subscriber_add() {
		echo '<h2>' . esc_html__( 'Add subscriber', 'letterrip' ) . '</h2>';
		echo '<p>' . esc_html__( 'An existing email address updates the subscriber with the fields filled in below. Tags are added to the current list. The consent checkbox applies to new subscribers.', 'letterrip' ) . '</p>';
		LetterRip_Screens::form_open( 'add_subscriber' );
		echo '<table class="form-table" role="presentation">';
		LetterRip_Subscriber_Form::rows();
		$labels = LetterRip_Custom_Fields::core_labels();
		echo '<tr><th scope="row">' . esc_html( $labels['consent'] ) . '</th><td><label><input type="checkbox" name="consent" value="1"> ' . esc_html__( 'This person asked to receive the newsletter. Without it the subscriber stays pending until the address is confirmed.', 'letterrip' ) . '</label></td></tr></table>';
		submit_button( __( 'Add or update subscriber', 'letterrip' ) );
		echo '</form>';
	}

	public static function bounced() {
		echo '<h2>' . esc_html__( 'Add bounced addresses', 'letterrip' ) . '</h2><p>' . esc_html__( 'Paste the addresses from a bounce message. Each one on the list is marked as bounced and never mailed again. Unsubscribed addresses are not changed.', 'letterrip' ) . '</p>';
		LetterRip_Screens::form_open( 'mark_bounced_list' );
		echo '<p><textarea name="emails" rows="6" class="large-text code" aria-label="' . esc_attr__( 'Bounced email addresses', 'letterrip' ) . '"></textarea></p>';
		submit_button( __( 'Add bounced addresses', 'letterrip' ) );
		echo '</form>';
	}

	public static function download_csv() {
		$export = wp_nonce_url( admin_url( 'admin-post.php?action=letterrip_newsletter_export' ), LetterRip_Actions::nonce_name( 'export' ) );
		echo '<h2>' . esc_html__( 'Export CSV', 'letterrip' ) . '</h2><p>' . esc_html__( 'Download every subscriber as a CSV file. To download only some, select them in the list and use Export selected as CSV.', 'letterrip' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( $export ) . '">' . esc_html__( 'Export CSV', 'letterrip' ) . '</a></p>';
	}

	public static function subscriber_editor( $id ) {
		$row = LetterRip_Subscribers::get( $id );
		echo '<h2>' . esc_html__( 'Edit subscriber', 'letterrip' ) . '</h2>';
		if ( ! $row ) {
			echo '<p>' . esc_html__( 'That subscriber was not found.', 'letterrip' ) . '</p>';
		} else {
			LetterRip_Screens::form_open( 'edit_subscriber' );
			echo '<input type="hidden" name="id" value="' . (int) $id . '"><table class="form-table" role="presentation">';
			LetterRip_Subscriber_Form::rows( $row );
			echo '<tr><th scope="row">' . esc_html__( 'Status', 'letterrip' ) . '</th><td>' . esc_html( LetterRip_Rules::subscriber_status_label( $row['status'] ) ) . '<p class="description">' . esc_html__( 'Changing the address of a subscribed person sets the status to pending until the new address is confirmed.', 'letterrip' ) . '</p></td></tr>';
			echo '<tr><th scope="row">' . esc_html__( 'Opt-in record', 'letterrip' ) . '</th><td>' . LetterRip_Preferences::record_html( $row ) . '</td></tr>';
			if ( ! empty( $row['unsub_reason'] ) ) {
				$labels = LetterRip_Unsub_Reasons::reasons();
				$why    = isset( $labels[ $row['unsub_reason'] ] ) ? $labels[ $row['unsub_reason'] ] : $row['unsub_reason'];
				echo '<tr><th scope="row">' . esc_html__( 'Unsubscribe reason', 'letterrip' ) . '</th><td>' . esc_html( $why . ( ! empty( $row['unsub_note'] ) ? ': ' . $row['unsub_note'] : '' ) ) . '</td></tr>';
			}
			echo '</table>';
			submit_button( __( 'Save subscriber', 'letterrip' ) );
			echo '</form>';
			LetterRip_Merge::record_box( $row );
			$limit    = isset( $_GET['act'] ) ? max( LetterRip_Events::PAGE_SIZE, (int) $_GET['act'] ) : LetterRip_Events::PAGE_SIZE; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display size only.
			$activity = LetterRip_Events::activity_html(
				$row,
				$limit,
				LetterRip_Admin::url(
					array(
						'tab' => 'subscribers',
						'sub' => 'edit',
						'id'  => (int) $id,
						'act' => $limit + LetterRip_Events::PAGE_SIZE,
					)
				)
			);
			echo $activity; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup escaped in activity_html().
		}
		echo '<p><a href="' . esc_url( LetterRip_Admin::url( array( 'tab' => 'subscribers' ) ) ) . '">' . esc_html__( 'Back to subscribers', 'letterrip' ) . '</a></p>';
	}
}
