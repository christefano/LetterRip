=== LetterRip ===
Contributors: christefano
Tags: newsletter, email, subscribers, mailing list
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Write and send email newsletters, manage subscribers, and publish signup forms in WordPress.

== Description ==

LetterRip is a newsletter plugin that keeps your list and your issues in your own WordPress database.

* Issue editor with starter templates, reusable templates, HTML and plain-text previews, and test sends.
* Pre-send checks, a preview as a chosen subscriber, and scheduled sends in rate-limited batches.
* Signup block and shortcode with confirmation emails, custom fields, topic tags, and optional welcome and goodbye emails.
* Preferences page where subscribers select topics, pause delivery, or change their email address.
* Publish chosen issues on the web with a searchable archive.
* Insert recent posts and events from The Events Calendar.
* CSV import and export, and WordPress privacy export and erase.
* Optional open and click tracking, off by default.

LetterRip sends through WordPress mail (`wp_mail()`) and uses WP-Cron for scheduling. Use an SMTP or mail-API plugin for reliable delivery.

== Installation ==

1. Upload the LetterRip ZIP under Plugins > Add New Plugin > Upload Plugin, then activate it.
2. Open LetterRip > Settings to configure the sender, hourly limit, and email footer.
3. Add the LetterRip signup block or the [letterrip_signup] shortcode to a page.

== Frequently Asked Questions ==

= Why is a subscriber missing from the recipient count? =

Only subscribed addresses in the selected audience get an issue. Check the subscriber's status, their tags, and any exclusion tag.

= Why did a send pause? =

The hourly cap includes issue emails, test messages, and confirmation messages. When the cap is reached, LetterRip uses WP-Cron to resume. Settings shows the recent send count and the last WordPress mail error.

= Why is a message missing from the inbox? =

A successful send means WordPress accepted the message for delivery. Check your mail transport's logs and the recipient's spam folder.

= How do I erase a subscriber's data? =

Go to Tools > Erase Personal Data. LetterRip erases the matching subscriber record.

== Screenshots ==

1. add-newsletter.jpg: The issue editor for a new issue.
2. add-subscriber.jpg: The form for adding a subscriber.
3. fields.jpg: The Fields tab for custom subscriber fields.
4. import.jpg: The CSV import screen.
5. newsletters.jpg: The list of issues.
6. settings.jpg: The Settings screen.
7. signup-block-editor.jpg: The signup block in the block editor.
8. subscribers.jpg: The subscriber list.
9. templates.jpg: The reusable templates screen.

== Changelog ==

= 1.0.0 =
* First standalone release.
