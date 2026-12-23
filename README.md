# LetterRip

LetterRip is a powerful WordPress plugin for writing and sending email newsletters to your subscribers. It sends through your site's existing mail setup, there's no new newsletter platform to sign up for, and your newsletters and subscribers belong to you.

You can manage subscribers, create custom fields, collect signups with double-confirmation, import and export lists, use tags and exclusions for sending, manage contacts through a REST API, use webhooks, and check your domain's SPF, DKIM, and DMARC entries. The Features list below covers the rest.


## Features

**Writing and sending**

- Rich-text newsletter editor with starter templates, reusable custom templates, email designs, and an editable footer.
- Save any sent or draft newsletter as a reusable template. Choose from 10 email layouts, or paste your own branded HTML into the editor's **Code** tab (**Text** in older WordPress versions) and save it as a template.
- Insert recent posts and events from The Events Calendar. Create a draft from any published post.
- Optional weekly draft built from the last 7 days of posts and the next 14 days of events.
- Block editor to drag text, buttons, posts, events, RSS feeds, social links, and footer text into any order you want. HTML drafts still open in the standard editor.
- HTML and plain-text previews, test sends, and a preview as a chosen subscriber.
- Revisions of each draft (the newest 50). Compare one with the current draft and restore its subject, message, layout, and footer.
- Pre-send checks for unresolved placeholders, broken links, and images without alt text. A count shows who's left out of a send (and why).
- Immediate or scheduled delivery in rate-limited batches. Temporary failures are retried. A late WP-Cron run shows a warning and a Site Health result.
- Daylight Saving Time support.
- Send a sent newsletter to one person who missed it.
- Duplicate a newsletter and edit the copy. The original keeps its counts and report.
- Optional UTM campaign tags on links to your own site.

**Subscribers**

- Signup block and shortcode with optional name, phone, custom fields, and topic tags. Email confirmation is on by default.
- Welcome email, latest-newsletter email, and goodbye email (all off by default).
- Subscriber tags for targeting or excluding parts of your list. Custom fields. CSV and plain-text imports. CSV export.
- Preferences page where subscribers select topics, pause delivery until a date, update their details, turn tracking off, or change their email address. Show it on your own page with `[letterrip_preferences]`.
- Edit the text of the confirmation, welcome, and goodbye emails.
- Signup from the registration form, WooCommerce checkout, Contact Form 7, or a classic widget (the first three are opt-in and unchecked).
- Records how and when each subscriber opted in, with the consent wording and the signup source.
- Unsubscribe links, unsubscribe reasons, and bounce notes.
- Merge two contacts. Compare them side by side, choose the values to keep, and undo the merge later. An unsubscribe on either contact is kept.

**Web and reporting**

- Publish chosen newsletters on the web, with an archive page, archive block, `[letterrip_archive]` shortcode, and searchable text.
- Optional open and click tracking (off by default) with a retention period.
- Reports tab with open and click rates, delivery failures, unsubscribes, bounces, top links, growth by month, active and inactive readers, signup sources, unsubscribe reasons, and CSV export.

**Connecting other software**

- REST API to add, update, and unsubscribe contacts. Administrators sign in with an Application Password.
- Signed webhooks for subscribes, unsubscribes, and finished newsletters. Nothing is sent until you add an address.

**Privacy and care of your data**

- Export and erase through WordPress's privacy tools.
- Data stays in your WordPress database. Nothing is sent to a LetterRip service (there isn't one!).
- Confirmation prompts on destructive actions, a Trash view with Restore, and a translatable interface.


## How LetterRip compares to others

LetterRip sends through your site's WordPress mail setup. It doesn't provide mail delivery. Pair it with a transactional mail service (an SMTP or API plugin) for good deliverability, and check with your mail provider what your hourly rate limit is and if they consider consent-given, double-confirmation newsletter signups as marketing emails that may violate their policies.

| Feature | LetterRip | The Newsletter Plugin | MailPoet | Mail&shy;chimp | Fluent&shy;CRM |
| --- | --- | --- | --- | --- | --- |
| Runs on | Your site | Your site | Your site, hosted sending | Hosted | Your site |
| Price | Free (GPL) | Free, paid add-ons | Free to [500 subscribers](https://kb.mailpoet.com/article/134-the-500-subscriber-limit) | Free to 250 contacts | Free, Pro about $130/year |
| Subscriber data | Your server | Your server | Your server [1] | Mailchimp | Your server |
| Sends through | `wp_mail()` and SMTP plugin | Host, SMTP, or add-on | MailPoet or your host | Mailchimp | SES, SendGrid, Mailgun, SMTP |
| Signup block and shortcode | Yes | Yes | Yes | Embedded forms | Forms |
| Double opt-in | Yes, default | Yes | Yes | Yes | Yes |
| Tags and exclusions | Yes | Lists | Lists, segments | Tags, segments | Lists, tags, segments |
| Custom fields | Yes | Yes | Yes | Yes | Yes |
| CSV import and export | Yes | Yes | Yes | Yes | Export is Pro |
| Scheduled sends | Yes | Yes | Yes | Paid | Yes |
| Welcome and goodbye emails | Yes | Add-on or setting | Welcome only [2] | Yes | Welcome only [2] |
| Preferences page | Yes [3] | Yes | Basic | Yes | Yes |
| Web archive | Yes, searchable | Add-on | Limited | Yes | Pro |
| Open and click tracking | Optional, off | Yes | Yes | Yes | Yes [4] |
| Privacy export and erase | Word&shy;Press tools | Yes | Word&shy;Press tools | Manual | Export only [5] |
| Posts and events in newsletters | Yes | Paid add-ons for events, automation | Posts | Integrations | Pro |
| Sent newsletter to template | Yes | Yes | Yes | Yes | Yes |
| Custom HTML as template | Yes [6] | Theme files | HTML blocks | Standard plan and up [7] | Yes |
| Drag-and-drop builder | Yes [8] | Yes | Yes | Yes | Pro |
| REST API for contacts | Yes | Free add-on | Public API [9] | Yes | Yes |
| Outgoing webhooks | Yes, signed | Yes | Not docu&shy;mented | Standard plan and up | Pro |
| A/B tests and automation | No | Paid automation | Paid | Mostly paid | Pro |
| Bounce handling | Manual notes | Add-on | Yes | Yes | Yes [10] |
| Deliver&shy;ability service | No, by design | No | Yes | Yes | No |
| Daylight Saving Time | Yes [11] | Site time zone [12] | Not docu&shy;mented | Account time zone [13] | Site time zone [2] |
| SPF, DKIM, DMARC checks | Yes | No | Guided setup | Guided setup | No |
| DKIM selector setting | Optional | No | Automatic | Set by DNS records | No |
| Resubscribe | Email link | Goodbye email link | Signup form | Signup form or admin [14] | Opt-in form or admin |

1. The MailPoet Sending Service sees recipients.
2. Goodbye emails and Daylight Saving Time behavior aren't documented.
3. Includes topics, pause, and email change.
4. Can be turned off in Compliance settings.
5. Uses WordPress export. Delete contacts manually or with the API.
6. Paste HTML in the **Code** tab (inline styles only). It sits inside one of the 10 layouts.
7. In the legacy builder.
8. Seven block types, with no live preview while editing.
9. A REST API isn't documented.
10. Uses your mail service's webhook.
11. Uses the site time zone, with a choice when the send time happens twice.
12. The Automated add-on can drift across a time change.
13. Choose a local time zone, not GMT.
14. An admin can resubscribe only contacts that an admin unsubscribed.

The competitor columns reflect public information as of December 2026. Plans and limits change, so check each vendor before you decide.

Choose LetterRip when you want a simple, free newsletter that lives in WordPress and respects privacy. You also need reliable mail delivery already. Go with a hosted service when you need A/B tests, automation journeys, or managed deliverability.


## Requirements

- WordPress 6.7 or later and PHP 7.4 or later.
- A working WordPress mail transport. LetterRip uses `wp_mail()` (including any SMTP plugin set up for the site).
- Working WP-Cron for scheduled delivery and automatic batch resumption.


## Installation

1. In WordPress, go to **Plugins → Add Plugin → Upload Plugin** and select the LetterRip ZIP. For a manual installation, extract the `letterrip` folder into `wp-content/plugins/`.
2. Activate **LetterRip**. Activation creates the plugin's database tables. On multisite, activate it on each site that uses it.
3. Open **LetterRip → Settings**. Confirm **From name**, **From email address**, and **Newsletter emails per hour**. Send a test message before you mail subscribers.
4. Set up WordPress permalinks in **Settings → Permalinks**, and optionally use something like [Permalink Manager](https://wordpress.org/plugins/permalink-manager/) (recommended).


## Usage

1. **Set the sender and footer.** Open **Settings** and enter **From name** and **From email address**. Add your contact or organization details under **Email footer**. LetterRip copies that footer into each new newsletter. You can edit or clear it for that newsletter. Changes to the default apply only to new newsletters. LetterRip adds the unsubscribe link for you.
2. **Build your subscriber list.** Insert the **LetterRip signup** block or use `[letterrip_signup]`. The shortcode also accepts `first_name="1"`, `last_name="1"`, `phone="1"`, and a custom `button` label. To bring in an existing list, go to **Import** and upload a CSV or paste email addresses. The CSV columns are `email`, `first_name`, `last_name`, `phone`, and `tags`. Mark consent only for people who already agreed to get the newsletter.
3. **Create a newsletter.** Select **Add newsletter** and choose a template. Write the message and choose an **Email layout**. Select a tag under **Send to** or **Except tag** if you need one. Select **Save newsletter**.
4. **Preview and send.** Check both email formats and send a test to your own inbox. Then send the newsletter from the preview or schedule it (LetterRip uses the site's time zone). The newsletter list shows send progress. Open a sending newsletter to pause, resume, or refresh it. Temporary relay failures are retried up to three attempts in total. Newsletters with failed deliveries finish as Failed or Partially sent.
5. **Send it to one person.** Open a sent newsletter and go to **Send to one person**. Enter the address of a new subscriber who missed it, or of someone who has not signed up yet. A new address is added as pending, so it gets no other newsletters. Unsubscribed and bounced addresses are refused.

### Signup shortcode options

These options go on `[letterrip_signup]`.

- `layout="inline"` puts the fields and the button on one row. Labels move inside the fields.
- `fields="first_name,email"` sets which fields show and their order. Custom field keys work too.
- `topic_choices="Events,News"` lets the reader check topics. Each checked topic becomes a tag.
- `consent="I agree to get the newsletter."` adds a required box. Separate two or more boxes with `|`. LetterRip saves the wording with the subscriber.
- `redirect="/thanks/"` sends the reader to a page on this site after signup.

To arrange the form yourself, place each field between the opening and closing shortcodes:

```
[letterrip_signup]
[letterrip_signup_field name="first_name"]
[letterrip_signup_field name="email"]
[letterrip_signup_field name="button"]
[/letterrip_signup]
```

### Widgets, contact forms, and checkout

- Classic themes get a **LetterRip newsletter signup** widget with a full or compact layout.
- Add `[letterrip_optin]` to a Contact Form 7 form. The box starts unchecked.
- Turn on the WooCommerce checkout box under **Settings**. Add tag rules to tag buyers by product or category.
- Turn on the registration form box under **Settings** to let new users subscribe when they create an account.

### Web page corrections and returning readers

- Open a published newsletter on your site and select **Edit edition** in the top bar. The correction changes the web page only.
- **Reports** counts first-time and returning readers apart.

### REST API

Other software can add, update, and unsubscribe contacts at `/wp-json/letterrip/v1/`. Create an Application Password under **Users → Profile** for an administrator, and use it to sign in.

- `POST /subscribers` adds a contact. Send `email`, and optionally `first_name`, `last_name`, `phone`, `tags`, and `custom_fields`. A new address gets the confirmation email (unless you turned confirmation off).
- `PATCH /subscribers/{id}` updates any of those fields except `email`. The tags you send replace the tags on the record.
- `POST /subscribers/unsubscribe` takes an `email` or an `id`.

An unsubscribed address stays unsubscribed until the reader confirms from their inbox. A bounced address is refused. Each account can make 60 requests a minute.

### Webhooks

Go to **Settings → Webhooks** and enter the `https` address of each service that should hear from your site. LetterRip sends it a JSON message when someone subscribes, when someone unsubscribes, and when a newsletter finishes sending. Nothing is sent until you add an address.

Subscriber messages have the contact's id, email address, status, and signup source. Names, notes, and unsubscribe links are never included. A failed message is tried again over the next 15 hours (six tries in all).

To check that a message came from your site, compute the HMAC-SHA256 of the `t` value, a period, and the request body. Use the signing secret from **Settings** as the key, and compare the result to `v1` in the `X-LetterRip-Signature` header.

## Admin screens

The admin screens are simple, intuitive, and no nonsense.

<table>
<tr>
<td width="50%"><strong>Newsletters</strong><br><img src="docs/screenshots/newsletters.jpg" alt="LetterRip newsletters admin screen" width="800"></td>
<td width="50%"><strong>Add subscriber</strong><br><img src="docs/screenshots/add-subscriber.jpg" alt="LetterRip add subscriber form" width="800"></td>
</tr>
<tr>
<td width="50%"><strong>Add newsletter</strong><br><img src="docs/screenshots/add-newsletter.jpg" alt="LetterRip add newsletter form" width="800"></td>
<td width="50%"><strong>Subscribers</strong><br><img src="docs/screenshots/subscribers.jpg" alt="LetterRip subscribers admin screen" width="800"></td>
</tr>
<tr>
<td width="50%"><strong>Custom fields</strong><br><img src="docs/screenshots/fields.jpg" alt="LetterRip fields admin screen" width="800"></td>
<td width="50%"><strong>Templates</strong><br><img src="docs/screenshots/templates.jpg" alt="LetterRip templates admin screen" width="800"></td>
</tr>
</table>

Save any newsletter as a template from the **Templates** tab. To use your own branded design, paste your HTML into the editor's **Code** tab and save it. The message sits inside one of the 10 email layouts. Use inline styles, because WordPress strips `<style>` blocks and the `<html>` and `<head>` tags when it saves the body.

<table>
<tr>
<td width="50%"><strong>Import</strong><br><img src="docs/screenshots/import.jpg" alt="LetterRip import admin screen" width="800"></td>
<td width="50%"><strong>Settings</strong><br><img src="docs/screenshots/settings.jpg" alt="LetterRip settings admin screen" width="800"></td>
</tr>
<tr>
<td width="50%"><strong>Signup block editor</strong><br><img src="docs/screenshots/signup-block-editor.jpg" alt="LetterRip signup block settings in the block editor" width="800"></td>
<td width="50%"><strong>Send to one person</strong><br><img src="docs/screenshots/newsletter-send-one-person.jpg" alt="Sending a sent LetterRip newsletter to one person" width="800"></td>
</tr>
<tr>
<td width="50%"><strong>Growth by month</strong><br><img src="docs/screenshots/reports-growth.jpg" alt="LetterRip growth by month on the Reports tab" width="800"></td>
<td></td>
</tr>
</table>

### Reports

Open **Reports** to compare opens and clicks across newsletters. Select a subject to see its top links.

Each newsletter shows its open rate, click rate, and clicks per open. The line above the table averages the newest 10 and names the newsletter with the best open rate. Select **Export CSV** to download every row.

An unsubscribe or a bounce counts toward the newest newsletter sent to that address. Events recorded before this version count toward none.

Below the table are the top 10 links and the last 12 months of growth. You can also see signup sources, returning readers, and unsubscribe reasons there.

**Active readers** lists those who opened at least one of the newest 5 newsletters. The ones who opened the most come first.

The last list shows readers who received the newest 5 newsletters and opened none. A click counts as an open. LetterRip never removes them for you.

Delivery failures, welcome emails, latest-newsletter emails, and returning readers are always saved. Opens, clicks, and other events are saved only while **Track opens and clicks** is on.

### Fields

Open **Fields** to add or edit subscriber fields. Enter a lowercase key and a label. **Required** is optional.

Keys start with a lowercase letter. They can hold lowercase letters, numbers, and underscores.

You can edit a custom field's label or required setting. You can also delete the field (its saved subscriber values go with it) after you confirm. Built-in fields can't be deleted, and email stays required.

The Chess.com username and Lichess username text fields that use the keys `chesscom_username` and `lichess_username` are included as a demonstration. LetterRip stores custom field definitions in the `letterrip_custom_field_definitions` option. Subscriber values go in non-autoloaded `letterrip_custom_values_<subscriber ID>` options.

### Import

**Import** takes CSV columns named `email`, `first_name`, `last_name`, `phone`, and `tags`. Add a `custom:<key>` column for each custom field you've set up (for example, `custom:company`). Plain-text imports take email addresses only.

Imported addresses without recorded consent stay in Imported status. They aren't mailed unless they confirm. Select the consent option only when every address already agreed to get the newsletter.

Repeating an import adds only addresses that aren't on the list yet (the match ignores case).

### Privacy tools

**Tools → Export Personal Data** includes custom values with a subscriber record.

**Tools → Erase Personal Data** removes the subscriber and its custom values.


## Troubleshooting

**Why is a subscriber missing from the recipient count?**

Only subscribed addresses in the selected audience get a newsletter. Check the subscriber's status, their tags, and any exclusion tag. Imported addresses without recorded consent can confirm through the signup form.

**Why did a send pause?**

The hourly cap includes newsletter emails, test messages, and confirmation messages. When the cap is reached, LetterRip uses WP-Cron to resume. **Settings** shows the recent send count and the last WordPress mail error (if there is one).

**Why is a message missing from the inbox?**

A successful send means WordPress accepted the message for delivery. Check your mail transport's logs and the recipient's spam folder. The sender checks in **Settings** can look up SPF, DKIM, and DMARC records for your sender domain.


## Data and privacy

LetterRip stores subscribers, newsletters, and optional activity in its own tables. They're `letterrip_newsletter_subscribers`, `letterrip_newsletters`, `letterrip_newsletter_events`, `letterrip_newsletter_revisions`, `letterrip_subscriber_merges` (a copy of each merged contact, for undo), and `letterrip_webhook_deliveries` (ids and results only, no addresses). WordPress adds its site table prefix. Settings, reusable templates, and send bookkeeping use `letterrip_`-prefixed options and transients.

Open and click tracking is off by default. If you turn it on, emails use an image request to estimate opens. Link redirects count clicks. Turning tracking off stops new tracking records. Delivery failures, welcome emails, latest-newsletter emails, and returning readers are still saved. Links in newsletters you already sent still open their original destinations. Set a retention period in **Settings** to expire old opens and clicks.

**Tools → Export Personal Data** includes subscriber records and paginated activity. **Tools → Erase Personal Data** erases the matching subscriber record.

Backups need their own retention policy. After you restore a backup, reapply any erasure requests made since.


## GDPR

If your readers are in the EU or UK, GDPR compliance is up to how you configure LetterRip in its settings. LetterRip stores and sends their data for you, and it does not share that data with anyone else.

**Consent.** Mark consent only for people who agreed to get the newsletter. LetterRip keeps the date, the source, and the consent wording with each address. Turn on email confirmation so each address proves its owner agreed.

**Withdrawal.** Every newsletter has an unsubscribe link. An unsubscribed address gets no more newsletters until it confirms a new request.

**Access and erasure.** Use **Tools → Export Personal Data** to answer access requests. Use **Tools → Erase Personal Data** to erase a person's subscriber record.

**Tracking.** Open and click tracking is off by default. Turn it on only if your readers have agreed to it.

**Retention.** Set a retention period for open and click records in **Settings**. Consent and delivery records stay until you erase them, so set your own rule for how long to keep them and manually delete old contacts or through the privacy tools.

**Mail service.** LetterRip sends through your site's mail setup. Your mail provider receives subscribers' addresses and message content, so check that provider's data processing terms and where it stores data.


## Uninstall

Deactivation clears the send and webhook jobs and keeps subscriber and newsletter data. Deleting the plugin keeps that data too (by default). Turn on **Delete newsletter data** in **LetterRip → Settings** before you delete the plugin. That drops its tables and removes saved settings, templates, and the published web pages of newsletters. Scheduled jobs are removed when you delete the plugin (with the setting on or off).


## Development

Run the plain PHP tests with `tests/run.sh`. To run the WordPress tests too, pass the path to a WP-CLI wrapper for letterrip.local. The script leaves out the ask-ryo, branding, regression, privacy, and ownership tests. Report bugs and suggestions on the project's issue tracker.


## License

LetterRip is free software under the GNU General Public License, version 2 or later. See `LICENSE`.


## Plugin files

| Path | What it holds |
| --- | --- |
| `letterrip.php`, `uninstall.php` | WordPress entry points for loading and removal |
| `includes/` | The PHP classes and their bootstrap |
| `assets/js/` | Scripts for the newsletter editor and subscriber list |
| `assets/css/` | Styles for the message editor and date picker |
| `block/` | The signup block and its editor scripts |
| `block-archive/` | The newsletter archive block and its editor script |
| `templates/` | The email layout |
| `tests/` | Local checks |
| `docs/` | The spec and screenshots |


## Name history

**LetterRip isn't affiliated with Fog City Software.** Fog City Software developed [LetterRip](https://www.fogcity.com/lr_manual3.0.pdf) mailing-list software for Mac OS from 1996 to 1998. Its [USPTO trademark](https://tsdr.uspto.gov/#caseNumber=75186575&caseSearchType=US_APPLICATION&caseType=DEFAULT&searchType=statusSearch) was cancelled in 2005.
