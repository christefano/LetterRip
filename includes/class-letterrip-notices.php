<?php
/**
 * Newsletter notifications. Every admin button redirects with `rcn=<code>`
 * (plus counts as extra query values) and the next page prints the notice at
 * the top, above the heading. Pure: tests/rules-unit.php checks the text
 * and the `notice notice-<type>` class for every code.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Notices {

	const PARAM = 'letterrip_notice';

	/** code => array( type, text with %d / %s placeholders ). */
	public static function catalog() {
		return array(
			'field_saved'                     => array( 'success', __( 'Field saved.', 'letterrip' ) ),
			'field_deleted'                   => array( 'success', __( 'Field deleted.', 'letterrip' ) ),
			'field_invalid'                   => array( 'error', __( 'Enter a valid field key and label.', 'letterrip' ) ),
			'field_save_failed'               => array( 'error', __( 'That field could not be saved.', 'letterrip' ) ),
			'field_delete_failed'             => array( 'error', __( 'That field could not be deleted.', 'letterrip' ) ),
			'subscriber_added'                => array( 'success', __( 'Subscriber added.', 'letterrip' ) ),
			'subscriber_added_typo'           => array( 'warning', __( 'Subscriber added. The address looks like a typo of {fix}. Edit the subscriber to fix it.', 'letterrip' ) ),
			'subscriber_added_pending'        => array( 'warning', __( 'Subscriber added as pending. To activate their subscription, select Subscribe in Bulk actions, or select Send confirmation for them to complete their subscription.', 'letterrip' ) ),
			'subscriber_added_pending_typo'   => array( 'warning', __( 'Subscriber added as pending. The address looks like a typo of {fix}. Edit the subscriber to fix it. To activate their subscription, select Subscribe in Bulk actions, or select Send confirmation for them to complete their subscription.', 'letterrip' ) ),
			'subscriber_updated_existing'     => array( 'success', __( 'Existing subscriber updated.', 'letterrip' ) ),
			'subscriber_edit_exists'          => array( 'warning', __( 'Another subscriber already has that address. Nothing was saved.', 'letterrip' ) ),
			'subscriber_invalid'              => array( 'error', __( 'The email address is not valid. Nothing was added.', 'letterrip' ) ),
			'subscriber_required'             => array( 'error', __( 'Complete all required fields and try again.', 'letterrip' ) ),
			'subscriber_edit_invalid'         => array( 'error', __( 'The email address is not valid. Nothing was saved.', 'letterrip' ) ),
			'subscriber_saved'                => array( 'success', __( 'Subscriber saved.', 'letterrip' ) ),
			'subscriber_saved_pending'        => array( 'warning', __( 'Subscriber saved. The address changed, so the status is pending until the new address is confirmed.', 'letterrip' ) ),
			'subscriber_save_failed'          => array( 'error', __( 'The subscriber could not be saved. Nothing was changed.', 'letterrip' ) ),
			'subscriber_unsub_done'           => array( 'success', __( 'Subscriber unsubscribed. No newsletters will be sent to this address.', 'letterrip' ) ),
			'subscriber_already_unsubscribed' => array( 'warning', __( 'That subscriber is already unsubscribed. Nothing was changed.', 'letterrip' ) ),
			'subscriber_merged'               => array( 'warning', __( 'That address was merged into this contact. Nothing was added. To use the address again, undo the merge.', 'letterrip' ) ),
			'nl_saved_feed'                   => array( 'warning', __( 'Newsletter saved, but a feed could not be read. Its block keeps the items from the last save. Check the feed address and save again.', 'letterrip' ) ),
			'merge_done'                      => array( 'success', __( 'Contacts merged. To separate them again, select Undo merge.', 'letterrip' ) ),
			'merge_undone'                    => array( 'success', __( 'Merge undone. Both contacts are back.', 'letterrip' ) ),
			'merge_undone_opted_out'          => array( 'warning', __( 'Merge undone. The person unsubscribed after the merge, so both contacts are unsubscribed.', 'letterrip' ) ),
			'merge_pick_two'                  => array( 'warning', __( 'Select two contacts, then select Merge. Nothing was changed.', 'letterrip' ) ),
			'merge_tags_long'                 => array( 'error', __( 'The combined tags are too long to save. Select the tags of one contact. Nothing was changed.', 'letterrip' ) ),
			'merge_failed'                    => array( 'error', __( 'The merge could not be saved. Nothing was changed. Try again.', 'letterrip' ) ),
			'merge_missing'                   => array( 'error', __( 'That merge was not found. Nothing was changed.', 'letterrip' ) ),
			'merge_undo_order'                => array( 'warning', __( 'A newer merge includes this contact. Undo that one first. Nothing was changed.', 'letterrip' ) ),
			'merge_undo_used'                 => array( 'error', __( 'The merge can’t be undone, because the old address is in use again. Nothing was changed.', 'letterrip' ) ),
			'subscriber_deleted'              => array( 'success', __( 'Subscriber deleted.', 'letterrip' ) ),
			'subscriber_missing'              => array( 'error', __( 'That subscriber was not found. Nothing was deleted.', 'letterrip' ) ),
			'csv_done_typos'                  => array( 'warning', /* translators: numbers are counts. */ __( 'CSV import finished. Added: %1$d. Skipped as duplicates: %2$d. Skipped as invalid: %3$d. Possible typos in the domain: %4$d. Search the Subscribers list for the domain to check them.', 'letterrip' ) ),
			'text_done_typos'                 => array( 'warning', /* translators: numbers are counts. */ __( 'Email list import finished. Added: %1$d. Skipped as duplicates: %2$d. Skipped as invalid: %3$d. Possible typos in the domain: %4$d. Search the Subscribers list for the domain to check them.', 'letterrip' ) ),
			'csv_done'                        => array( 'success', /* translators: numbers are counts. */ __( 'CSV import finished. Added: %1$d. Skipped as duplicates: %2$d. Skipped as invalid: %3$d.', 'letterrip' ) ),
			'text_done'                       => array( 'success', /* translators: numbers are counts. */ __( 'Email list import finished. Added: %1$d. Skipped as duplicates: %2$d. Skipped as invalid: %3$d.', 'letterrip' ) ),
			'text_empty'                      => array( 'error', __( 'No email addresses were found in the text. Nothing was imported.', 'letterrip' ) ),
			'csv_empty'                       => array( 'error', __( 'The CSV file was empty or could not be read. Nothing was imported.', 'letterrip' ) ),
			'nl_saved'                        => array( 'success', __( 'Newsletter saved.', 'letterrip' ) ),
			'nl_save_failed'                  => array( 'error', __( 'The subject is required. The newsletter was not saved.', 'letterrip' ) ),
			'nl_version_restored'             => array( 'success', __( 'Version restored. Preview the newsletter again before you send it.', 'letterrip' ) ),
			'nl_version_failed'               => array( 'error', __( 'That version could not be restored. Nothing was changed.', 'letterrip' ) ),
			'nl_restored'                     => array( 'success', __( 'Newsletter restored from the trash.', 'letterrip' ) ),
			'nl_trashed'                      => array( 'success', __( 'Newsletter moved to the trash.', 'letterrip' ) ),
			'nl_duplicated'                   => array( 'success', __( 'Newsletter duplicated as a new draft.', 'letterrip' ) ),
			'nl_reopened'                     => array( 'success', __( 'Newsletter reopened as a draft. Edit it, preview it, and send it again. It goes to every subscriber again.', 'letterrip' ) ),
			'nl_reopen_failed'                => array( 'error', __( 'Only a sent newsletter can be reopened. Nothing was changed.', 'letterrip' ) ),
			'nl_missing'                      => array( 'error', __( 'That newsletter was not found.', 'letterrip' ) ),
			'nl_locked'                       => array( 'error', __( 'A newsletter that is scheduled, sending, or sent cannot be changed.', 'letterrip' ) ),
			'nl_scheduled'                    => array( 'success', __( 'Newsletter scheduled. The send time is shown below. It cannot be edited until the schedule is cancelled.', 'letterrip' ) ),
			'nl_schedule_cancelled'           => array( 'success', __( 'Schedule cancelled. The newsletter is a draft again.', 'letterrip' ) ),
			'nl_schedule_past'                => array( 'error', __( 'The send time must be at least a minute from now. Nothing was scheduled.', 'letterrip' ) ),
			'nl_schedule_invalid'             => array( 'error', __( 'Select a valid date and time. If the time happens twice, select an option under Daylight Saving Time.', 'letterrip' ) ),
			'nl_schedule_failed'              => array( 'error', __( 'The schedule could not be saved. Nothing was changed.', 'letterrip' ) ),
			'nl_not_scheduled'                => array( 'error', __( 'That newsletter is not scheduled. Nothing was changed.', 'letterrip' ) ),
			'nl_is_scheduled'                 => array( 'error', __( 'This newsletter is scheduled. Cancel the schedule first. Nothing was sent or changed.', 'letterrip' ) ),
			'sender_id_done'                  => array( 'success', /* translators: numbers are counts. */ __( 'Sender ID check finished. Records found: %1$d. Not found: %2$d. Could not check: %3$d. The results are below the button.', 'letterrip' ) ),
			'sender_id_nodomain'              => array( 'error', __( 'No sender domain was found. Save a From email address first. Nothing was checked.', 'letterrip' ) ),
			'reason_saved'                    => array( 'success', __( 'The reason is saved. The address stays unsubscribed.', 'letterrip' ) ),
			'reason_none'                     => array( 'warning', __( 'Choose a reason first. Nothing was saved.', 'letterrip' ) ),
			'reason_bad'                      => array( 'error', __( 'This link is not valid or has expired. Nothing was saved.', 'letterrip' ) ),
			'reason_note_required'            => array( 'warning', __( 'Enter a reason in the Reason details field.', 'letterrip' ) ),
			'reason_failed'                   => array( 'error', __( 'The reason could not be saved. Try again later.', 'letterrip' ) ),
			'resub_sent'                      => array( 'success', __( 'Check the inbox for a confirmation email. The subscription starts after the link in it is confirmed.', 'letterrip' ) ),
			'resub_bad'                       => array( 'error', __( 'This link is not valid or the address is not unsubscribed. Nothing was changed.', 'letterrip' ) ),
			'resub_busy'                      => array( 'error', __( 'Too many messages went out in the last hour. Try again later. Nothing was changed.', 'letterrip' ) ),
			'resub_failed'                    => array( 'error', __( 'The confirmation email could not be sent. Try again later. The address stays unsubscribed.', 'letterrip' ) ),
			'nl_sent_batch'                   => array( 'success', /* translators: numbers are counts. */ __( 'Sending in progress. Sent: %1$d of %2$d.', 'letterrip' ) ),
			'nl_done'                         => array( 'success', /* translators: numbers are counts. */ __( 'Newsletter sent to %1$d subscribers.', 'letterrip' ) ),
			'nl_delivery_failed'              => array( 'warning', __( 'Delivery ended with failures or an empty audience. Open the newsletter for the send totals.', 'letterrip' ) ),
			'nl_progress_error'               => array( 'error', __( 'The send state could not be saved. Check the newsletter and mail logs before retrying.', 'letterrip' ) ),
			'nl_retry'                        => array( 'warning', __( 'A message failed temporarily. Sending will retry automatically.', 'letterrip' ) ),
			'nl_resume_failed'                => array( 'error', __( 'The next send job could not be scheduled. Check WordPress cron or use Continue sending now.', 'letterrip' ) ),
			'nl_paused'                       => array( 'warning', __( 'Sending is paused. A message already with the mail service may still finish.', 'letterrip' ) ),
			'nl_resumed'                      => array( 'success', __( 'Sending resumed.', 'letterrip' ) ),
			'nl_busy'                         => array( 'warning', __( 'A send task is already running. Refresh to check its progress.', 'letterrip' ) ),
			'mail_hour_cap'                   => array( 'warning', __( 'The email could not be sent now. Check the hourly limit and try again.', 'letterrip' ) ),
			'import_upload_failed'            => array( 'error', __( 'The file could not be uploaded. Choose a valid file no larger than 2 MB.', 'letterrip' ) ),
			'nl_not_previewed'                => array( 'error', __( 'Preview the newsletter before sending. Nothing was sent.', 'letterrip' ) ),
			'nl_check_failed'                 => array( 'error', __( 'Fix the problems listed above the Send button. Nothing was sent.', 'letterrip' ) ),
			'nl_web_published'                => array( 'success', __( 'Newsletter published on the web.', 'letterrip' ) ),
			'nl_web_removed'                  => array( 'success', __( 'Newsletter removed from the web.', 'letterrip' ) ),
			'nl_web_failed'                   => array( 'error', __( 'The newsletter could not be changed on the web. Only a sent newsletter can be published. Nothing was changed.', 'letterrip' ) ),
			'nl_draft_post_failed'            => array( 'error', __( 'That post could not be turned into a draft. Only a published post with a title can be used. No newsletter was created.', 'letterrip' ) ),
			'weekly_draft_ready'              => array( 'warning', __( 'A weekly draft is ready for review.', 'letterrip' ) ),
			'nl_no_recipients'                => array( 'error', __( 'No subscribers to send to. Nothing was sent or scheduled.', 'letterrip' ) ),
			'nl_hour_cap'                     => array( 'warning', /* translators: numbers are counts. */ __( 'Sending paused at the hourly limit. Sent so far: %1$d of %2$d. Send again later to continue.', 'letterrip' ) ),
			'send_one_sent'                   => array( 'success', __( 'Newsletter sent to that address.', 'letterrip' ) ),
			'send_one_added'                  => array( 'success', __( 'Newsletter sent. The address was added as pending. To subscribe them, select Send confirmation on the Subscribers tab.', 'letterrip' ) ),
			'send_one_invalid'                => array( 'error', __( 'The email address is not valid. Nothing was sent.', 'letterrip' ) ),
			'send_one_blocked'                => array( 'error', __( 'That address has unsubscribed or bounced. Nothing was sent.', 'letterrip' ) ),
			'send_one_merged'                 => array( 'error', __( 'That address was merged into another subscriber. Nothing was sent.', 'letterrip' ) ),
			'send_one_failed'                 => array( 'error', __( 'The newsletter was not sent. Check the mail error under Settings.', 'letterrip' ) ),
			'test_sent'                       => array( 'success', __( 'Test message sent to the address of the signed-in user.', 'letterrip' ) ),
			'test_sent_to'                    => array( 'success', __( 'Test message sent to the typed address. Check that inbox (and the spam folder).', 'letterrip' ) ),
			'test_to_invalid'                 => array( 'error', __( 'The email address is not valid. No test message was sent.', 'letterrip' ) ),
			'test_message_sent'               => array( 'success', __( 'Test message sent. Check that inbox (and the spam folder).', 'letterrip' ) ),
			'test_message_invalid'            => array( 'error', __( 'The email address is not valid. No test message was sent.', 'letterrip' ) ),
			'test_failed'                     => array( 'error', __( 'The test message could not be sent. Check the mail settings.', 'letterrip' ) ),
			'settings_confirm_url_missing'    => array( 'error', __( 'The confirmation email needs the {confirm_url} tag. The settings were not saved.', 'letterrip' ) ),
			'settings_webhook_invalid'        => array( 'error', __( 'Enter up to 5 webhook addresses, one per line. Each one must start with https:// and use a host name. Nothing was saved.', 'letterrip' ) ),
			'settings_saved'                  => array( 'success', __( 'Newsletter settings saved.', 'letterrip' ) ),
			'unsubscribed'                    => array( 'success', __( 'This address is unsubscribed and will not receive more newsletters.', 'letterrip' ) ),
			'unsubscribe_bad'                 => array( 'error', __( 'This unsubscribe link is not valid or has expired.', 'letterrip' ) ),
			'signup_check'                    => array( 'success', __( 'If this address needs confirmation, an email will follow. Open its link and confirm to subscribe.', 'letterrip' ) ),
			'signup_done'                     => array( 'success', __( 'The signup is saved. The newsletter will arrive at this address.', 'letterrip' ) ),
			'signup_invalid'                  => array( 'error', __( 'The email address is not valid. Nothing was saved.', 'letterrip' ) ),
			'nl_web_corrected'                => array( 'success', __( 'The web page is corrected. Nothing was mailed.', 'letterrip' ) ),
			'signup_consent'                  => array( 'error', __( 'Select each consent box and try again. Nothing was saved.', 'letterrip' ) ),
			'signup_required'                 => array( 'error', __( 'Complete all required fields and try again. Nothing was saved.', 'letterrip' ) ),
			'signup_throttled'                => array( 'warning', __( 'Too many signups came from this connection. Wait a few minutes and try again. Nothing was saved.', 'letterrip' ) ),
			'signup_spam'                     => array( 'error', __( 'The spam check failed. Nothing was saved.', 'letterrip' ) ),
			'signup_expired'                  => array( 'error', __( 'The form expired. Reload the page and try again. Nothing was saved.', 'letterrip' ) ),
			'confirmed'                       => array( 'success', __( 'The subscription is confirmed. The newsletter will arrive at this address.', 'letterrip' ) ),
			'confirm_bad'                     => array( 'error', __( 'This confirmation link is invalid or has expired. Use the signup form to request a new email.', 'letterrip' ) ),
			'confirm_sent'                    => array( 'success', /* translators: numbers are counts. */ __( 'Sent %1$d confirmation emails. %2$d didn\'t need one. %3$d weren\'t sent (the limit is 20 per click).', 'letterrip' ) ),
			'subscribed_marked'               => array( 'success', /* translators: numbers are counts. */ __( 'Subscribed %1$d. Skipped %2$d (only pending and imported subscribers can be subscribed).', 'letterrip' ) ),
			'confirm_none'                    => array( 'warning', __( 'Select at least one subscriber first. Nothing was sent.', 'letterrip' ) ),
			'confirm_failed'                  => array( 'error', __( 'The confirmation emails couldn\'t be sent. Check the mail settings.', 'letterrip' ) ),
			'confirm_partial'                 => array( 'warning', /* translators: numbers are counts. */ __( 'Sent %1$d confirmation emails. %2$d failed or hit the rate limit. Skipped %3$d.', 'letterrip' ) ),
			'bulk_none'                       => array( 'warning', __( 'Select at least one subscriber first. Nothing was changed.', 'letterrip' ) ),
			'bulk_bounced'                    => array( 'success', /* translators: numbers are counts. */ __( 'Marked %1$d as bounced. Skipped %2$d (already bounced or unsubscribed).', 'letterrip' ) ),
			'bulk_unsubscribed'               => array( 'success', /* translators: numbers are counts. */ __( 'Unsubscribed %1$d. Skipped %2$d (already unsubscribed).', 'letterrip' ) ),
			'bulk_pending'                    => array( 'success', /* translators: numbers are counts. */ __( 'Marked %1$d as pending. Skipped %2$d (not subscribed, or bounced). No email was sent. To mail the confirmation link, select Send confirmation.', 'letterrip' ) ),
			'bulk_deleted'                    => array( 'success', /* translators: numbers are counts. */ __( 'Deleted %1$d. %2$d weren\'t found.', 'letterrip' ) ),
			'bulk_tag_added'                  => array( 'success', /* translators: numbers are counts. */ __( 'Tag added for %1$d. %2$d already had it. %3$d were skipped (the tag list is full).', 'letterrip' ) ),
			'bulk_tag_removed'                => array( 'success', /* translators: numbers are counts. */ __( 'Tag removed for %1$d. %2$d didn\'t have it.', 'letterrip' ) ),
			'bulk_tag_missing'                => array( 'error', __( 'Type a tag first. Nothing was changed.', 'letterrip' ) ),
			'bounce_list_done'                => array( 'success', /* translators: numbers are counts. */ __( 'Marked %1$d as bounced. Skipped %2$d (already bounced or unsubscribed). %3$d weren\'t found on the list.', 'letterrip' ) ),
			'bounce_list_empty'               => array( 'error', __( 'No email addresses were found in the text. Nothing was changed.', 'letterrip' ) ),
			'tpl_saved'                       => array( 'success', __( 'Template saved.', 'letterrip' ) ),
			'tpl_from_newsletter'             => array( 'success', __( 'Template added from the newsletter. Change its name or text below.', 'letterrip' ) ),
			'tpl_deleted'                     => array( 'success', __( 'Template deleted. Newsletters that used it keep their text.', 'letterrip' ) ),
			'tpl_from_row'                    => array( 'success', __( 'Saved as a template. Change its name or text below.', 'letterrip' ) ),
			'tpl_missing'                     => array( 'error', __( 'That template was not found. Nothing was changed.', 'letterrip' ) ),
			'tpl_name_missing'                => array( 'error', __( 'The template needs a name. Nothing was saved.', 'letterrip' ) ),
			'tpl_limit'                       => array( 'error', __( 'The limit of 50 templates is reached. Delete one first. Nothing was saved.', 'letterrip' ) ),
			'pref_saved'                      => array( 'success', __( 'Preferences saved.', 'letterrip' ) ),
			'pref_saved_address'              => array( 'success', __( 'Preferences saved. A confirmation link was sent to the new address. Newsletters keep going to the current address until the link is confirmed.', 'letterrip' ) ),
			'pref_address_mail_failed'        => array( 'warning', __( 'Preferences saved. The confirmation link could not be sent to the new address, so the address did not change.', 'letterrip' ) ),
			'pref_address_invalid'            => array( 'error', __( 'The new email address is not valid. Nothing was saved.', 'letterrip' ) ),
			'pref_address_exists'             => array( 'warning', __( 'Another subscriber already has that address. Nothing was saved.', 'letterrip' ) ),
			'pref_pause_invalid'              => array( 'error', __( 'Select a pause date in the future, within one year. Nothing was saved.', 'letterrip' ) ),
			'pref_failed'                     => array( 'error', __( 'The preferences could not be saved. Try again later.', 'letterrip' ) ),
			'pref_bad'                        => array( 'error', __( 'This preferences link is not valid. Nothing was changed.', 'letterrip' ) ),
			'address_changed'                 => array( 'success', __( 'The address is changed. Newsletters now go to the new address.', 'letterrip' ) ),
			'address_exists'                  => array( 'warning', __( 'Another subscriber already has that address. Nothing was changed.', 'letterrip' ) ),
			'address_bad'                     => array( 'error', __( 'This address link is not valid or has expired. Nothing was changed.', 'letterrip' ) ),
			'forbidden'                       => array( 'error', __( 'The request was refused because the security check failed. Nothing was changed.', 'letterrip' ) ),
		);
	}

	/** Type and text for the front end, for the signup form. @return array{type: string, text: string}|null */
	public static function plain( $code, array $args = array() ) {
		$cat = self::catalog();
		if ( ! isset( $cat[ $code ] ) ) {
			return null;
		}
		list( $type, $text ) = $cat[ $code ];
		return array(
			'type' => $type,
			'text' => vsprintf( $text, array_map( 'intval', array_pad( array_values( $args ), 4, 0 ) ) ),
		);
	}

	/** @return array{type: string, html: string}|null */
	public static function build( $code, array $args = array(), $fix = '' ) {
		$cat = self::catalog();
		if ( ! isset( $cat[ $code ] ) ) {
			return null;
		}
		list( $type, $text ) = $cat[ $code ];
		$text                = str_replace( '{fix}', (string) $fix, vsprintf( $text, array_map( 'intval', array_pad( array_values( $args ), 4, 0 ) ) ) );
		return array(
			'type' => $type,
			'html' => '<div class="notice notice-' . $type . ' inline is-dismissible" role="' . ( 'error' === $type ? 'alert' : 'status' ) . '"><p>' . htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ) . '</p></div>',
		);
	}

	/** Query values for a redirect: rcn plus n1..n3 counts. */
	public static function query( $code, array $counts = array() ) {
		$q = array( self::PARAM => $code );
		foreach ( array_values( $counts ) as $i => $n ) {
			$q[ 'n' . ( $i + 1 ) ] = (int) $n;
		}
		return $q;
	}

	/** The notice a page prints, from the request's query values. Empty when there is none. */
	public static function from_request( array $get ) {
		if ( empty( $get[ self::PARAM ] ) ) {
			return '';
		}
		$n = self::build(
			(string) $get[ self::PARAM ],
			array(
				isset( $get['n1'] ) ? $get['n1'] : 0,
				isset( $get['n2'] ) ? $get['n2'] : 0,
				isset( $get['n3'] ) ? $get['n3'] : 0,
				isset( $get['n4'] ) ? $get['n4'] : 0,
			),
			isset( $get['fix'] ) && is_string( $get['fix'] ) ? LetterRip_Rules::normalize_email( $get['fix'] ) : ''
		);
		return $n ? $n['html'] : '';
	}
}
