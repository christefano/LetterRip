<?php
/**
 * The Newsletters tab: list, editor, and send preview. Output only; every button posts to an admin-post route in LetterRip_Admin.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Screen_Newsletters {

	public static function newsletters() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once __DIR__ . '/class-letterrip-list-table.php';
		// A send that stopped at its batch cap carries on by itself while this page stays open.
		$cont = isset( $_GET['continue'] ) ? (int) $_GET['continue'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the post below carries its own nonce.
		if ( $cont ) {
			echo LetterRip_Progress::render( $cont ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
		}
		$table = new LetterRip_List_Table();
		$table->prepare_items();
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( LetterRip_Admin::PAGE ) . '"><input type="hidden" name="tab" value="newsletters">';
		$table->views();
		$table->search_box( __( 'Search newsletters', 'letterrip' ), 'letterrip-newsletter-search' );
		$table->display();
		echo '</form>';
	}

	public static function editor( $id ) {
		$row = $id ? LetterRip_Store::get( $id ) : null;
		LetterRip_Weekly::opened( $id );
		if ( $row && in_array( $row['status'], array( 'sent', 'partial' ), true ) && LetterRip_Editions::post_id( $id ) ) {
			self::correct_edition( $row );
			return;
		}
		if ( $id && ( ! $row || 'draft' !== $row['status'] ) ) {
			echo '<p>' . esc_html__( 'That newsletter was not found, or it can no longer be edited.', 'letterrip' ) . '</p>';
			return;
		}
		$tpl           = $row ? $row['template'] : ( isset( $_GET['template'] ) ? sanitize_key( wp_unslash( $_GET['template'] ) ) : 'announcement' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a template choice, nothing is saved.
		$tpl           = LetterRip_Templates::valid( $tpl ) ? $tpl : 'announcement';
		$body          = $row ? $row['body'] : LetterRip_Templates::starter( $tpl );
		$saved         = $row ? null : LetterRip_Templates::custom_for_slug( $tpl );
		$start_subject = $saved ? $saved['subject'] : '';
		$blocks        = LetterRip_Blocks::decode( $row['blocks'] ?? '' );
		$composer      = isset( $_GET['composer'] ) ? '1' === $_GET['composer'] : '' !== (string) ( $row['blocks'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which editor to show, nothing is saved.
		echo '<h2>' . esc_html( $row ? __( 'Edit newsletter', 'letterrip' ) : __( 'New newsletter', 'letterrip' ) ) . '</h2>';
		if ( ! $row ) {
			// One flex row: equal-height buttons, aligned on one line, wrapping when there are many.
			echo '<div class="letterrip-nl-templates" role="group" aria-label="' . esc_attr__( 'Template', 'letterrip' ) . '" style="display:flex;flex-wrap:wrap;gap:8px;align-items:stretch;margin:0 0 16px;">';
			foreach ( LetterRip_Templates::labels() as $slug => $label ) {
				printf(
					'<a class="button%s" style="margin:0;display:inline-flex;align-items:center;height:auto;min-height:30px;line-height:1.4;white-space:normal;text-align:left;max-width:100%%;"%s href="%s">%s</a>',
					$slug === $tpl ? ' button-primary' : '',
					$slug === $tpl ? ' aria-current="true"' : '',
					esc_url(
						LetterRip_Admin::url(
							array(
								'tab'      => 'newsletters',
								'nl'       => 'edit',
								'template' => $slug,
							) + ( $composer ? array( 'composer' => 1 ) : array() )
						)
					),
					esc_html( $label )
				);
			}
			echo '</div>';
		}
		LetterRip_Screens::form_open( 'save' );
		echo '<input type="hidden" name="id" value="' . (int) $id . '"><input type="hidden" name="template" value="' . esc_attr( $tpl ) . '">';
		echo '<p><label for="rn-subject"><strong>' . esc_html__( 'Subject', 'letterrip' ) . '</strong></label><br><input id="rn-subject" class="large-text" type="text" name="subject" maxlength="191" required value="' . esc_attr( $row ? $row['subject'] : $start_subject ) . '"></p>';
		echo '<p><label for="rn-target-tag"><strong>' . esc_html__( 'Send to', 'letterrip' ) . '</strong></label><br>' . self::audience_select( $row ? (string) $row['target_tag'] : '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- audience_select() escapes the option values and labels.
		echo '<p><label for="rn-exclude-tag"><strong>' . esc_html__( 'Except tag', 'letterrip' ) . '</strong></label><br>' . self::exclude_select( $row && isset( $row['exclude_tag'] ) ? (string) $row['exclude_tag'] : '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- exclude_select() escapes the option values and labels.
		self::layout_fields( $row );
		if ( ! $composer ) {
			self::editor_designs();
		}
		self::editor_problem( $row );
		echo '<h3>' . esc_html__( 'Message', 'letterrip' ) . '</h3>';
		LetterRip_Blocks::switch_link( $id, $tpl, $composer );
		if ( $composer ) {
			LetterRip_Blocks::render_composer( $blocks ? $blocks : LetterRip_Blocks::from_html( $body ) );
		} else {
			LetterRip_Content::render_panel();
			wp_editor(
				$body,
				'letterrip_newsletter_body',
				LetterRip_Screens::editor_settings( 'body', 16, false, true )
			);
		}
		echo '<p class="description">' . esc_html__( 'Set image size, alignment, and alt text in Add Media.', 'letterrip' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Available merge tags are {first_name}, {last_name}, {unsubscribe_url}, {confirm_url}, {preferences_url}, and {years_subscribed}.', 'letterrip' ) . '</p>';
		echo '<p><input type="hidden" name="web_edition_field" value="1"><label><input type="checkbox" name="web_edition" value="1"' . checked( $row && LetterRip_Editions::wanted( (int) $id ), true, false ) . '> ' . esc_html__( 'Publish on the web when sent', 'letterrip' ) . '</label><br><span class="description">' . esc_html__( 'The page holds the message text only. Names and personal links are removed.', 'letterrip' ) . '</span></p>';
		echo '<h3>' . esc_html__( 'Email footer', 'letterrip' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'The unsubscribe link appears below the footer text.', 'letterrip' ) . '</p>';
		wp_editor(
			$row ? ( $row['footer_html'] ?? '' ) : LetterRip_Settings::footer_html(),
			'letterrip_newsletter_footer',
			LetterRip_Screens::editor_settings( 'footer_html', 4, true )
		);
		echo '<p class="submit">';
		submit_button( __( 'Save newsletter', 'letterrip' ), 'primary', 'submit', false );
		if ( $row ) {
			echo ' <a class="button" href="' . esc_url(
				LetterRip_Admin::url(
					array(
						'tab' => 'newsletters',
						'nl'  => 'preview',
						'id'  => $id,
					)
				)
			) . '">' . esc_html__( 'Preview', 'letterrip' ) . '</a>';
		}
		echo '</p></form>';
		if ( $row ) {
			echo LetterRip_Revisions::list_html( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in list_html().
		}
	}

	public static function layout_fields( $row ) {
		$layout  = $row ? LetterRip_Email_Layout::clean( $row['email_layout'] ?? '' ) : LetterRip_Email_Layout::DEFAULT_LAYOUT;
		$choices = LetterRip_Email_Layout::labels();
		if ( '' === $layout ) {
			$choices = array( '' => __( 'Original layout', 'letterrip' ) ) + $choices;
		}
		echo '<p><label for="rn-email-layout"><strong>' . esc_html__( 'Email layout', 'letterrip' ) . '</strong></label><br><select id="rn-email-layout" name="email_layout">';
		foreach ( $choices as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $layout, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
	}

	/** Render the real email shells with an empty message for the Visual editor. */
	public static function editor_designs() {
		$designs    = array();
		$subscriber = array(
			'token'      => str_repeat( '0', 32 ),
			'first_name' => '',
			'last_name'  => '',
		);
		foreach ( array_keys( array( '' => '' ) + LetterRip_Email_Layout::labels() ) as $layout ) {
			$message            = LetterRip_Sender::build(
				array(
					'body'         => '',
					'subject'      => __( 'Subject', 'letterrip' ),
					'email_layout' => $layout,
				),
				$subscriber
			);
			$designs[ $layout ] = array(
				'html' => $message['html'],
				'css'  => LetterRip_Email_Layout::editor_css( $layout ),
			);
		}
		// Preserve the email HTML's entities through the outer attribute and JSON decoding.
		$json = wp_json_encode( $designs, JSON_HEX_AMP | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT );
		echo '<div id="rn-editor-designs" hidden data-designs="' . esc_attr( $json ) . '"></div>';
		wp_enqueue_script( 'letterrip-newsletter-design', LETTERRIP_URL . 'assets/js/editor-design.js', array( 'jquery' ), LETTERRIP_VERSION, true );
	}

	/** From the pre-send panel's link (?problem=<n>): hand the problem to a script that selects it in the editor. */
	protected static function editor_problem( $row ) {
		if ( ! $row || ! isset( $_GET['problem'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only pointer into the editor.
			return;
		}
		$problems = LetterRip_Presend::check( $row );
		$n        = absint( $_GET['problem'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $problems[ $n ] ) ) {
			return;
		}
		$p = $problems[ $n ];
		echo '<div id="rn-problem" hidden data-kind="' . esc_attr( $p['kind'] ) . '" data-where="' . esc_attr( $p['where'] ) . '" data-index="' . (int) $p['index'] . '" data-tag="' . esc_attr( $p['tag'] ) . '"></div>';
		wp_enqueue_script( 'letterrip-newsletter-problem', LETTERRIP_URL . 'assets/js/problem.js', array( 'jquery' ), filemtime( LETTERRIP_PATH . 'assets/js/problem.js' ), true );
	}

	/** The audience choice: every subscribed address, or the ones with one tag. Counts are subscribed addresses. */
	public static function audience_select( $current ) {
		$counts = LetterRip_Subscribers::tag_counts();
		if ( '' !== $current && ! isset( $counts[ $current ] ) ) {
			$counts[ $current ] = array(
				'all'        => 0,
				'subscribed' => 0,
			);
		}
		$out = '<select id="rn-target-tag" name="target_tag"><option value="">' . esc_html( sprintf( /* translators: %d: subscribers */ __( 'All subscribers (%d)', 'letterrip' ), LetterRip_Subscribers::count_subscribed() ) ) . '</option>';
		foreach ( $counts as $tag => $n ) {
			$out .= '<option value="' . esc_attr( $tag ) . '"' . selected( strtolower( $current ), strtolower( $tag ), false ) . '>' . esc_html( sprintf( /* translators: 1: tag, 2: subscribers */ __( 'Tag: %1$s (%2$d)', 'letterrip' ), $tag, $n['subscribed'] ) ) . '</option>';
		}
		return $out . '</select>';
	}

	/** The tag a send leaves out: subscribers who carry it are never mailed. Counts are subscribed addresses. */
	public static function exclude_select( $current ) {
		$counts = LetterRip_Subscribers::tag_counts();
		if ( '' !== $current && ! isset( $counts[ $current ] ) ) {
			$counts[ $current ] = array(
				'all'        => 0,
				'subscribed' => 0,
			);
		}
		$out = '<select id="rn-exclude-tag" name="exclude_tag"><option value="">' . esc_html__( 'None', 'letterrip' ) . '</option>';
		foreach ( $counts as $tag => $n ) {
			$out .= '<option value="' . esc_attr( $tag ) . '"' . selected( strtolower( $current ), strtolower( $tag ), false ) . '>' . esc_html( sprintf( /* translators: 1: tag, 2: subscribers */ __( 'Tag: %1$s (%2$d)', 'letterrip' ), $tag, $n['subscribed'] ) ) . '</option>';
		}
		return $out . '</select>';
	}

	/** The subscriber row the preview is shown for, from ?as=<id> or ?as_email=<address>. Null for the sample. */
	public static function preview_subscriber() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only preview choice.
		if ( ! empty( $_GET['as'] ) ) {
			$row = LetterRip_Subscribers::get( absint( $_GET['as'] ) );
		} elseif ( ! empty( $_GET['as_email'] ) && is_string( $_GET['as_email'] ) ) {
			$row = LetterRip_Subscribers::find_by_email( LetterRip_Rules::normalize_email( sanitize_text_field( wp_unslash( $_GET['as_email'] ) ) ) );
		} else {
			$row = null;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $row ? $row : null;
	}

	/** A search field over up to 200 subscribed addresses. A GET form: it changes nothing. */
	protected static function preview_as_form( $id, $as ) {
		global $wpdb;
		$emails = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT email FROM %i WHERE status = %s ORDER BY id DESC LIMIT 200', LetterRip_Subscribers::table(), LetterRip_Rules::STATUS_SUBSCRIBED ) );
		echo '<form method="get" style="margin:0 0 12px;"><input type="hidden" name="page" value="' . esc_attr( LetterRip_Admin::PAGE ) . '"><input type="hidden" name="tab" value="newsletters"><input type="hidden" name="nl" value="preview"><input type="hidden" name="id" value="' . (int) $id . '">';
		echo '<label for="rn-preview-as"><strong>' . esc_html__( 'Preview as a subscriber', 'letterrip' ) . '</strong></label><br><input id="rn-preview-as" class="regular-text" type="email" name="as_email" list="rn-preview-as-list" autocomplete="off" value="' . esc_attr( $as ? $as['email'] : '' ) . '"><datalist id="rn-preview-as-list">';
		foreach ( $emails as $email ) {
			echo '<option value="' . esc_attr( $email ) . '">';
		}
		echo '</datalist> ';
		submit_button( __( 'Preview', 'letterrip' ), 'secondary', '', false );
		if ( $as ) {
			echo ' <span>' . esc_html( sprintf( /* translators: %s: email address */ __( 'Showing the message for %s. No tracking links are added.', 'letterrip' ), $as['email'] ) ) . '</span>';
		} elseif ( ! empty( $_GET['as_email'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only preview choice.
			echo ' <span>' . esc_html__( 'No subscriber has that address. The sample subscriber is shown.', 'letterrip' ) . '</span>';
		}
		echo '</form>';
	}

	/** Viewing this screen is the preview: it stamps previewed_at before showing the send controls. */
	/** Send a sent newsletter to someone who missed it or has not signed up. */
	protected static function send_one_form( $id ) {
		echo '<h3 id="letterrip-send-one">' . esc_html__( 'Send to one person', 'letterrip' ) . '</h3>';
		LetterRip_Screens::form_open( 'send_one' );
		echo '<input type="hidden" name="id" value="' . (int) $id . '"><p><label for="rn-send-one-to">' . esc_html__( 'Email address', 'letterrip' ) . '</label><br><input id="rn-send-one-to" class="regular-text" type="email" name="to" required autocomplete="off"> ';
		submit_button( __( 'Send newsletter', 'letterrip' ), 'secondary', 'submit', false );
		echo '</p><p class="description">' . esc_html__( 'For a new subscriber who missed it, or someone who has not signed up yet. A new address is added as pending (it gets no other newsletters).', 'letterrip' ) . '</p></form>';
	}

	/** Publish on the web and Remove from the web, for an issue that was sent. */
	protected static function web_panel( array $row ) {
		$id  = (int) $row['id'];
		$url = LetterRip_Editions::url( $id );
		echo '<h3>' . esc_html__( 'On the web', 'letterrip' ) . '</h3>';
		if ( '' !== $url ) {
			echo '<p>' . esc_html__( 'This newsletter is public at', 'letterrip' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a></p>';
			LetterRip_Screens::form_open( 'remove_web' );
			echo '<input type="hidden" name="id" value="' . (int) $id . '">';
			submit_button( __( 'Remove from the web', 'letterrip' ), 'secondary', 'submit', false );
			echo '</form>';
			return;
		}
		echo '<p>' . esc_html__( 'This newsletter is not on the web. The page holds the message text only. Names and personal links are removed.', 'letterrip' ) . '</p>';
		LetterRip_Screens::form_open( 'publish_web' );
		echo '<input type="hidden" name="id" value="' . (int) $id . '">';
		echo '<button class="button" type="submit" data-letterrip-confirm="' . esc_attr__( 'Publish this newsletter on the web? Anyone can read the page.', 'letterrip' ) . '">' . esc_html__( 'Publish on the web', 'letterrip' ) . '</button></form>';
	}

	/** A sent issue: edit its web page only. */
	private static function correct_edition( array $row ) {
		$post = get_post( LetterRip_Editions::post_id( $row['id'] ) );
		echo '<h2>' . esc_html__( 'Correct the web page', 'letterrip' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'This changes the public page only. The emails already sent stay the same, and nothing is mailed.', 'letterrip' ) . '</p>';
		LetterRip_Screens::form_open( 'correct_edition' );
		echo '<input type="hidden" name="id" value="' . (int) $row['id'] . '">';
		echo '<p><label for="letterrip-edition-title"><strong>' . esc_html__( 'Title', 'letterrip' ) . '</strong></label><br><input id="letterrip-edition-title" class="large-text" type="text" name="title" required value="' . esc_attr( $post->post_title ) . '"></p>';
		wp_editor( $post->post_content, 'letterrip_edition_body', LetterRip_Screens::editor_settings( 'body', 16, false, true ) );
		submit_button( __( 'Save web page', 'letterrip' ) );
		echo '</form>';
	}

	public static function preview( $id, $view = false ) {
		$row = $id ? LetterRip_Store::get( $id ) : null;
		if ( ! $row || ! empty( $row['trashed'] ) ) {
			echo '<p>' . esc_html__( 'That newsletter was not found.', 'letterrip' ) . '</p>';
			return;
		}
		if ( ! $view && 'draft' === $row['status'] ) {
			LetterRip_Store::mark_previewed( $id );
		}
		$sample = array(
			'email'      => 'sample@example.test',
			'first_name' => __( 'Sample', 'letterrip' ),
			'last_name'  => __( 'Subscriber', 'letterrip' ),
			'token'      => str_repeat( '0', 32 ),
			'created_at' => current_time( 'mysql', true ),
		);
		$as     = $view ? null : self::preview_subscriber();
		$msg    = LetterRip_Sender::build( $row, $as ? $as : $sample, false );
		$tag    = (string) $row['target_tag'];
		$skip   = isset( $row['exclude_tag'] ) ? (string) $row['exclude_tag'] : '';
		$count  = 'sent' === $row['status'] || 'sending' === $row['status'] ? (int) $row['recipient_count'] : LetterRip_Batch::recipient_count( $tag, $skip );
		echo '<h2>' . esc_html( $row['subject'] ) . '</h2>';
		if ( ! $view ) {
			self::preview_as_form( $id, $as );
		}
		echo ( $view ? '' : '<h3>' . esc_html__( 'HTML', 'letterrip' ) . '</h3>' ) . '<iframe id="letterrip-newsletter-frame" title="' . esc_attr__( 'HTML preview', 'letterrip' ) . '" sandbox="" style="width:100%;max-width:680px;height:480px;border:1px solid #c3c4c7;background:#fff;" srcdoc="' . esc_attr( $msg['html'] ) . '"></iframe>';
		if ( ! $view ) {
			echo '<h3>' . esc_html__( 'Plain text', 'letterrip' ) . '</h3><pre id="letterrip-newsletter-text" style="max-width:680px;white-space:pre-wrap;background:#fff;border:1px solid #c3c4c7;padding:12px;">' . esc_html( $msg['text'] ) . '</pre>';
			LetterRip_Screens::form_open( 'test_send_to' );
			echo '<input type="hidden" name="id" value="' . (int) $id . '"><p><label for="rn-test-to"><strong>' . esc_html__( 'Send a test copy', 'letterrip' ) . '</strong></label><br><input id="rn-test-to" class="regular-text" type="email" name="to" required autocomplete="off" value="' . esc_attr( wp_get_current_user()->user_email ) . '"> ';
			submit_button( __( 'Send test', 'letterrip' ), 'secondary', 'submit', false );
			echo '</p></form>';
			if ( in_array( $row['status'], array( 'draft', 'scheduled' ), true ) ) {
				echo LetterRip_Presend::panel_html( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in panel_html().
			}
		}
		// A reopened newsletter keeps the report of its earlier send.
		if ( ! in_array( $row['status'], array( 'sent', 'partial', 'failed' ), true ) && LetterRip_Events::report( $id )['sent'] ) {
			echo LetterRip_Events::report_html( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in report_html().
		}
		if ( $view && ! in_array( $row['status'], array( 'sent', 'partial', 'failed' ), true ) ) {
			return;
		}
		if ( 'scheduled' === $row['status'] ) {
			echo LetterRip_Schedule::panel_html( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in panel_html().
			return;
		}
		if ( in_array( $row['status'], array( 'sent', 'partial', 'failed' ), true ) ) {
			echo '<p>' . esc_html( sprintf( /* translators: %d: subscribers mailed */ _n( 'Sent to %d subscriber.', 'Sent to %d subscribers.', (int) $row['sent_count'], 'letterrip' ), (int) $row['sent_count'] ) ) . '</p>';
			if ( 'sent' !== $row['status'] ) {
				/* translators: %d: recipients whose messages failed or whose delivery could not be confirmed. */
				echo '<p>' . esc_html( sprintf( __( 'Failed or unconfirmed deliveries: %d.', 'letterrip' ), (int) $row['failed_count'] ) ) . '</p>';
			}
			echo '<p><a class="button" data-letterrip-confirm="' . esc_attr__( 'Reopen this newsletter as a draft? When you send it again, every subscriber gets it again.', 'letterrip' ) . '" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=letterrip_newsletter_reopen&id=' . (int) $id ), LetterRip_Actions::nonce_name( 'reopen' ) ) ) . '">' . esc_html__( 'Edit and resend', 'letterrip' ) . '</a></p>';
			if ( in_array( $row['status'], array( 'sent', 'partial' ), true ) ) {
				self::send_one_form( (int) $id );
			}
			echo LetterRip_Events::report_html( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in report_html().
			if ( in_array( $row['status'], array( 'sent', 'partial' ), true ) ) {
				self::web_panel( $row );
			}
			return;
		}
		if ( 'sending' === $row['status'] ) {
			echo LetterRip_Progress::render( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the progress renderer.
			return;
		}
		LetterRip_Screens::form_open( 'send' );
		echo '<input type="hidden" name="id" value="' . (int) $id . '"><p>' . esc_html( sprintf( /* translators: %d: subscribers */ _n( 'This will send to %d subscriber.', 'This will send to %d subscribers.', $count, 'letterrip' ), $count ) );
		if ( '' !== $tag ) {
			echo ' ' . esc_html( sprintf( /* translators: %s: tag */ __( 'Only subscribers with the tag %s are included.', 'letterrip' ), $tag ) );
		}
		if ( '' !== $skip ) {
			echo ' ' . esc_html( sprintf( /* translators: %s: tag */ __( 'Subscribers with the tag %s are left out.', 'letterrip' ), $skip ) );
		}
		/* translators: %d: messages per hour */
		echo ' ' . esc_html( sprintf( __( 'At most %d messages go out per hour.', 'letterrip' ), LetterRip_Rate::cap() ) ) . '</p>';
		echo '<button id="letterrip-newsletter-send" class="button button-primary" type="submit" data-letterrip-confirm="' . esc_attr( sprintf( /* translators: %d: subscribers */ _n( 'Send this newsletter to %d subscriber now? Sent messages cannot be unsent.', 'Send this newsletter to %d subscribers now? Sent messages cannot be unsent.', $count, 'letterrip' ), $count ) ) . '">' . esc_html__( 'Send', 'letterrip' ) . ' (' . (int) $count . ')</button></form>';
		if ( 'draft' === $row['status'] ) {
			echo LetterRip_Schedule::panel_html( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in panel_html().
		}
	}
}
