<?php
/**
 * The Templates, Fields, and Import tabs. Output only; every button posts to an admin-post route in LetterRip_Admin.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Screen_Tools {

	const REPORT_PAGE_SIZE = 20;

	/** Column key => heading, shared by the report table and its CSV export. */
	private static function report_columns() {
		return array(
			'subject'        => __( 'Newsletter', 'letterrip' ),
			'sent_at'        => __( 'Last sent', 'letterrip' ),
			'sent'           => __( 'Sent', 'letterrip' ),
			'failed'         => __( 'Delivery failures', 'letterrip' ),
			'opens'          => __( 'Unique opens', 'letterrip' ),
			'open_rate'      => __( 'Open rate', 'letterrip' ),
			'clicks'         => __( 'Unique clicks', 'letterrip' ),
			'click_rate'     => __( 'Click rate', 'letterrip' ),
			'clicks_per_open' => __( 'Clicks per open', 'letterrip' ),
			'unsubscribes'   => __( 'Unsubscribes', 'letterrip' ),
			'bounces'        => __( 'Bounces', 'letterrip' ),
		);
	}

	/** A percentage with one decimal place, or an empty string when there is nothing to divide by. */
	public static function rate( $part, $whole ) {
		return (int) $whole > 0 ? number_format_i18n( 100 * (int) $part / (int) $whole, 1 ) . '%' : '';
	}

	/** The values of one report row, keyed as report_columns(). */
	private static function report_cells( array $r ) {
		$r['sent_at']         = $r['sent_at'] ? get_date_from_gmt( $r['sent_at'], 'Y-m-d' ) : '';
		$r['open_rate']       = self::rate( $r['opens'], $r['sent'] );
		$r['click_rate']      = self::rate( $r['clicks'], $r['sent'] );
		$r['clicks_per_open'] = self::rate( $r['clicks'], $r['opens'] );
		$cells                = array();
		foreach ( array_keys( self::report_columns() ) as $key ) {
			$cells[ $key ] = (string) $r[ $key ];
		}
		return $cells;
	}

	/** Every report row as CSV, with spreadsheet formulas escaped. */
	public static function report_csv() {
		$csv = LetterRip_Rules::csv_line( array_values( self::report_columns() ), true );
		foreach ( LetterRip_Events::summary() as $r ) {
			$csv .= LetterRip_Rules::csv_line( array_values( self::report_cells( $r ) ), true );
		}
		return $csv;
	}

	private static function table_open( array $headings ) {
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( $headings as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
	}

	/** The page number in $key, kept between 1 and the last page. */
	private static function page_number( $key, $total ) {
		$page = isset( $_GET[ $key ] ) ? absint( wp_unslash( $_GET[ $key ] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a page choice, no change is made.
		return max( 1, min( $page, (int) ceil( $total / self::REPORT_PAGE_SIZE ) ) );
	}

	private static function pager( $key, $page, $total ) {
		$pages = (int) ceil( $total / self::REPORT_PAGE_SIZE );
		if ( $pages < 2 ) {
			return;
		}
		$links = paginate_links(
			array(
				'base'    => add_query_arg( $key, '%#%' ),
				'format'  => '',
				'current' => $page,
				'total'   => $pages,
			)
		);
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
	}

	/** The Reports tab. A subject opens the newsletter with its full report. */
	public static function reports() {
		$rows = LetterRip_Events::summary();
		echo '<h2>' . esc_html__( 'Reports', 'letterrip' ) . '</h2>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No reports yet. Turn on Track opens and clicks in Settings, then send a newsletter.', 'letterrip' ) . '</p>';
		} else {
			self::report_overview( $rows );
			self::report_table( $rows );
		}
		self::report_links();
		self::report_growth();
		$issues = self::recent_issues( $rows );
		self::report_active( $issues );
		self::report_inactive( $issues );
		echo LetterRip_Screen_Subscribers::returning_html() . LetterRip_Screen_Subscribers::sources_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in both methods.
		LetterRip_Screen_Subscribers::reason_counts();
	}

	private static function report_overview( array $rows ) {
		$mailed = array();
		$best   = null;
		foreach ( $rows as $r ) {
			if ( (int) $r['sent'] < 1 ) {
				continue;
			}
			$mailed[] = $r;
			if ( ! $best || $r['opens'] / $r['sent'] > $best['opens'] / $best['sent'] ) {
				$best = $r;
			}
		}
		if ( ! $best ) {
			return;
		}
		$newest = array_slice( $mailed, 0, 10 );
		$opens  = 0;
		$clicks = 0;
		foreach ( $newest as $r ) {
			$opens  += $r['opens'] / $r['sent'];
			$clicks += $r['clicks'] / $r['sent'];
		}
		$n = count( $newest );
		/* translators: 1: number of newsletters, 2: open rate, 3: click rate. */
		echo '<p><strong>' . esc_html( sprintf( __( 'Average of the newest %1$d: open rate %2$s, click rate %3$s.', 'letterrip' ), $n, number_format_i18n( 100 * $opens / $n, 1 ) . '%', number_format_i18n( 100 * $clicks / $n, 1 ) . '%' ) ) . '</strong><br>';
		/* translators: 1: newsletter subject, 2: open rate. */
		echo esc_html( sprintf( __( 'Best open rate: %1$s (%2$s).', 'letterrip' ), $best['subject'], self::rate( $best['opens'], $best['sent'] ) ) ) . '</p>';
	}

	private static function report_table( array $rows ) {
		$export = wp_nonce_url( admin_url( 'admin-post.php?action=letterrip_newsletter_export_reports' ), LetterRip_Actions::nonce_name( 'export_reports' ) );
		echo '<p><a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Export CSV', 'letterrip' ) . '</a></p>';
		$page = self::page_number( 'pg', count( $rows ) );
		self::table_open( self::report_columns() );
		foreach ( array_slice( $rows, ( $page - 1 ) * self::REPORT_PAGE_SIZE, self::REPORT_PAGE_SIZE ) as $r ) {
			$url   = LetterRip_Admin::url(
				array(
					'tab' => 'newsletters',
					'nl'  => 'view',
					'id'  => (int) $r['id'],
				)
			);
			$cells = self::report_cells( $r );
			echo '<tr><td><a href="' . esc_url( $url ) . '">' . esc_html( $cells['subject'] ) . '</a></td>';
			foreach ( array_slice( $cells, 1 ) as $cell ) {
				echo '<td>' . esc_html( $cell ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		self::pager( 'pg', $page, count( $rows ) );
		echo '<p class="description">' . esc_html__( 'Opens are approximate. Some mail apps load images by themselves, and some block them.', 'letterrip' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'An unsubscribe or a bounce counts toward the newest newsletter sent to that address.', 'letterrip' ) . '</p>';
		if ( LetterRip_Settings::retention_days() ) {
			/* translators: %d: number of days. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Opens and clicks older than %d days are removed, so older newsletters show fewer.', 'letterrip' ), LetterRip_Settings::retention_days() ) ) . '</p>';
		}
	}

	private static function report_links() {
		$links = LetterRip_Events::top_links();
		if ( ! $links ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Top links', 'letterrip' ) . '</h2>';
		self::table_open( array( __( 'Link', 'letterrip' ), __( 'Clicks', 'letterrip' ), __( 'People', 'letterrip' ) ) );
		foreach ( $links as $l ) {
			echo '<tr><td style="word-break:break-all;">' . esc_html( $l['url'] ) . '</td><td>' . (int) $l['clicks'] . '</td><td>' . (int) $l['people'] . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function report_growth() {
		echo '<h2>' . esc_html__( 'Growth by month', 'letterrip' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Confirmations, unsubscribes, and bounces are counted only while Track opens and clicks is on.', 'letterrip' ) . '</p>';
		self::table_open( array( __( 'Month', 'letterrip' ), __( 'Signups', 'letterrip' ), __( 'Confirmations', 'letterrip' ), __( 'Unsubscribes', 'letterrip' ), __( 'Bounces', 'letterrip' ) ) );
		foreach ( LetterRip_Events::growth() as $month => $counts ) {
			echo '<tr><td>' . esc_html( $month ) . '</td>';
			foreach ( $counts as $n ) {
				echo '<td>' . (int) $n . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/** The ids of the newest 5 mailed newsletters. */
	private static function recent_issues( array $rows ) {
		$issues = array();
		foreach ( $rows as $r ) {
			if ( (int) $r['sent'] > 0 && count( $issues ) < 5 ) {
				$issues[] = (int) $r['id'];
			}
		}
		return $issues;
	}

	/** One linked email per reader, with the opened count when the rows carry it. */
	private static function reader_table( array $readers ) {
		$headings = array( __( 'Email', 'letterrip' ) );
		if ( isset( $readers[0]['opened'] ) ) {
			$headings[] = __( 'Newsletters opened', 'letterrip' );
		}
		self::table_open( $headings );
		foreach ( $readers as $s ) {
			$url = LetterRip_Admin::url(
				array(
					'tab' => 'subscribers',
					'sub' => 'edit',
					'id'  => (int) $s['id'],
				)
			);
			echo '<tr><td><a href="' . esc_url( $url ) . '">' . esc_html( $s['email'] ) . '</a></td>';
			if ( isset( $s['opened'] ) ) {
				echo '<td>' . (int) $s['opened'] . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	private static function report_active( array $issues ) {
		echo '<h2>' . esc_html__( 'Active readers', 'letterrip' ) . '</h2>';
		if ( ! $issues ) {
			echo '<p>' . esc_html__( 'This list appears after a newsletter is sent with tracking on.', 'letterrip' ) . '</p>';
			return;
		}
		$total = LetterRip_Events::active( $issues, 0, 0 )['total'];
		$page  = self::page_number( 'apg', $total );
		/* translators: %d: number of readers. */
		echo '<p>' . esc_html( sprintf( _n( '%d reader opened at least one of the last 5 newsletters.', '%d readers opened at least one of the last 5 newsletters.', $total, 'letterrip' ), $total ) ) . '</p>';
		if ( ! $total ) {
			return;
		}
		self::reader_table( LetterRip_Events::active( $issues, self::REPORT_PAGE_SIZE, ( $page - 1 ) * self::REPORT_PAGE_SIZE )['rows'] );
		self::pager( 'apg', $page, $total );
	}

	private static function report_inactive( array $issues ) {
		echo '<h2>' . esc_html__( 'Readers who opened none of the last 5 newsletters', 'letterrip' ) . '</h2>';
		if ( count( $issues ) < 5 ) {
			echo '<p>' . esc_html__( 'This list appears after 5 newsletters are sent with tracking on.', 'letterrip' ) . '</p>';
			return;
		}
		$total = LetterRip_Events::inactive( $issues, 0, 0 )['total'];
		$page  = self::page_number( 'ipg', $total );
		/* translators: %d: number of readers. */
		echo '<p>' . esc_html( sprintf( _n( '%d reader received all 5 and opened none.', '%d readers received all 5 and opened none.', $total, 'letterrip' ), $total ) ) . '</p>';
		if ( ! $total ) {
			return;
		}
		self::reader_table( LetterRip_Events::inactive( $issues, self::REPORT_PAGE_SIZE, ( $page - 1 ) * self::REPORT_PAGE_SIZE )['rows'] );
		self::pager( 'ipg', $page, $total );
	}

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
				LetterRip_Screens::editor_settings( 'body', 16 )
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
			echo '<input type="text" name="field_label" aria-label="' . esc_attr( sprintf( /* translators: %s: field name */ __( 'Label for %s', 'letterrip' ), $key ) ) . '" value="' . esc_attr( $label ) . '" required> ';
			submit_button( __( 'Save field', 'letterrip' ), 'secondary', '', false );
			echo '</form></td><td>';
			echo '<input type="checkbox" name="field_required" value="1" form="' . esc_attr( $form_id ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: field name */ __( 'Require %s', 'letterrip' ), $label ) ) . '"' . checked( isset( $required[ $key ] ), true, false ) . disabled( 'email', $key, false ) . '>';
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
