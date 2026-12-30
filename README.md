<p align="center">
  <img src=".wordpress-org/banner-1544x500.png" alt="OpenForms">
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
| **Fields** | Text, long text, rich text, name, e-mail, telephone, address, country, state, postcode, URL, username, password, input mask, number, currency, select, multiple select, radio, checkboxes, yes or no, date, time, date range, section, page break, HTML, hidden, privacy, terms |
| **Forms** | Several pages, conditions on fields, options, e-mails and confirmations, a limit of answers, opening and closing dates, ready-made forms |
| **Languages** | One form holds all its languages, right to left included. The languages of OpenTranslate or Polylang are offered when one of them is active |
| **In your pages** | A block, also split into its parts, a shortcode, PHP functions, block bindings and Elementor widgets |
| **Answers** | A list with search and notes, export as CSV or JSON |
| **E-mail** | Notifications through `wp_mail()` with a queue, retries and a log, and a copy for the person who wrote |
| **Spam** | A local anti-bot with quarantine. Nothing it stops is thrown away |
| **Privacy** | Automatic deletion, the export and erasure tools of WordPress, IP addresses not stored unless you ask |

## Get started

You need WordPress 6.5 and PHP 7.4 or later.

1. Build the zip (`./build.sh`, see [AGENTS.md](AGENTS.md)) and upload `dist/openforms.zip` in **Plugins > Add New > Upload Plugin**.
2. Open **OpenForms**, choose a ready-made form and publish it.
3. Add the "Form" block to a page, or the shortcode `[openforms id="1"]`.
4. Send yourself a test e-mail from **OpenForms > Mail log**.

## Limits

- **Without JavaScript the anti-bot is stricter.** It cannot ask the browser for a calculation, so a doubtful message goes to quarantine. With the default settings, a message with 2 or more links does.
- **"Sent" in the mail log does not mean delivered.** It means that `wp_mail()` accepted the message. Use a mail service or an SMTP plugin, and look at its log.
- **Telephone rules do not come from an official source.** Number lengths are kept wide, so that a real number is not refused. Some wrong numbers are accepted. See [the sources of the data](includes/data/SOURCES.md).
- **Behind a proxy or a CDN, tell the plugin where the visitor's address is** with the filter `openforms_client_ip` (example below). Without it, limits per network do not work, and a stored IP address is the one of the proxy.
- **A whole form inside another `<form>` cannot be sent without JavaScript.** HTML allows no form in a form, so the browser drops the inner one. If a theme or a builder wraps the page in a form, place the fields and the button as separate blocks or shortcodes.
- **A `<script>` in a template you override gets a space after every `[`**, so that WordPress finds no shortcode in it. Put code that needs `[` in a script file.
- **WP-Cron should run.** It retries e-mails, deletes old entries and checks e-mail domains. Where it has not been seen to run, e-mails are sent at the end of the visitor's request, which can make the visitor wait a few seconds.
- **No anti-bot stops everything.** A program that drives a real browser like a person can get through.
- This version has no file upload field and no payments, and its own texts are translated into Italian only.

## Privacy

Everything is stored in the database of your site.

**For each message:** the answers (of a password field only that one was given), date and time, language, the address of the page, the user account if the sender was logged in, a keyed hash of the first e-mail address, the spam score with its reasons, notes, and the e-mails prepared for it with their full text. The IP address is stored only if you switch it on, for the site or for one form. The name of the browser is not stored.

**For the anti-bot:** for one hour, times of messages under keyed hashes of the network and of the e-mail address (the key of the hash changes every day); for one week, a keyed hash of each long text; for ten minutes, the used calculations; for one day, whether an e-mail domain can receive mail. The word filter keeps hashes of words and two counts, until the plugin is deleted with its data.

**No cookies** are set for visitors.

**How long:** for ever, unless you set a number of days for the site or for a form. The deletion covers every status, quarantine, spam and trash included. E-mails that belong to no message (digest, test) are deleted after 90 days.

**Export and erasure:** **Tools > Export Personal Data** and **Erase Personal Data** find messages by e-mail address. The export holds the form, date, page, language, IP address if stored, the answers, and the e-mails of the site addressed to that person; it does not hold spam score or internal notes. Erasing removes the message with its values, notes and e-mails, and e-mails in the log addressed to that person. It does not remove word hashes, e-mails already delivered, or records in the register of OpenGDPR.

**Outside services:** the plugin makes no HTTP request to other servers and loads nothing from them on your pages. Two things do leave the server:

- To see whether an e-mail domain can receive mail, the server asks its DNS resolver about the domain (the part after `@`), and about `wordpress.org` to see that the resolver works. To stop this: `add_filter( 'openforms_dns_check', '__return_false' );`
- E-mails go through the mail service of your site, whatever it is.

**Deleting the plugin** keeps forms and messages, unless you turn on "delete data" in the settings.

## For developers

Every example here is run by `tests/php/docs-test.php`.

Other plugins can create forms, send and read entries, add field types and integrations: see [the API](docs/API.md). On WordPress 6.9 and later, AI assistants can build forms through the Abilities API and the MCP Adapter ([how to connect one](docs/API.md#connect-an-assistant)); they read no answers unless you allow it, and recipients, retention, redirects, consents and integrations stay with a person.

### Show a form

<!-- example: functions -->
```php
openforms_form( 12 );
openforms_part( 12, 'field', array( 'field' => 'email' ) );
echo do_shortcode( '[openforms id="12"]' );
```

Parts: `form`, `field`, `step`, `section`, `condition`, `summary`, `progress`, `messages`, `submit`, `extras` (where the boxes of other plugins stand).

### Check an answer

A string is enough as an error. `$values` is keyed by the keys of the fields; passwords are not in it.

<!-- example: validate -->
```php
add_filter(
	'openforms_validate',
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

`openforms_entry_created` runs for accepted messages only. A message in quarantine runs it when you release it.

<!-- example: entry -->
```php
add_filter(
	'openforms_entry_data',
	function ( $entry ) {
		if ( isset( $entry['data']['code'] ) ) {
			$entry['data']['code'] = strtoupper( $entry['data']['code'] );
		}
		return $entry;
	}
);

add_action(
	'openforms_entry_created',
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
	'openforms_spam_reasons',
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
	'openforms_client_ip',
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

### Add a field type

Register it on `openforms_register_fields`.

<!-- example: field -->
```php
add_action(
	'openforms_register_fields',
	function () {
		class Acme_Plate_Field extends OpenForms\Fields\Text {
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
		OpenForms\Fields::register( new Acme_Plate_Field() );
	}
);
```

### All hooks

They are listed in [docs/API.md](docs/API.md#hooks).

Templates can also be replaced by a file of the same name in the folder `openforms/` of the theme.

## Working on the plugin

See [AGENTS.md](AGENTS.md).

## License

[GPL-2.0-or-later](LICENSE). The licences of the address data, country names and fonts are in [`includes/data/SOURCES.md`](includes/data/SOURCES.md) and [`assets/admin/fonts/OFL.txt`](assets/admin/fonts/OFL.txt).
