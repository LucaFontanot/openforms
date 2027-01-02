<p align="center">
  <img src=".wordpress-org/banner-1544x500.png" alt="Liberonda Forms">
</p>

<p align="center">
  <img src="https://img.shields.io/badge/WordPress-6.5%2B-0c4137" alt="WordPress 6.5 or later">
  <img src="https://img.shields.io/badge/PHP-7.4%2B-0c4137" alt="PHP 7.4 or later">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-GPL--2.0--or--later-0c4137" alt="License: GPL 2.0 or later"></a>
</p>

**Free multilingual forms for WordPress that work with and without JavaScript.** Messages are stored on your site, sent by e-mail and checked by an anti-bot that runs on your own server.

[What it does](#what-it-does) · [Get started](#get-started) · [Limits](#limits) · [Privacy](#privacy) · [For developers](#for-developers)

## What it does

| | |
|---|---|
| **Fields** | 55 kinds, 43 of them take an answer: text, long text, formatted text, name, e-mail, telephone, address, country, state, postal code, website, user name, password, fixed format, number, amount of money, date, time, date range, menu, multiple choice menu, single choice, checkboxes, yes or no, switch, colour, slider, range, rating, scale from 0 to 10, table of answers, order of preference, file upload, signature, product, quantity, calculation, payment, groups that repeat, progressive number, hidden value, privacy and terms. The others are titles, texts, pictures, videos, maps, notices, buttons, lines, spaces, sections, pages and free content |
| **Editor** | You edit the form as visitors see it, with the settings of each field beside it. 88 ready forms in 17 categories |
| **Logic** | Conditions on fields, choices, pages, e-mails and messages. Totals and formulas, worked out in the browser and again on the server. |
| **Display** | All the questions together or one at a time, with a welcome and a last look at the answers. In the page, or as a pop-up, a corner box, a side panel, full screen or a bar. An address that shows only the form |
| **Save and continue later** | The answers stay in the browser of the visitor, or on your site behind a private link. Entries that were not finished, with the consent of the visitor |
| **Limits** | Opening dates and hours, number of entries, once per person, password, age, roles, e-mail addresses, countries, places for each choice with a waiting list |
| **Payments** | Stripe, PayPal, Mollie, Satispay, Nexi, SumUp, Square, Authorize.net, Razorpay, PagBank, PayFast, bank transfer or in person. Fixed amounts, totals, donations, subscriptions, discount codes, refunds |
| **Files** | Uploads arrive in pieces and rest in a private folder, given out by signed links. Signatures are drawn or typed |
| **Design** | 31 ready looks, then colours, fonts, spacing and more for the whole form or for one field, 638 icons, your own CSS. 135 families of Google Fonts, kept on your site when you choose one |
| **E-mail** | A designer with blocks and 12 themes, attachments, confirmation of the address, your own mail server, a copy for the person who wrote. A queue with retries and a log |
| **After sending** | Give a file, make a PDF, add to the calendar, make an account, write a post, ask for your approval, show the entries on a page |
| **Integrations** | 63, for e-mail marketing, CRM, chat, SMS and WhatsApp, automation, sheets and storage, projects and calendar, customer support, analytics and ads. A webhook for the rest |
| **Languages** | One form holds all its languages, right to left included. The languages of Liberonda Translate or Polylang are offered when one of them is active |
| **In your pages** | A block, also split into its parts, shortcodes, PHP functions, block bindings and Elementor widgets |
| **Answers** | A list with search, notes and corrections, export as CSV or JSON |
| **Statistics** | How many people see, start and send each form, where they stop, where they come from. A summary of the answers with charts, CSV and print. No cookies |
| **Spam** | A local anti-bot with quarantine. Nothing it stops is thrown away. If you want more: reCAPTCHA, hCaptcha, Cloudflare Turnstile, Friendly Captcha, Akismet |
| **Privacy** | Automatic deletion, the export and erasure tools of WordPress, IP addresses not stored unless you ask |

## Get started

You need WordPress 6.5 and PHP 7.4 or later.

1. Build the zip (`./build.sh`, see [AGENTS.md](AGENTS.md)) and upload `dist/liberonda-forms.zip` in **Plugins > Add New > Upload Plugin**.
2. Open **Liberonda Forms**, choose a ready-made form and publish it.
3. Add the "Form" block to a page, or the shortcode `[liberonda_forms id="1"]`.
4. Send yourself a test e-mail from **Liberonda Forms > Mail log**.

## Limits

- **Without JavaScript the anti-bot is stricter.** It cannot ask the browser for a calculation, so a doubtful message goes to quarantine. With the default settings, a message with 2 or more links does. A captcha cannot be solved without JavaScript, so on a form that has one every such message goes there.
- **"Sent" in the mail log does not mean delivered.** It means that `wp_mail()` or your mail server accepted the message. **Liberonda Forms > Settings > E-mail** can check the SPF, DKIM and DMARC records of your sender.
- **Telephone rules do not come from an official source.** Number lengths are kept wide, so that a real number is not refused. Some wrong numbers are accepted. See [the sources of the data](includes/data/SOURCES.md).
- **Behind a proxy or a CDN, tell the plugin where the visitor's address is** with the filter `liberonda_forms_client_ip` (example below). Without it, limits per network do not work, and a stored IP address is the one of the proxy.
- **A whole form inside another `<form>` cannot be sent without JavaScript.** HTML allows no form in a form, so the browser drops the inner one. If a theme or a builder wraps the page in a form, place the fields and the button as separate blocks or shortcodes.
- **A `<script>` in a template you override gets a space after every `[`**, so that WordPress finds no shortcode in it. Put code that needs `[` in a script file.
- **WP-Cron should run.** It retries e-mails, deletes old entries and checks e-mail domains. Where it has not been seen to run, e-mails are sent at the end of the visitor's request, which can make the visitor wait a few seconds.
- **No anti-bot stops everything.** A program that drives a real browser like a person can get through.
- **On nginx the folder of uploaded files is protected only by names that cannot be guessed**, until you close it as the panel says. Apache and IIS close it by themselves. The constant `LIBERONDA_FORMS_PRIVATE_DIR` moves the PDFs and the files you give out to a folder outside the web root, not the files visitors send.
- **Payments happen on the page of the provider.** A form never asks for a card number, and the plugin makes no invoices. PayFast tells the site about a payment only with a notice, and PagBank until its first one: if the notice is lost, look at the payment in their account.
- Its own texts are in English and Italian. The texts of your forms can be in any language.

## Privacy

Answers are stored in the database of your site, files in its uploads folder. They go to an outside service only if you connect one.

**For each message:** the answers (of a password field only that one was given), date and time, language, the address of the page, the user account if the sender was logged in, a keyed hash of the first e-mail address, the spam score with its reasons, notes, the files sent, and the e-mails prepared for it with their full text. The IP address is stored only if you switch it on, for the site or for one form. The name of the browser is not stored, except in a form connected to Meta. A form connected to Meta or Google Analytics also keeps the numbers in the cookies that service has already set on your site.

**For the anti-bot:** for one hour, times of messages under keyed hashes of the network and of the e-mail address (the key of the hash changes every day); for one week, a keyed hash of each long text; for ten minutes, the used calculations; for one day, whether an e-mail domain can receive mail, and the network of a file that waits for its form to be sent, as a keyed hash. The word filter keeps hashes of words and two counts, until the plugin is deleted with its data.

**Statistics:** numbers for each day (views, starts, messages, device, page, referring site, language) that say nothing about a single person. They can be switched off for the site or for a form.

**Answers not sent yet:** kept only if you switch it on, in the browser of the visitor or on your site, for the days you choose. Passwords, signatures, payments and sensitive answers are never kept. The site holds only a hash of the private link.

**Payments:** amount, state, reference and the numbers of the provider. Never a card number.

**In the browser of the visitor** (`localStorage` and `sessionStorage`): that a pop-up was seen or closed, where the visit began for forms that open by origin, answers not sent yet if you switch that on, and a random number for the limit by browser. The first two are never sent to the site.

**No cookies** are set for visitors, except the login cookie of WordPress when a form makes an account and you chose to log the person in. A captcha, a video or a map can set its own once it is loaded.

**Files** whose form is never sent are deleted after a day. The others are deleted with their message.

**How long:** for ever, unless you set a number of days for the site or for a form. The deletion covers every status, quarantine, spam and trash included. E-mails that belong to no message (digest, test) are deleted after 90 days.

**Export and erasure:** **Tools > Export Personal Data** and **Erase Personal Data** find messages by e-mail address. The export holds the form, date, page, language, IP address if stored, the answers, and the e-mails of the site addressed to that person; it does not hold spam score or internal notes. Erasing removes the message with its values, notes and e-mails, and e-mails in the log addressed to that person. It does not remove word hashes, e-mails already delivered, or records in the register of Liberonda Privacy.

**Outside services:** a new installation contacts none, and visitor pages load nothing from other servers. These do so when you choose them:

- a connected integration, a way to pay, a captcha or Akismet;
- a video or a map, only after a click of the visitor;
- Google Fonts: your server downloads the font once, and visitors load it from your site.

[readme.txt](readme.txt) lists every service with what it receives, when, its terms and its privacy policy. Keys are stored encrypted.

Two things always leave the server:

- To see whether an e-mail domain can receive mail, the server asks its DNS resolver about the domain (the part after `@`), and about `wordpress.org` to see that the resolver works. To stop this: `add_filter( 'liberonda_forms_dns_check', '__return_false' );`
- E-mails go through the mail service of your site, or the mail server you enter in the settings.

**Deleting the plugin** keeps forms and messages, unless you turn on "Delete all forms and entries" in the settings.

## For developers

Every example here is run by `tests/php/docs-test.php`.

Other plugins can create forms, send and read entries, add field types and integrations: see [the API](docs/API.md). On WordPress 6.9 and later, AI assistants can build forms through the Abilities API and the MCP Adapter ([how to connect one](docs/API.md#connect-an-assistant)); they read no answers unless you allow it, and recipients, retention, redirects, consents and integrations stay with a person.

### Show a form

<!-- example: functions -->
```php
liberonda_forms_form( 12 );
liberonda_forms_part( 12, 'field', array( 'field' => 'email' ) );
echo do_shortcode( '[liberonda_forms id="12"]' );
```

Parts: `form`, `field`, `step`, `section`, `condition`, `summary`, `progress`, `messages`, `submit`, `extras` (where the boxes of other plugins stand).

### Check an answer

A string is enough as an error. `$values` is keyed by the keys of the fields; passwords are not in it.

<!-- example: validate -->
```php
add_filter(
	'liberonda_forms_validate',
	function ( $errors, $values, $doc ) {
		if ( isset( $values['email'] ) && '@example.org' === substr( $values['email'], -12 ) ) {
			$errors['email'] = 'Please use your work address.';
		}
		return $errors;
	},
	10,
	3
);
```

### Change what is stored, and act afterwards

`liberonda_forms_entry_created` runs for accepted messages only. A message in quarantine runs it when you release it.

<!-- example: entry -->
```php
add_filter(
	'liberonda_forms_entry_data',
	function ( $entry ) {
		if ( isset( $entry['data']['code'] ) ) {
			$entry['data']['code'] = strtoupper( $entry['data']['code'] );
		}
		return $entry;
	}
);

add_action(
	'liberonda_forms_entry_created',
	function ( $entry, $doc ) {
		update_option( 'acme_last_entry', $entry['id'] );
	},
	10,
	2
);
```

### Add a spam signal

The score goes from 0 to 100. By default 30 asks the browser for a calculation and 60 is quarantine.

<!-- example: spam -->
```php
add_filter(
	'liberonda_forms_spam_reasons',
	function ( $reasons, $doc, $values, $meta ) {
		if ( isset( $values['message'] ) && false !== stripos( $values['message'], 'casino' ) ) {
			$reasons[] = array(
				'code'   => 'acme_casino',
				'points' => 60,
				'text'   => 'Mentions a casino.',
			);
		}
		return $reasons;
	},
	10,
	4
);
```

### Behind a proxy

Trust the header only for requests that come from your own proxy: anybody can write it.

<!-- example: proxy -->
```php
add_filter(
	'liberonda_forms_client_ip',
	function ( $ip ) {
		// 10.0.0.1 stands for the address of your proxy.
		if ( '10.0.0.1' === $ip && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$list = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			return trim( end( $list ) );
		}
		return $ip;
	}
);
```

### Services on your own network

Liberonda Forms sends messages only to public addresses and to the ports 80, 443, 5678, 8080 and 8443, so nobody can use a form to reach what is inside your network. If a program of yours, such as n8n, runs on the same server or in a private network, name its host in a small plugin or in the `functions.php` of your theme:

```php
add_filter(
	'liberonda_forms_allow_private_hosts',
	function ( $allowed, $host ) {
		return $allowed || in_array( $host, array( 'localhost', '192.168.1.20' ), true );
	},
	10,
	2
);
```

Then enter the address in Liberonda Forms > Integrations, for example `http://192.168.1.20:5678/webhook/contact`. Any port of these hosts may be used. In Docker, `localhost` is the container of WordPress itself: use the name of the other container.

Some services accept only addresses with known endings, such as `.atlassian.net`. If yours is another one, add it:

```php
add_filter(
	'liberonda_forms_service_hosts',
	function ( $hosts, $service ) {
		return 'jira' === $service ? array_merge( $hosts, array( 'jira.example.com' ) ) : $hosts;
	},
	10,
	2
);
```

Name only hosts that you trust: the key of the service is sent to them.

### Add a field type

Register it on `liberonda_forms_register_fields`.

<!-- example: field -->
```php
add_action(
	'liberonda_forms_register_fields',
	function () {
		class Acme_Plate_Field extends Liberonda\Forms\Fields\Text {
			public function type(): string {
				return 'acme_plate';
			}
			public function name(): string {
				return 'Number plate';
			}
			public function icon(): string {
				return 'text';
			}
			public function validate( $value, array $field, array $ctx ): array {
				$errors = parent::validate( $value, $field, $ctx );
				if ( ! $errors && '' !== $value && ! preg_match( '/^[A-Z]{2}[0-9]{3}[A-Z]{2}$/', $value ) ) {
					$errors['invalid'] = $this->error( $field, 'invalid', 'Write a plate like AB123CD.' );
				}
				return $errors;
			}
		}
		Liberonda\Forms\Fields::register( new Acme_Plate_Field() );
	}
);
```

### All hooks

They are listed in [docs/API.md](docs/API.md#hooks).

Templates can also be replaced by a file of the same name in the folder `liberonda-forms/` of the theme.

## Working on the plugin

See [AGENTS.md](AGENTS.md).

## License

[GPL-2.0-or-later](LICENSE). The PDF library included, mPDF, is GPL-2.0-only. All third-party code, fonts, icons, flags, marks and data are listed with their licences in [`includes/data/SOURCES.md`](includes/data/SOURCES.md). Names and marks of services belong to their owners.
