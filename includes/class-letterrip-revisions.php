<?php
/**
 * Newsletter revisions: a copy of the subject, body, blocks, layout, and footer after each
 * save of a draft. Restoring goes through LetterRip_Store::save(), so only a draft
 * changes and it must be previewed again. See docs/SPEC.md.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Revisions {

	const KEEP   = 50;
	const FIELDS = array( 'subject', 'body', 'email_layout', 'footer_html', 'blocks' );

	public static function table() {
		return LetterRip_Schema::table( 'newsletter_revisions' );
	}

	private static function content( array $row ) {
		$out = array();
		foreach ( self::FIELDS as $field ) {
			$out[ $field ] = (string) ( $row[ $field ] ?? '' );
		}
		return $out;
	}

	/** One copy of a newsletter, or null when it belongs to another one. */
	public static function get( $issue_id, $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND newsletter_id = %d', self::table(), (int) $id, (int) $issue_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Copies of one newsletter, newest first, without the long text. */
	public static function all( $issue_id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, author_id, subject, created_at FROM %i WHERE newsletter_id = %d ORDER BY id DESC', self::table(), (int) $issue_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private static function latest( $issue_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE newsletter_id = %d ORDER BY id DESC LIMIT 1', self::table(), (int) $issue_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Keep the text a draft had before its first recorded save. */
	public static function baseline( array $row ) {
		if ( ! self::latest( $row['id'] ) ) {
			self::insert( $row, 0, $row['updated_at'] );
		}
	}

	/** Copy a newsletter after a save. Nothing is added when its text did not change. */
	public static function record( $issue_id ) {
		global $wpdb;
		$row  = LetterRip_Store::get( $issue_id );
		$last = self::latest( $issue_id );
		if ( ! $row || ( $last && self::content( $last ) === self::content( $row ) ) ) {
			return;
		}
		self::insert( $row, get_current_user_id(), current_time( 'mysql', true ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Drop the copies past the limit.
		$oldest = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE newsletter_id = %d ORDER BY id DESC LIMIT 1 OFFSET %d', self::table(), (int) $issue_id, self::KEEP - 1 ) );
		if ( $oldest ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE newsletter_id = %d AND id < %d', self::table(), (int) $issue_id, $oldest ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	private static function insert( array $row, $author, $when ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own revisions table.
		$wpdb->insert(
			self::table(),
			self::content( $row ) + array(
				'newsletter_id' => (int) $row['id'],
				'author_id'     => (int) $author,
				'created_at'    => $when,
			)
		);
	}

	/** Put a copy back into its draft. The audience stays as it is. True when it was saved. */
	public static function restore( $issue_id, $id ) {
		$row      = LetterRip_Store::get( $issue_id );
		$revision = self::get( $issue_id, $id );
		return $row && $revision && 0 < LetterRip_Store::save(
			(int) $issue_id,
			$revision['subject'],
			$revision['body'],
			$row['template'],
			$row['target_tag'],
			$row['exclude_tag'],
			$revision['email_layout'],
			(string) $revision['footer_html'],
			$revision['blocks']
		);
	}

	private static function url( $issue_id, $id ) {
		return LetterRip_Admin::url(
			array(
				'tab' => 'newsletters',
				'nl'  => 'revision',
				'id'  => (int) $issue_id,
				'rev' => (int) $id,
			)
		);
	}

	private static function when( array $revision ) {
		$user = $revision['author_id'] ? get_userdata( (int) $revision['author_id'] ) : null;
		$date = get_date_from_gmt( $revision['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
		/* translators: 1: date and time, 2: the person who saved it */
		return $user ? sprintf( __( '%1$s by %2$s', 'letterrip' ), $date, $user->display_name ) : $date;
	}

	/** The list under the editor. The newest copy is the draft itself, so it is not listed. Escaped. */
	public static function list_html( $issue_id ) {
		$older = array_slice( self::all( $issue_id ), 1 );
		if ( ! $older ) {
			return '';
		}
		/* translators: %d: number of revisions */
		$out = '<details class="letterrip-revisions" style="max-width:680px;"><summary><strong>' . esc_html( sprintf( __( 'Revisions (%d)', 'letterrip' ), count( $older ) ) ) . '</strong></summary><ul>';
		foreach ( $older as $revision ) {
			$out .= '<li><a href="' . esc_url( self::url( $issue_id, $revision['id'] ) ) . '">' . esc_html( self::when( $revision ) ) . '</a> <span class="description">' . esc_html( $revision['subject'] ) . '</span></li>';
		}
		return $out . '</ul></details>';
	}

	/** The compare screen: what restoring would change. */
	public static function screen( $issue_id, $id ) {
		$row      = LetterRip_Store::get( $issue_id );
		$revision = self::get( $issue_id, $id );
		if ( ! $row || ! $revision || 'draft' !== $row['status'] ) {
			echo '<p>' . esc_html__( 'That version was not found, or the newsletter can no longer be edited.', 'letterrip' ) . '</p>';
			return;
		}
		echo '<h2>' . esc_html__( 'Compare versions', 'letterrip' ) . '</h2>';
		echo '<p>' . esc_html( self::when( $revision ) ) . '</p>';
		$labels  = array(
			'subject'      => __( 'Subject', 'letterrip' ),
			'body'         => __( 'Message', 'letterrip' ),
			'blocks'       => __( 'Blocks', 'letterrip' ),
			'email_layout' => __( 'Email layout', 'letterrip' ),
			'footer_html'  => __( 'Email footer', 'letterrip' ),
		);
		$layouts = array( '' => __( 'Original layout', 'letterrip' ) ) + LetterRip_Email_Layout::labels();
		$changed = false;
		foreach ( $labels as $field => $label ) {
			$pair = array( (string) $row[ $field ], (string) $revision[ $field ] );
			if ( 'email_layout' === $field ) {
				$pair = array( $layouts[ $pair[0] ] ?? $pair[0], $layouts[ $pair[1] ] ?? $pair[1] );
			}
			if ( 'blocks' === $field ) {
				$pair = array_map( array( LetterRip_Blocks::class, 'summary' ), $pair );
			}
			$diff = wp_text_diff(
				$pair[0],
				$pair[1],
				array(
					'title_left'  => __( 'Current draft', 'letterrip' ),
					'title_right' => __( 'This version', 'letterrip' ),
				)
			);
			if ( $diff ) {
				$changed = true;
				echo '<h3>' . esc_html( $label ) . '</h3>' . $diff; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_text_diff() escapes both texts.
			}
		}
		if ( $changed ) {
			LetterRip_Screens::form_open( 'restore_revision' );
			echo '<input type="hidden" name="id" value="' . (int) $issue_id . '"><input type="hidden" name="rev" value="' . (int) $id . '">';
			echo '<p class="description">' . esc_html__( 'The current draft is kept as a revision. The audience does not change.', 'letterrip' ) . '</p>';
			submit_button( __( 'Restore this version', 'letterrip' ) );
			echo '</form>';
		} else {
			echo '<p>' . esc_html__( 'This version is the same as the current draft.', 'letterrip' ) . '</p>';
		}
		echo '<p><a href="' . esc_url(
			LetterRip_Admin::url(
				array(
					'tab' => 'newsletters',
					'nl'  => 'edit',
					'id'  => (int) $issue_id,
				)
			)
		) . '">' . esc_html__( 'Back to the newsletter', 'letterrip' ) . '</a></p>';
	}
}
