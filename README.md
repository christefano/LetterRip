# LetterRip

LetterRip is a powerful WordPress plugin for writing and sending email newsletters to your subscribers. It sends through your site's existing mail setup, there's no new newsletter platform to sign up for, and your newsletters and subscribers belong to you.

You can manage subscribers, create custom fields, collect signups with double-confirmation, import or export lists, use tags and exclusions for sending, and even check your domain's SPF, DKIM, and DMARC entries. The Features list below covers the rest.


## Features

**Writing and sending**

- Rich-text issue editor with starter templates, reusable custom templates, email designs, and an editable footer.
- Save any sent or draft issue as a reusable template. Choose from 10 email layouts, or paste your own branded HTML into the editor's **Text** tab and save it as a template.
- Insert recent posts and events from The Events Calendar. Create a draft from any published post.
- Optional weekly draft built from the last 7 days of posts and the next 14 days of events. It's never sent on its own.
- HTML and plain-text previews, test sends, and a preview as a chosen subscriber.
- Pre-send checks for unresolved placeholders, broken links, and images without alt text. A count shows who's left out of a send and why.
- Immediate or scheduled delivery in rate-limited batches. Temporary failures are retried. A late WP-Cron run shows a warning and a Site Health result.
- Daylight Saving Time support
- Optional UTM campaign tags on links to your own site.

**Subscribers**

- Signup block and shortcode with optional name, phone, custom fields, and topic tags. Email confirmation is on by default.
- Welcome email, latest-issue email, and goodbye email (all off by default).
- Subscriber tags for targeting or excluding parts of your list. Custom fields. CSV and plain-text imports. CSV export.
- Preferences page where subscribers select topics, pause delivery until a date, update their details, turn tracking off, or change their email address.
- Records how and when each subscriber opted in, with the consent wording and the signup source.
- Unsubscribe links, unsubscribe reasons, and bounce notes.

**Web and reporting**

- Publish chosen issues on the web, with an archive page, archive block, `[letterrip_archive]` shortcode, and searchable text.
- Optional open and click tracking (off by default) with a retention period.
- Signup sources report.

**Privacy and care of your data**

- Export and erase through WordPress's privacy tools.
- Data stays in your WordPress database. Nothing is sent to a LetterRip service (there isn't one!).
- Confirmation prompts on destructive actions, a Trash view with Restore, and a translatable interface.


## How LetterRip compares

LetterRip sends through your site's WordPress mail setup. It doesn't provide mail delivery. Pair it with a transactional mail service (an SMTP or API plugin) for good deliverability, and check with your mail provider what your hourly rate limit is and if they consider consent-given, double-confirmation newsletter signups as marketing emails that may violate their policies.

| Feature | LetterRip | The Newsletter Plugin | MailPoet | Mailchimp | FluentCRM |
| --- | --- | --- | --- | --- | --- |
| Where it runs | Your WordPress site | Your WordPress site | WordPress plugin with a hosted sending service | Hosted service | Your WordPress site |
| Price of the plugin | Free (GPL) | Free core, paid add-ons | Free up to 500 subscribers, paid beyond | Free tier with small limits, paid beyond | Free core, Pro from about $100 a year |
| Subscriber data stored on | Your server | Your server | Your server (sending service sees recipients) | Mailchimp | Your server |
| Sends through | `wp_mail()` and your SMTP plugin | Its own sender or a mail add-on | MailPoet Sending Service or your host | Mailchimp | Your mail service (Amazon SES, SendGrid, Mailgun, or SMTP) |
| Signup block and shortcode | Yes | Yes | Yes | Embedded forms | Yes (forms) |
| Double opt-in | Yes (default on) | Yes | Yes | Yes | Yes |
| Tags and exclusions | Yes | Lists | Lists and segments | Audiences, tags, segments | Lists, tags, and segments |
| Custom fields | Yes | Yes | Yes | Yes | Yes |
| CSV import and export | Yes | Yes | Yes | Yes | Import free, export in Pro |
| Scheduled sends | Yes | Yes | Yes | Paid plans | Yes |
| Welcome and goodbye emails | Yes | Add-on or setting | Yes | Automations | Welcome through automations (goodbye not documented) |
| Subscriber preferences page | Yes (topics, pause, email change) | Yes | Basic | Yes | Yes (manage subscription page) |
| Public web archive of issues | Yes, with search | Add-on | Limited | Yes | Yes (Pro) |
| Open and click tracking | Optional, off by default | Yes | Yes | Yes | Yes (can be turned off with a filter) |
| Privacy export and erase | WordPress tools | Yes | WordPress tools | Manual | Export through WordPress tools, delete contacts by hand or API |
| Posts and events inserted into issues | Yes | Yes | Yes (posts) | Via integrations | Dynamic content blocks (Pro) |
| Reuse a sent issue as a template | Yes (copy any issue into a template) | Yes (template button in the issue list) | Yes (save a design as a template) | Yes (replicate, or save as a template) | Yes (save a campaign as a template) |
| Custom HTML layout saved as a template | Yes (paste HTML in the Text tab, inline styles only, inside one of the 10 layouts) | Yes (legacy themes or custom theme files) | No (custom HTML is removed) | Yes (code your own, Standard plan or higher, legacy builder) | Yes (Raw HTML template type) |
| Drag-and-drop visual builder | No | Yes | Yes | Yes | Yes (Pro) |
| A/B testing and advanced automation | No | Paid add-ons | Paid plans | Paid plans | Pro |
| Automatic bounce handling | Manual notes | Add-on | Yes | Yes | Yes (Pro, through your mail service's webhook) |
| Built-in deliverability infrastructure | No | No | Yes | Yes | No |
| Daylight Saving Time-aware | Yes (site time zone, with a choice when the send time happens twice) | Site time zone (the Automated add-on can drift across a change) | Site time zone | Account time zone (pick a local zone, not GMT) | Site time zone (DST not documented) |
| Sender ID checks | Yes (SPF, DKIM, and DMARC lookups, no mail sent) | No (points to your mail service) | Guided setup for its sending service | Guided domain authentication | No (points to your mail service) |
| DKIM selector | Optional setting (checks `selector._domainkey`) | No | Set by its sending service | Set by its CNAME records | No |
| Resubscribe support | Yes (link with a new confirmation email) | Yes (link in the goodbye email) | Resubmit the signup form | Mailchimp-hosted signup form only | Admin changes the status by hand (no signup link documented) |

The competitor columns reflect public information as of December 2026. Plans and limits change, so check each vendor before you decide.

Choose LetterRip when you want a simple, free newsletter that lives in WordPress and respects privacy. You also need reliable mail delivery already. Go with a hosted service when you need a visual builder, A/B tests, automation journeys, or managed deliverability.


## Requirements

- WordPress 6.7 or later and PHP 7.4 or later.
- A working WordPress mail transport. LetterRip uses `wp_mail()` (including any SMTP plugin set up for the site).
- Working WP-Cron for scheduled delivery and automatic batch resumption.


## Installation

1. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin** and select the LetterRip ZIP. For a manual installation, extract the `letterrip` folder into `wp-content/plugins/`.
2. Activate **LetterRip**. Activation creates the plugin's database tables. On multisite, activate it on each site that uses it.
3. Open **LetterRip → Settings**. Confirm the sender and hourly limit. Send a test message before you mail subscribers.


## Usage

1. **Set the sender and footer.** Open **Settings** and enter your sender name and email address. Add your contact or organization details under **Email footer**. LetterRip copies that footer into each new issue. You can edit or clear it for that issue. Changes to the default apply only to new issues. LetterRip adds the unsubscribe link for you.
2. **Build your subscriber list.** Insert the **LetterRip signup** block or use `[letterrip_signup]`. The shortcode also accepts `first_name="1"`, `last_name="1"`, `phone="1"`, and a custom `button` label. To bring in an existing list, go to **Import** and upload a CSV or paste email addresses. The CSV columns are `email`, `first_name`, `last_name`, `phone`, and `tags`. Mark consent only for people who already agreed to get the newsletter.
3. **Create an issue.** Select **Add newsletter** and select a starter template. Write the message and choose a design. Select an audience tag or an exclusion tag if you need one. Save the draft.
4. **Preview and send.** Check both email formats and send a test to your own inbox. Then send the issue from the preview or schedule it (LetterRip uses the site's time zone). The newsletter list shows send progress. Open a sending issue to pause, resume, or refresh it. Temporary relay failures are retried up to three attempts in total. Issues with failed deliveries finish as Failed or Partially sent.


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

Save any issue as a template from the **Templates** tab. To use your own branded design, paste your HTML into the editor's **Text** tab and save it. The message sits inside one of the 10 email layouts. Use inline styles, because WordPress strips `<style>` blocks and the `<html>` and `<head>` tags when it saves the body.

<table>
<tr>
<td width="50%"><strong>Import</strong><br><img src="docs/screenshots/import.jpg" alt="LetterRip import admin screen" width="800"></td>
<td width="50%"><strong>Settings</strong><br><img src="docs/screenshots/settings.jpg" alt="LetterRip settings admin screen" width="800"></td>
</tr>
<tr>
<td width="50%"><strong>Signup block editor</strong><br><img src="docs/screenshots/signup-block-editor.jpg" alt="LetterRip signup block settings in the block editor" width="800"></td>
<td></td>
</tr>
</table>

### Fields

Open **Fields** to add or edit subscriber fields. Enter a lowercase key and a label. **Required** is optional.

Keys start with a lowercase letter. They can hold lowercase letters, numbers, and underscores.

You can edit a custom field's label or required setting. You can also delete the field (its saved subscriber values go with it) after you confirm. Built-in fields can't be deleted, and email stays required.

The Chess.com username and Lichess username fields use the keys `chesscom_username` and `lichess_username`. Each is a separate text field. LetterRip stores custom field definitions in the `letterrip_custom_field_definitions` option. Subscriber values go in non-autoloaded `letterrip_custom_values_<subscriber ID>` options.

### Import

**Import** takes CSV columns named `email`, `first_name`, `last_name`, `phone`, and `tags`. Add a `custom:<key>` column for each custom field you've set up (for example, `custom:company`). Plain-text imports take email addresses only.

Imported addresses without recorded consent stay in Imported status. They aren't mailed unless they confirm. Select the consent option only when every address already agreed to get the newsletter.

Repeating an import adds only addresses that aren't on the list yet (the match ignores case).

### Privacy tools

**Tools → Export Personal Data** includes custom values with a subscriber record.

**Tools → Erase Personal Data** removes the subscriber and its custom values.


## Troubleshooting

**Why is a subscriber missing from the recipient count?**

Only subscribed addresses in the selected audience get an issue. Check the subscriber's status, their tags, and any exclusion tag. Imported addresses without recorded consent can confirm through the signup form.

**Why did a send pause?**

The hourly cap includes issue emails, test messages, and confirmation messages. When the cap is reached, LetterRip uses WP-Cron to resume. **Settings** shows the recent send count and the last WordPress mail error (if there is one).

**Why is a message missing from the inbox?**

A successful send means WordPress accepted the message for delivery. Check your mail transport's logs and the recipient's spam folder. The sender checks in **Settings** can look up SPF, DKIM, and DMARC records for your sender domain.


## Data and privacy

LetterRip stores subscribers, issues, and optional activity in three tables. They're `letterrip_newsletter_subscribers`, `letterrip_newsletters`, and `letterrip_newsletter_events`. WordPress adds its site table prefix. Settings, reusable templates, and send bookkeeping use `letterrip_`-prefixed options and transients.

Open and click tracking is off by default. If you turn it on, emails use an image request to estimate opens. Link redirects count clicks. Turning tracking off stops new tracking records. Links in issues you already sent still open their original destinations. Set a retention period in **Settings** to expire old opens and clicks.

**Tools → Export Personal Data** includes subscriber records and paginated activity. **Tools → Erase Personal Data** erases the matching subscriber record.

Backups need their own retention policy. After you restore a backup, reapply any erasure requests made since.


## Uninstall

Deactivation clears scheduled jobs and keeps subscriber and issue data. Deleting the plugin keeps that data too (by default). Turn on **Delete newsletter data** in **LetterRip → Settings** before you delete the plugin. That drops its tables and removes saved settings and templates.


## Development

Run the plain PHP tests with `tests/run.sh`. Pass a WP-CLI wrapper path to include the WordPress tests. Report bugs and suggestions on the project's issue tracker.


## License

LetterRip is free software under the GNU General Public License, version 2 or later. See `LICENSE`.


## Plugin files

| Path | What it holds |
| --- | --- |
| `letterrip.php`, `uninstall.php` | WordPress entry points for loading and removal |
| `includes/` | The PHP classes and their bootstrap |
| `assets/js/` | Scripts for the issue editor and subscriber list |
| `block/` | The signup block and its editor scripts |
| `templates/` | The email layout |
| `tests/` | Local checks |


## Name history

**LetterRip isn't affiliated with Fog City Software.** Fog City Software developed [LetterRip](https://www.fogcity.com/lr_manual3.0.pdf) mailing-list software for Mac OS from 1996 to 1998. Its [USPTO trademark](https://tsdr.uspto.gov/#caseNumber=75186575&caseSearchType=US_APPLICATION&caseType=DEFAULT&searchType=statusSearch) was cancelled in 2005.
