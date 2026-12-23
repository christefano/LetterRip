=== LetterRip ===
Contributors: christefano
Tags: newsletter, email, subscribers, mailing list
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Write and send email newsletters, manage subscribers, and publish signup forms in WordPress.

== Description ==

LetterRip is a powerful WordPress plugin for writing and sending email newsletters to your subscribers. It sends through your site's existing mail setup, there's no new newsletter platform to sign up for, and your newsletters and subscribers belong to you.

You can manage subscribers, create custom fields, collect signups with double-confirmation, import and export lists, use tags and exclusions for sending, manage contacts through a REST API, use webhooks, and check your domain's SPF, DKIM, and DMARC entries.

= Writing and sending =

* Rich-text newsletter editor with starter templates, reusable custom templates, email designs, and an editable footer.
* Save any sent or draft newsletter as a reusable template. Choose from 10 email layouts, or paste your own branded HTML into the editor's **Code** tab (**Text** in older WordPress versions) and save it as a template.
* Insert recent posts and events from The Events Calendar. Create a draft from any published post.
* Optional weekly draft built from the last 7 days of posts and the next 14 days of events.
* Block editor to drag text, buttons, posts, events, RSS feeds, social links, and footer text into any order you want. HTML drafts still open in the standard editor.
* HTML and plain-text previews, test sends, and a preview as a chosen subscriber.
* Revisions of each draft (the newest 50). Compare one with the current draft and restore its subject, message, layout, and footer.
* Pre-send checks for unresolved placeholders, broken links, and images without alt text. A count shows who's left out of a send (and why).
* Immediate or scheduled delivery in rate-limited batches. Temporary failures are retried. A late WP-Cron run shows a warning and a Site Health result.
* Daylight Saving Time support.
* Send a sent newsletter to one person who missed it.
* Duplicate a newsletter and edit the copy. The original keeps its counts and report.
* Optional UTM campaign tags on links to your own site.

= Subscribers =

* Signup block and shortcode with optional name, phone, custom fields, and topic tags. Email confirmation is on by default.
* Welcome email, latest-newsletter email, and goodbye email (all off by default).
* Subscriber tags for targeting or excluding parts of your list. Custom fields. CSV and plain-text imports. CSV export.
* Preferences page where subscribers select topics, pause delivery until a date, update their details, turn tracking off, or change their email address. Show it on your own page with `[letterrip_preferences]`.
* Edit the text of the confirmation, welcome, and goodbye emails.
* Signup from the registration form, WooCommerce checkout, Contact Form 7, or a classic widget (the first three are opt-in and unchecked).
* Records how and when each subscriber opted in, with the consent wording and the signup source.
* Unsubscribe links, unsubscribe reasons, and bounce notes.
* Merge two contacts. Compare them side by side, choose the values to keep, and undo the merge later. An unsubscribe on either contact is kept.

= Web and reporting =

* Publish chosen newsletters on the web, with an archive page, archive block, `[letterrip_archive]` shortcode, and searchable text.
* Optional open and click tracking (off by default) with a retention period.
* Reports tab with open and click rates, delivery failures, unsubscribes, bounces, top links, growth by month, active and inactive readers, signup sources, unsubscribe reasons, and CSV export.

= Connecting other software =

* REST API to add, update, and unsubscribe contacts. Administrators sign in with an Application Password.
* Signed webhooks for subscribes, unsubscribes, and finished newsletters. Nothing is sent until you add an address.

= Privacy and care of your data =

* Export and erase through WordPress's privacy tools.
* Data stays in your WordPress database. Nothing is sent to a LetterRip service (there isn't one!).
* Confirmation prompts on destructive actions, a Trash view with Restore, and a translatable interface.

= Requirements =

* WordPress 6.7 or later and PHP 7.4 or later.
* A working WordPress mail transport. LetterRip uses `wp_mail()` (including any SMTP plugin set up for the site).
* Working WP-Cron for scheduled delivery and automatic batch resumption.

= Usage =

1. **Set the sender and footer.** Open **Settings** and enter **From name** and **From email address**. Add your contact or organization details under **Email footer**. LetterRip copies that footer into each new newsletter. You can edit or clear it for that newsletter. Changes to the default apply only to new newsletters. LetterRip adds the unsubscribe link for you.
2. **Build your subscriber list.** Insert the **LetterRip signup** block or use `[letterrip_signup]`. The shortcode also accepts `first_name="1"`, `last_name="1"`, `phone="1"`, and a custom `button` label. To bring in an existing list, go to **Import** and upload a CSV or paste email addresses. The CSV columns are `email`, `first_name`, `last_name`, `phone`, and `tags`. Mark consent only for people who already agreed to get the newsletter.
3. **Create a newsletter.** Select **Add newsletter** and choose a template. Write the message and choose an **Email layout**. Select a tag under **Send to** or **Except tag** if you need one. Select **Save newsletter**.
4. **Preview and send.** Check both email formats and send a test to your own inbox. Then send the newsletter from the preview or schedule it (LetterRip uses the site's time zone). The newsletter list shows send progress. Open a sending newsletter to pause, resume, or refresh it. Temporary relay failures are retried up to three attempts in total. Newsletters with failed deliveries finish as Failed or Partially sent.
5. **Send it to one person.** Open a sent newsletter and go to **Send to one person**. Enter the address of a new subscriber who missed it, or of someone who has not signed up yet. A new address is added as pending, so it gets no other newsletters. Unsubscribed and bounced addresses are refused.

= Signup shortcode options =

These options go on `[letterrip_signup]`.

* `layout="inline"` puts the fields and the button on one row. Labels move inside the fields.
* `fields="first_name,email"` sets which fields show and their order. Custom field keys work too.
* `topic_choices="Events,News"` lets the reader check topics. Each checked topic becomes a tag.
* `consent="I agree to get the newsletter."` adds a required box. Separate two or more boxes with `|`. LetterRip saves the wording with the subscriber.
* `redirect="/thanks/"` sends the reader to a page on this site after signup.

To arrange the form yourself, place each field between the opening and closing shortcodes:

```
[letterrip_signup]
[letterrip_signup_field name="first_name"]
[letterrip_signup_field name="email"]
[letterrip_signup_field name="button"]
[/letterrip_signup]
```

= Widgets, contact forms, and checkout =

* Classic themes get a **LetterRip newsletter signup** widget with a full or compact layout.
* Add `[letterrip_optin]` to a Contact Form 7 form. The box starts unchecked.
* Turn on the WooCommerce checkout box under **Settings**. Add tag rules to tag buyers by product or category.
* Turn on the registration form box under **Settings** to let new users subscribe when they create an account.

= Web page corrections and returning readers =

* Open a published newsletter on your site and select **Edit edition** in the top bar. The correction changes the web page only.
* **Reports** counts first-time and returning readers apart.

= REST API =

Other software can add, update, and unsubscribe contacts at `/wp-json/letterrip/v1/`. Create an Application Password under **Users > Profile** for an administrator, and use it to sign in.

* `POST /subscribers` adds a contact. Send `email`, and optionally `first_name`, `last_name`, `phone`, `tags`, and `custom_fields`. A new address gets the confirmation email (unless you turned confirmation off).
* `PATCH /subscribers/{id}` updates any of those fields except `email`. The tags you send replace the tags on the record.
* `POST /subscribers/unsubscribe` takes an `email` or an `id`.

An unsubscribed address stays unsubscribed until the reader confirms from their inbox. A bounced address is refused. Each account can make 60 requests a minute.

= Webhooks =

Go to **Settings > Webhooks** and enter the `https` address of each service that should hear from your site. LetterRip sends it a JSON message when someone subscribes, when someone unsubscribes, and when a newsletter finishes sending. Nothing is sent until you add an address.

Subscriber messages have the contact's id, email address, status, and signup source. Names, notes, and unsubscribe links are never included. A failed message is tried again over the next 15 hours (six tries in all).

To check that a message came from your site, compute the HMAC-SHA256 of the `t` value, a period, and the request body. Use the signing secret from **Settings** as the key, and compare the result to `v1` in the `X-LetterRip-Signature` header.

= Data and privacy =

LetterRip stores subscribers, newsletters, and optional activity in its own tables. They're `letterrip_newsletter_subscribers`, `letterrip_newsletters`, `letterrip_newsletter_events`, `letterrip_newsletter_revisions`, `letterrip_subscriber_merges` (a copy of each merged contact, for undo), and `letterrip_webhook_deliveries` (ids and results only, no addresses). WordPress adds its site table prefix. Settings, reusable templates, and send bookkeeping use `letterrip_`-prefixed options and transients.

Open and click tracking is off by default. If you turn it on, emails use an image request to estimate opens. Link redirects count clicks. Turning tracking off stops new tracking records. Delivery failures, welcome emails, latest-newsletter emails, and returning readers are still saved. Links in newsletters you already sent still open their original destinations. Set a retention period in **Settings** to expire old opens and clicks.

**Tools > Export Personal Data** includes subscriber records and paginated activity. **Tools > Erase Personal Data** erases the matching subscriber record.

Backups need their own retention policy. After you restore a backup, reapply any erasure requests made since.

= GDPR =

If your readers are in the EU or UK, GDPR compliance is up to how you configure LetterRip in its settings. LetterRip stores and sends their data for you, and it does not share that data with anyone else.

**Consent.** Mark consent only for people who agreed to get the newsletter. LetterRip keeps the date, the source, and the consent wording with each address. Turn on email confirmation so each address proves its owner agreed.

**Withdrawal.** Every newsletter has an unsubscribe link. An unsubscribed address gets no more newsletters until it confirms a new request.

**Access and erasure.** Use **Tools > Export Personal Data** to answer access requests. Use **Tools > Erase Personal Data** to erase a person's subscriber record.

**Tracking.** Open and click tracking is off by default. Turn it on only if your readers have agreed to it.

**Retention.** Set a retention period for open and click records in **Settings**. Consent and delivery records stay until you erase them, so set your own rule for how long to keep them and manually delete old contacts or through the privacy tools.

**Mail service.** LetterRip sends through your site's mail setup. Your mail provider receives subscribers' addresses and message content, so check that provider's data processing terms and where it stores data.

= Uninstall =

Deactivation clears the send and webhook jobs and keeps subscriber and newsletter data. Deleting the plugin keeps that data too (by default). Turn on **Delete newsletter data** in **LetterRip > Settings** before you delete the plugin. That drops its tables and removes saved settings, templates, and the published web pages of newsletters. Scheduled jobs are removed when you delete the plugin (with the setting on or off).

== Installation ==

1. In WordPress, go to **Plugins > Add Plugin > Upload Plugin** and select the LetterRip ZIP. For a manual installation, extract the `letterrip` folder into `wp-content/plugins/`.
2. Activate **LetterRip**. Activation creates the plugin's database tables. On multisite, activate it on each site that uses it.
3. Open **LetterRip > Settings**. Confirm **From name**, **From email address**, and **Newsletter emails per hour**. Send a test message before you mail subscribers.
4. Set up WordPress permalinks in **Settings > Permalinks**, and optionally use something like [Permalink Manager](https://wordpress.org/plugins/permalink-manager/) (recommended).

== Frequently Asked Questions ==

= Why is a subscriber missing from the recipient count? =

Only subscribed addresses in the selected audience get a newsletter. Check the subscriber's status, their tags, and any exclusion tag. Imported addresses without recorded consent can confirm through the signup form.

= Why did a send pause? =

The hourly cap includes newsletter emails, test messages, and confirmation messages. When the cap is reached, LetterRip uses WP-Cron to resume. **Settings** shows the recent send count and the last WordPress mail error (if there is one).

= Why is a message missing from the inbox? =

A successful send means WordPress accepted the message for delivery. Check your mail transport's logs and the recipient's spam folder. The sender checks in **Settings** can look up SPF, DKIM, and DMARC records for your sender domain.

= How do I erase a subscriber's data? =

Go to Tools > Erase Personal Data. LetterRip erases the matching subscriber record.

== Screenshots ==

1. add-newsletter.jpg: The editor for a new newsletter.
2. add-subscriber.jpg: The form for adding a subscriber.
3. fields.jpg: The Fields tab for custom subscriber fields.
4. import.jpg: The CSV import screen.
5. newsletters.jpg: The list of newsletters.
6. settings.jpg: The Settings screen.
7. signup-block-editor.jpg: The signup block in the block editor.
8. subscribers.jpg: The subscriber list.
9. templates.jpg: The reusable templates screen.
10. newsletter-send-one-person.jpg: Sending a sent newsletter to one person.
11. reports-growth.jpg: Growth by month on the Reports tab.

== Changelog ==

= 1.1.1 =

* Replace "Edit and resend" with "Duplicate", which opens the copy in the editor. The sent newsletter and its counts are no longer reset.
* "Restore as sent" repairs a newsletter that "Edit and resend" turned back into a draft.

= 1.1.0 =

* Build a newsletter from blocks.
* Revisions: restore an earlier version of a draft.
* Merge duplicate contacts, and undo a merge.
* REST API: add, update, and unsubscribe contacts.
* Send signed webhooks for subscribes, unsubscribes, and finished newsletters.
* Correct the web page of a sent newsletter.
* Reopen a sent newsletter to edit and resend it.
* Send a sent newsletter to one person (a late or new contact).
* Sign people up with widgets, Contact Form 7, or checkout.
* Set the layout, field order, topics, and consent text of the signup shortcode.
* Drag images to resize them in the message editor.
* Enter a send date with the WordPress date picker.
* Links to Newsletters, Subscribers, and Settings on the WordPress Plugins page.
* Align the "Preview" button with "Save newsletter".
* Chess-specific leftovers are removed.
* Fix paragraphs that ran together in sent mail.
* Keep the opens and clicks report on a reopened newsletter.
* "Open" shows the newsletter as it looks when sent.
* A Reports tab lists the opens and clicks of each newsletter.
* Reports show rates, delivery failures, unsubscribes, bounces, top links, and growth by month.
* Export the reports as CSV.
* List active readers and how many of the last 5 newsletters each one opened.
* List the readers who opened none of the last 5 newsletters.
* Signup sources, returning readers, and unsubscribe reasons moved to the Reports tab.
* Fix the recipient count for scheduled sends.
* Fix the inline signup button so it stays with its fields.
* Links in delivered mail keep their destinations after a newsletter is reopened and edited.
* A deleted subscriber's links still open.
* Long accented names, subjects, and tags save.
* Paused subscribers aren't counted as recipients.
* Returning readers get the right activity labels.
* "Delete newsletter data" also removes web pages, scheduled jobs, and leftover settings.
* A site's own page at /newsletter/ shows.
* Daylight Saving Time options say "ends".

= 1.0.0 =

* First public release.
