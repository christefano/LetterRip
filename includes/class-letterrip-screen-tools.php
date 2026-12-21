<?php
/**
 * The Templates, Fields, and Import tabs. Output only; every button posts to an admin-post route in LetterRip_Admin.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Screen_Tools {

	public static function templates() {
		$view = isset( $_GET['tpl'] ) ? sanitize_key( wp_unslash( $_GET['tpl'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a screen choice, no change is made.
		$id   = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'edit' === $view ) {
			self::template_editor( $id );
			return;
		}
		$custom = LetterRip_Templates::custom();
		echo '<p><a class="button button-primary" href="' . esc_url(
			LetterRip_Admin::url(
				array(
					'tab' => 'templates',
					'tpl' => 'edit',
				)
			)
		) . '">' . esc_html__( 'Add template', 'letterrip' ) . '</a></p>';
		echo '<p class="description">' . esc_html( sprintf( /* translators: %s: template names */ __( 'Built in, not editable: %s.', 'letterrip' ), implode( ', ', LetterRip_Templates::builtin() ) ) ) . '</p>';
		echo '<table class="wp-list-table widefat fixed striped"><thead><tr><th scope="col">' . esc_html__( 'Name', 'letterrip' ) . '</th><th scope="col">' . esc_html__( 'Subject', 'letterrip' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'letterrip' ) . '</th></tr></thead><tbody>';
		if ( ! $custom ) {
			echo '<tr><td colspan="3">' . esc_html__( 'No saved templates yet.', 'letterrip' ) . '</td></tr>';
		}
		foreach ( $custom as $tid => $row ) {
			$del = wp_nonce_url( admin_url( 'admin-post.php?action=letterrip_newsletter_delete_template&id=' . (int) $tid ), LetterRip_Actions::nonce_name( 'delete_template' ) );
			echo '<tr><td><strong><a href="' . esc_url(
				LetterRip_Admin::url(
					array(
						'tab' => 'templates',
						'tpl' => 'edit',
						'id'  => $tid,
					)
				)
			) . '">' . esc_html( $row['name'] ) . '</a></strong></td><td>' . ( '' !== $row['subject'] ? esc_html( $row['subject'] ) : '&mdash;' ) . '</td><td>';
			echo '<a href="' . esc_url(
				LetterRip_Admin::url(
					array(
						'tab' => 'templates',
						'tpl' => 'edit',
						'id'  => $tid,
					)
				)
			) . '">' . esc_html__( 'Edit', 'letterrip' ) . '</a> | ';
			echo '<a href="' . esc_url(
				LetterRip_Admin::url(
					array(
						'tab'      => 'newsletters',
						'nl'       => 'edit',
						'template' => LetterRip_Templates::PREFIX . $tid,
					)
				)
			) . '">' . esc_html__( 'Use', 'letterrip' ) . '</a> | ';
			echo '<a href="' . esc_url( $del ) . '" data-letterrip-confirm="' . esc_attr__( 'Delete this template? Newsletters that used it keep their text.', 'letterrip' ) . '">' . esc_html__( 'Delete', 'letterrip' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		echo '<h2>' . esc_html__( 'Add a template from a saved newsletter', 'letterrip' ) . '</h2>';
		$rows = LetterRip_Store::query( array( 'per_page' => 200 ) )['rows'];
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Save a newsletter first. Its subject and text become the template.', 'letterrip' ) . '</p>';
			return;
		}
		LetterRip_Screens::form_open( 'template_from_newsletter' );
		echo '<p><label for="rn-tpl-newsletter"><strong>' . esc_html__( 'Newsletter', 'letterrip' ) . '</strong></label><br><select id="rn-tpl-newsletter" name="newsletter">';
		foreach ( $rows as $r ) {
			echo '<option value="' . (int) $r['id'] . '">' . esc_html( $r['subject'] . ' (' . LetterRip_Store::status_label( $r['status'] ) . ')' ) . '</option>';
		}
		echo '</select></p><p><label for="rn-tpl-name"><strong>' . esc_html__( 'Template name', 'letterrip' ) . '</strong></label><br><input id="rn-tpl-name" class="regular-text" type="text" name="name" maxlength="60"><span class="description"> ' . esc_html__( 'Leave blank to use the newsletter subject.', 'letterrip' ) . '</span></p>';
		submit_button( __( 'Add template', 'letterrip' ) );
		echo '</form>';
	}

	public static function template_editor( $id ) {
		$row = $id ? LetterRip_Templates::custom_get( $id ) : null;
		echo '<h2>' . esc_html( $row ? __( 'Edit template', 'letterrip' ) : __( 'New template', 'letterrip' ) ) . '</h2>';
		if ( $id && ! $row ) {
			echo '<p>' . esc_html__( 'That template was not found.', 'letterrip' ) . '</p>';
		} else {
			LetterRip_Screens::form_open( 'save_template' );
			echo '<input type="hidden" name="id" value="' . (int) $id . '">';
			echo '<p><label for="rn-tpl-edit-name"><strong>' . esc_html__( 'Template name', 'letterrip' ) . '</strong></label><br><input id="rn-tpl-edit-name" class="regular-text" type="text" name="name" maxlength="60" required value="' . esc_attr( $row ? $row['name'] : '' ) . '"></p>';
			echo '<p><label for="rn-tpl-edit-subject"><strong>' . esc_html__( 'Subject (optional)', 'letterrip' ) . '</strong></label><br><input id="rn-tpl-edit-subject" class="large-text" type="text" name="subject" maxlength="191" value="' . esc_attr( $row ? $row['subject'] : '' ) . '"></p>';
			wp_editor(
				$row ? $row['body'] : '',
				'letterrip_template_body',
				array(
					'textarea_name' => 'body',
					'media_buttons' => false,
					'textarea_rows' => 16,
				)
			);
			echo '<p class="description">' . esc_html__( 'Merge tags: {first_name}, {last_name}, {unsubscribe_url}, {confirm_url}, {preferences_url}, {years_subscribed}.', 'letterrip' ) . '</p>';
			submit_button( __( 'Save template', 'letterrip' ) );
			echo '</form>';
		}
		echo '<p><a href="' . esc_url( LetterRip_Admin::url( array( 'tab' => 'templates' ) ) ) . '">' . esc_html__( 'Back to templates', 'letterrip' ) . '</a></p>';
	}

	public static function fields() {
		echo '<h2>' . esc_html__( 'Add field', 'letterrip' ) . '</h2>';
		LetterRip_Screens::form_open( 'save_field' );
		echo '<p><label for="letterrip-field-key">' . esc_html__( 'Field key', 'letterrip' ) . '</label> ';
		echo '<input id="letterrip-field-key" name="field_key" required maxlength="64" pattern="[a-z][a-z0-9_]{0,63}" type="text" class="regular-text code"></p>';
		echo '<p><label for="letterrip-field-label">' . esc_html__( 'Label', 'letterrip' ) . '</label> ';
		echo '<input id="letterrip-field-label" name="field_label" required type="text" class="regular-text"></p>';
		echo '<p><label><input type="checkbox" name="field_required" value="1"> ' . esc_html__( 'Required', 'letterrip' ) . '</label></p>';
		submit_button( __( 'Add field', 'letterrip' ) );
		echo '</form>';

		$core   = array_intersect_key( LetterRip_Custom_Fields::core_labels(), array_flip( LetterRip_Subscriber_Form::EDITABLE_LABELS ) );
		$custom = LetterRip_Custom_Fields::definitions();
		$fields = $core + $custom;
		$required = LetterRip_Custom_Fields::required_fields();
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Field key', 'letterrip' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'CSV column', 'letterrip' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Label', 'letterrip' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Required', 'letterrip' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Delete field', 'letterrip' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $fields as $key => $label ) {
			echo '<tr><th scope="row"><code>' . esc_html( $key ) . '</code></th>';
			$csv_column = isset( $custom[ $key ] ) ? 'custom:' . $key : $key;
			echo '<td><code>' . esc_html( $csv_column ) . '</code></td><td>';
			$form_id = 'letterrip-save-field-' . $key;
			LetterRip_Screens::form_open( 'save_field', 'id="' . esc_attr( $form_id ) . '"' );
			echo '<input type="hidden" name="field_required_present" value="1">';
			echo '<input type="hidden" name="field_existing" value="1">';
			echo '<input type="hidden" name="field_key" value="' . esc_attr( $key ) . '">';
			echo '<input type="text" name="field_label" aria-label="' . esc_attr( sprintf( __( 'Label for %s', 'letterrip' ), $key ) ) . '" value="' . esc_attr( $label ) . '" required> ';
			submit_button( __( 'Save field', 'letterrip' ), 'secondary', '', false );
			echo '</form></td><td>';
			echo '<input type="checkbox" name="field_required" value="1" form="' . esc_attr( $form_id ) . '" aria-label="' . esc_attr( sprintf( __( 'Require %s', 'letterrip' ), $label ) ) . '"' . checked( isset( $required[ $key ] ), true, false ) . disabled( 'email', $key, false ) . '>';
			echo '</td><td>';
			if ( isset( $custom[ $key ] ) ) {
				LetterRip_Screens::form_open( 'delete_field', 'data-letterrip-confirm="' . esc_attr__( 'Confirm deletion of this field and its subscriber values.', 'letterrip' ) . '"' );
				echo '<input type="hidden" name="field_key" value="' . esc_attr( $key ) . '">';
				echo '<input type="hidden" name="field_confirm" value="1">';
				submit_button( __( 'Delete field', 'letterrip' ), 'secondary', '', false );
				echo '</form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function import() {
		echo '<p>' . esc_html__( 'Imported addresses are listed as imported. None is mailed until it confirms (unless the consent box is checked). Running an import again adds only new addresses.', 'letterrip' ) . '</p>';
		echo '<h2>' . esc_html__( 'Import CSV', 'letterrip' ) . '</h2><p>' . esc_html__( 'The first row names the columns: email, first_name, last_name, phone, tags.', 'letterrip' ) . '</p>';
		LetterRip_Screens::form_open( 'import_csv', 'enctype="multipart/form-data"' );
		echo '<p><label for="letterrip-csv">' . esc_html__( 'CSV file', 'letterrip' ) . '</label><br><input id="letterrip-csv" type="file" name="csv" accept=".csv,text/csv" required aria-describedby="letterrip-csv-help"><br><span class="description" id="letterrip-csv-help">' . esc_html__( 'Maximum file size: 2 MB.', 'letterrip' ) . '</span></p>';
		echo '<p><label><input type="checkbox" name="consent" value="1"> ' . esc_html__( 'These people gave consent (for example on a sign-in sheet). Subscribe them now with no confirmation email.', 'letterrip' ) . '</label></p>';
		submit_button( __( 'Import CSV', 'letterrip' ) );
		echo '</form><h2>' . esc_html__( 'Import email list', 'letterrip' ) . '</h2><p>' . esc_html__( 'Paste addresses or choose a plain text file. Separate them with new lines, commas, or spaces. Text that is not an email address is skipped.', 'letterrip' ) . '</p>';
		LetterRip_Screens::form_open( 'import_text', 'enctype="multipart/form-data"' );
		echo '<p><label for="letterrip-import-emails">' . esc_html__( 'Email addresses', 'letterrip' ) . '</label><textarea id="letterrip-import-emails" name="emails" rows="8" class="large-text code"></textarea></p>';
		echo '<p><label for="letterrip-text-file">' . esc_html__( 'Text file (optional)', 'letterrip' ) . '</label><br><input id="letterrip-text-file" type="file" name="txt" accept=".txt,text/plain" aria-describedby="letterrip-text-help"><br><span class="description" id="letterrip-text-help">' . esc_html__( 'Maximum file size: 2 MB.', 'letterrip' ) . '</span></p>';
		echo '<p><label><input type="checkbox" name="consent" value="1"> ' . esc_html__( 'These people gave consent (for example on a sign-in sheet). Subscribe them now with no confirmation email.', 'letterrip' ) . '</label></p>';
		submit_button( __( 'Import email list', 'letterrip' ) );
		echo '</form>';
	}
}
