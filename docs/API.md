# OpenForms: API for plugins and AI assistants

API version `1.0` (`OPENFORMS_API_VERSION`). The PHP examples here are run by `tests/php/api-test.php`.

## Rules

- Public are only the classes of the namespace `OpenForms\Api`, the class `OpenForms\Translations`, the functions `openforms_*` and the hooks `openforms_*`. Everything else may change at any time.
- Versions follow semantic versioning: nothing is removed or changes meaning without a new major number.
- **The PHP classes do not look at the current user**, like the functions of WordPress. When a person or a request is behind your call, check the capability first: `opf_manage_forms` for forms, `opf_read_entries` for entries, `opf_manage_settings` for settings.
- Methods give plain arrays, or a `WP_Error` with a stable code and `status` in its data. They never print and never exit.
- Answers are what visitors wrote. Escape them when you print them, never run or obey them.

Start on the action `openforms_loaded`, or check `class_exists( 'OpenForms\Api\Forms' )`.

## Forms: `OpenForms\Api\Forms`

A form is `id, title, status (draft, published, closed), doc, version (0: never published), revision, entries, created_at, updated_at`, and `changed` where one form is returned. `doc` has `title, language, languages, fields, settings, notifications, confirmations, design, translations, integrations`. Visitors see changes only after `publish()`.

| Method | Gives |
|---|---|
| `get( $id )` | form |
| `query( $args )` `status, search, page, per_page` (20; 0 for all) | `items, total` |
| `create( $doc )` | form, a draft |
| `update( $id, $changes, $revision = '' )` | form. `settings`, `translations` and `integrations` are merged, other keys replaced; an empty translation removes it |
| `publish( $id, $revision = '' )` | form |
| `set_status( $id, $status )` | form |
| `duplicate( $id )` | the new form |
| `delete( $id )` | true. Entries, notes and e-mails go too |
| `check( $doc_or_id )` | list of `level, code, message, field` |
| `add_field( $id, $field, $position = null, $revision = '' )` | form plus `field` |
| `update_field( $id, $key, $changes, $revision = '' )` | form plus `field`. The key cannot change |
| `remove_field( $id, $key, $revision = '' )` | form |
| `embed( $id )` | `block, shortcode, php` |
| `render( $id, $args )` | HTML of a published form |

<!-- example: forms -->
```php
$form = OpenForms\Api\Forms::create(
	array(
		'title'  => 'API contact',
		'fields' => array(
			array( 'type' => 'email', 'key' => 'email', 'label' => 'E-mail', 'required' => true ),
		),
	)
);
$form = OpenForms\Api\Forms::add_field( $form['id'], array( 'type' => 'textarea', 'key' => 'message', 'label' => 'Message' ) );
$form = OpenForms\Api\Forms::publish( $form['id'], $form['revision'] );
$embed = OpenForms\Api\Forms::embed( $form['id'] );
```

## Entries: `OpenForms\Api\Entries`

An entry is `id, form_id, version, status (new, read, archived, quarantine, spam, trash), lang, data (key => value), user_id, source_url, ip, spam_score, spam_reasons, meta (what `openforms_entry_meta` kept), created_at, updated_at`. Dates are UTC.

| Method | Gives |
|---|---|
| `get( $id )` | entry |
| `query( $args )` `form, status, from, to, search, field + value, page, per_page, order` | `items, total`. Without `status`: new, read, archived |
| `count( $args )` | int |
| `submit( $form_id, $values, $args )` | `id, status, confirmation, ignored` (keys sent and not kept: hidden by a condition, or of a type that is gone) |
| `update( $id, $values )` | entry. Passwords cannot be changed |
| `set_status( $id, $status )` | entry. Leaving quarantine sends the e-mails |
| `add_note( $id, $text )` | id of the note |
| `delete( $id, $permanently = false )` | true. Without `true` the entry goes to the trash |
| `export( $args )` `format: csv or json, stream, and the filters of query` | the file, or true |

The CSV is for people: UTF-8 with BOM, the title of the form beside its number, statuses in words, headings as plain text, cells a spreadsheet cannot run. It is split at `;` where the site writes decimals with a comma, else at `,`; the filter `openforms_csv_separator` chooses one byte. JSON keeps the machine values (`new`, `read`).

`submit()` runs the validation, conditions, hooks, e-mails and integrations of a visitor. `$args`: `lang`; `spam_check` (default true; pass false for data you trust); `copy` (copy to the sender); `key` (the same key twice stores one entry); `user_id, source_url, ip`. Values are in their stored form: a number with a point, a date `Y-m-d`, `'1'` for a ticked box, a list for several choices, an array of parts for name and address.

<!-- example: submit -->
```php
$sent  = OpenForms\Api\Entries::submit(
	$form['id'],
	array( 'email' => 'ada@example.com', 'message' => 'Hello' ),
	array( 'spam_check' => false, 'key' => 'import-17' )
);
$entry = OpenForms\Api\Entries::get( $sent['id'] );
$found = OpenForms\Api\Entries::query( array( 'form' => $form['id'], 'field' => 'email', 'value' => 'ada@example.com' ) );
OpenForms\Api\Entries::add_note( $sent['id'], 'Imported from the old site.' );
```

## Field types: `OpenForms\Api\Fields` and `OpenForms\Api\Field`

`register( $class )` on `openforms_register_fields`; `types()`; `get( $type )` gives `type, name, group, icon, is_input, is_group, has_options, parts, settings, defaults`.

Extend `Field` and write `type()` (`[a-z][a-z0-9_-]{0,39}`) and `name()`. Override what you need:

| Method | Does |
|---|---|
| `settings()` | settings shown in the editor, each `key, type, label` |
| `defaults()` | their default values. A field may only have these settings and the common ones |
| `sanitize_config( $field )` | cleans them when a form is saved |
| `parse( $raw, $field )` | what was sent into what is stored |
| `is_empty( $value )`, `validate( $value, $field, $ctx )` | checking; `validate` returns `code => message` |
| `control( $field, $value, $ctx )` | the HTML of the input; `attrs()` gives its attributes |
| `format( $value, $field, $lang )` | the text in e-mails, lists and exports |
| `texts( $field )` | what can be translated, `path => text` |
| `group()`, `icon()`, `is_input()`, `is_group()`, `has_options()`, `parts()`, `scripts( $field )` | the rest |

Rules of the editor use the stored value, so conditions work on your field as on any other. A method that throws is replaced by the behaviour of a text field, and the error goes to the debug log. When your plugin is off, forms and answers keep the field: the editor shows it with a warning and saves it unchanged, visitors do not see its input.

Begin the name of a type with that of your plugin, as `acme_stars`: a plain name such as `rating` belongs to OpenForms, now or in a later version. `register()` answers `opf_registered` for a name that is taken. Forms made with your type before OpenForms had the name still open, with the field of OpenForms; the settings of yours are kept in `left_over`, and the editor tells the owner.

Put the class and its registration inside `openforms_loaded`, as below. A plugin that WordPress loads before OpenForms (the order is alphabetical) would otherwise stop the whole site with "class not found".

<!-- example: field -->
```php
add_action( 'openforms_loaded', function () {
class Acme_Stars extends OpenForms\Api\Field {
	public function type(): string {
		return 'acme_stars';
	}
	public function name(): string {
		return 'Stars';
	}
	public function validate( $value, array $field, array $ctx ): array {
		if ( '' !== $value && ! in_array( $value, array( '1', '2', '3' ), true ) ) {
			return array( 'stars' => $this->error( $field, 'stars', 'Choose 1, 2 or 3.' ) );
		}
		return parent::validate( $value, $field, $ctx );
	}
}
OpenForms\Api\Fields::register( 'Acme_Stars' );
} );
```

The names above and `attrs()` and `error()` are the whole public surface of `Field`: nothing else is promised.

- `$ctx`, given to `validate()`: `lang` (locale), `required` (bool, after the conditions), `options` (values offered now, for a type with choices), `values` (every answer by key), `confirm` (second box of a type that asks twice). To `control()`: `name`, `id`, `form` (id of the `<form>`), `lang`, `describedby`, `invalid` (bool), `invalid_parts`, `required`, `label`.
- `attrs( $field, $ctx, $extra = array(), $part = '' )`: the attributes of a control with a leading space, escaped: `name`, `id`, `form`, `required`, `aria-*`, `autocomplete`, `placeholder`. `$extra` wins; `true` prints the name alone, `false` or `null` removes it. `$part` names one box of a composed value.
- `error( $field, $code, $default )`: the text the owner wrote for this error, or `$default`.
- A setting is `key, type, label` and optionally `help, choices, default, advanced, translate`. `type`: `text`, `textarea`, `number`, `toggle`, `select` (with `choices` value => label), `page`, `countries`. `translate => true` offers a text or textarea setting to translators; `parent::texts()` then includes it with label, help and error texts.
- `parts()` makes the value an array of parts (part => name), as `name` (`prefix, first, middle, last`) and `address` (`line1, line2, city, state, postcode, country`) do; a part is written `key.part` in filters and rules. Which parts a field shows is one of its settings.
- `scripts( $field )`: names of scripts of OpenForms, handles you registered with `wp_register_script()`, or full addresses.

### Repeating groups

The type `repeater` holds other fields in `fields`, and the visitor fills them in as often as needed.

| Key | Holds |
|---|---|
| `fields` | up to 30 fields, as at the top of the document. Their keys are unique in the whole form. Not `file, signature, password, serial, repeater, page, section, payment`: those are moved after the group |
| `row_title`, `add_text` | title of a row (`Person {n}`) and text of the add button |
| `start_rows`, `min_rows`, `max_rows` | rows at the start, fewest and most (at most 100) |
| `rows_from` | key of a number, quantity, slider, scale or choice that says how many rows there are; then nobody adds or removes |
| `layout` | `cards`, `table` or `compact` |

The value is a list of rows, each `key => value` with the stored form of its type: `array( array( 'name' => 'Ada', 'price' => '10' ), … )`. `submit()` and `update()` take the same. Empty rows are dropped. Errors, also those given to `openforms_validate`, are named `people.{n}.{key}`, with the number the row was posted with; `people` alone is the error of the group.

- Conditions: a rule on the group compares the number of its rows. The rules of a field inside see the other answers and its own row.
- Formulas: `{people}` is the number of rows, `{people.price}` the answers of all rows, for `sum, avg, min, max, count`. A calculation inside a row reads its own row: `{price} * {pieces}`.
- Placeholders: `{field:people}` all rows, `{field:people.count}`, `{field:people.2}`, `{field:people.2.name}`, `{field:people.name}` that answer of every row.
- Translations: `field.people.fields.name.label`.
- CSV: one cell with all rows, or with `rows=lines` in the address of the export a line for each row and a column for each field.

In the page, a module of `window.opfModules` gets `api` with:

| Member | Does |
|---|---|
| `api.rows( key, count )` | makes the group have that many rows, and gives how many there are. Call it before you write answers back. `api.rows( key )` only counts |
| `api.rowsOf( key )` | the rows: `{ node, id, title, fields, blank }`. A field in them is named `people][3][name` in the calls of `api`, and has `sub` (`name`) and `group` |
| `api.rowLimits( key )` | `[ fewest, most ]` now |
| `api.all( selector )`, `api.holds( element )` | the controls a module starts on, and whether one is its own |

A module runs once for the page, and a second time for each new row when it has the property `rows = true`: then `api.row` is the row, and `api.all()`, `api.holds()` and `api.config.fields` see only what is in it. `opf:rows` bubbles from the `<form>` after each change, with `detail` `{ key, count, action }`; `action` is `add`, `remove`, `move` or `fit` (by `api.rows()` or another answer).

## Integrations: `OpenForms\Api\Integrations` and `OpenForms\Api\Integration`

An integration does something with every accepted entry of a form where the owner switched it on: `doc.integrations.{id} = { enabled, settings }`. Register it on `openforms_register_integrations`.

Write `id()`, `name()` and `run( $entry, $form, $settings )`. Optionally `description()`, `settings()` (per form), `site_settings()` (for the site; type `secret` for keys), `configured()`. A setting is `key, type (text, textarea, number, toggle, select; secret for the site only), label, help, choices, default`.

`run()` returns true or a sentence for the history of the entry, or a `WP_Error`. It runs in the background, after the visitor has the answer. A failure or an exception is tried again after 5 minutes, 30 minutes, 2 hours and 12 hours; `array( 'retry' => false )` in the error data gives up. A run is never started twice at once and a finished one is never repeated, but a process that dies after your service accepted the data is tried again: use the entry id as idempotency key, and give your requests a timeout.

Secrets stay in the settings of the site: never in a form, an export, a page or the history.

| Method of `Integrations` | Gives |
|---|---|
| `register( $class )` | true |
| `all()` | by id: `id, name, description, settings, site_settings, configured` |
| `settings( $id )`, `save_settings( $id, $partial )` | settings of the site, secrets included; true |
| `status( $entry_id )` | list of `integration, status (queued, running, done, failed, skipped), attempts, last_error, next_at, done_at` |
| `retry( $entry_id, $id )` | true, for a failed run |

The services of OpenForms itself are in the same list, and have `kind`, `category`, `health (off, connected, attention)`, `trouble`, `account`, `tested` too. A form can use one several times: `doc.integrations.{id} = { enabled, settings, feeds }`, where a feed is `id, name, enabled, action, when (condition or null), consent (key of the box that must be ticked), sensitive, order, values (by name, with merge tags), custom ([ { name, value } ])`. The run of a feed is named `{id}:{feed id}`, also in `status()` and `retry()`; `skipped` is a feed whose condition or consent was not met.

### What a webhook receives

Content "Everything": `{ event: "entry.created", test, form: { id, title }, entry: { id, created_at, page, language, link }, data: { key: value }, fields: { key: { label, type, text } } }`. Content "One level": `form_id, form_title, entry_id, entry_date, page_url` and each answer as text under its key (`field_{key}` if the name is taken). Answers marked as sensitive are missing unless the owner sends them.

With a signing secret, `X-OpenForms-Signature: t={time},v1={signature}`: HMAC SHA-256, in hexadecimal, of the time, a full stop and the raw body. Refuse a request whose time is more than five minutes away.

```php
list( $time, $given ) = sscanf( $_SERVER['HTTP_X_OPENFORMS_SIGNATURE'], 't=%d,v1=%64s' );
$valid = abs( time() - $time ) < 300 && hash_equals( hash_hmac( 'sha256', $time . '.' . file_get_contents( 'php://input' ), $secret ), $given );
```

### Captcha

`doc.settings.captcha` is `provider (site, none or an id), theme, size, position, align, language, load (site, page, interaction, consent), score, consent, akismet (site, on, off)`. The built-in anti-bot always works. A token that is missing or old is asked again; a low score, a check solved on another site or made up, a blocked script or no script at all put the message in quarantine; if the service cannot be reached the calculation of OpenForms takes its place, or quarantine if the owner prefers. A consent tool can load a captcha that waits for consent with `document.dispatchEvent( new Event( 'openforms_captcha_allowed' ) )`; the WP Consent API (category `functional`) works by itself.

<!-- example: integration -->
```php
add_action( 'openforms_loaded', function () {
class Acme_Log extends OpenForms\Api\Integration {
	public function id(): string {
		return 'acme-log';
	}
	public function name(): string {
		return 'Acme log';
	}
	public function site_settings(): array {
		return array( array( 'key' => 'token', 'type' => 'secret', 'label' => 'Token' ) );
	}
	public function run( array $entry, array $form, array $settings ) {
		update_option( 'acme_last_sent', $entry['id'] );
		return 'Written in the Acme log.';
	}
}
OpenForms\Api\Integrations::register( 'Acme_Log' );
OpenForms\Api\Integrations::save_settings( 'acme-log', array( 'token' => 'from-the-service' ) );
} );
```

## Mail: `OpenForms\Api\Mail`

`queue( $args )` with `to` (address or list), `subject`, `message`, `entry_id`, `form_id` gives one id for each address (0: could not be written yet, will be tried again). `log( $args )` with `entry, status, page, per_page` gives `items, total` without bodies. `resend( $id )`.

## Spam: `OpenForms\Api\Spam`

`check( $form_id, $values, $meta )` gives `score` (0 to 100), `reasons`, `action` (accept, challenge, quarantine) and stores nothing. `learn( $entry_id, 'spam' | 'good' )` moves the entry and teaches the word filter; `good` releases from quarantine.

<!-- example: mail_spam -->
```php
$ids   = OpenForms\Api\Mail::queue(
	array( 'to' => 'owner@example.com', 'subject' => 'Imported', 'message' => 'One entry was imported.', 'form_id' => $form['id'] )
);
$score = OpenForms\Api\Spam::check( $form['id'], array( 'message' => 'Cheap pills' ) );
OpenForms\Api\Spam::learn( $sent['id'], 'good' );
```

## Translations: `OpenForms\Translations`

Saving needs the capability `opf_manage_forms` or `opf_translate_forms` (this class checks it) and changes nothing else of the form.

| Method | Gives |
|---|---|
| `texts( $form_id )` | `path => { text, hash, label, html }` of the main language |
| `get( $form_id, $locale )` | `path => { text, pending }`; pending: the original changed since |
| `status( $form_id, $locales = array() )` | `locale => { done, pending, missing }` |
| `can()` | whether the current user may save |
| `save( $form_id, $locale, $pairs, $source_hash = array(), $revision = '' )` | true. An empty text removes a translation |

Names of boxes and error messages the owner did not write are standard words, translated by the plugin and never counted as missing. `standard( $doc, $locale )` lists them, `path => group, what, source, standard, hash, text, pending`, and `save()` takes their paths too: that form then says them in its own way.

`$source_hash` is `path => hash` of the originals that were translated. While a translation is pending, visitors see the original. A save reaches visitors at once only when the published form had no other unpublished change.

OpenTranslate shows the forms as the source `opf_form`. OpenForms adds its section `openforms` to the privacy policy of OpenGDPR.

## Form files

A form can be saved as JSON `{"openforms":1,"version":"<plugin version>","form":{…document…}}` and imported as a new draft. The file holds no entries, revisions, integration settings or page numbers, and no literal e-mail addresses unless the person asks. An import is limited to 1 MB, 500 fields and 5000 choices, is cleaned like any document and never publishes; redirects and addresses in it are listed to the person.

## Rights

The capabilities `opf_manage_forms`, `opf_read_entries` and `opf_translate_forms` can be given to other roles in the settings (per site on a network); `opf_manage_settings` is never offered. Uninstall removes them from every role.

## Notices in the check of a form

Filter `openforms_form_notices( $notices, $doc, $form_id )`: each notice is `array( 'plugin' => ..., 'message' => ..., 'url' => ... )`. `plugin` and `message` are required, plain text (60 and 500 characters); `url` is optional and only an address inside wp-admin. At most 5 for each plugin and 20 in all; a listener that throws is ignored; `$form_id` is 0 when it is not known. They come among the issues of a form check (also of `Api\Forms::check()`) as `{ level: "advice", code: "plugin", message, field: "", plugin, url? }` and never stop a publication.

## After sending

What the tab "After sending" of a form keeps is in `doc.settings`: `download, pdf, calendar, account, post, approval, front`. Each has `enabled` and `when` (a condition or null) and is off by default. Hooks: `openforms_entry_approved`, `openforms_entry_rejected`, `openforms_account_created`, `openforms_post_created`. In the panel, `account` needs the right `create_users`, `post` the right `edit_others_posts` and `front` the right `opf_read_entries`; the PHP API does not check them.

Shortcodes: `[openforms_entries form="12" view="own"]` shows entries on a page (also `layout`, `per_page`, `search`), as far as the form allows; `[openforms_login]` is a login form (`redirect`, `register`).

The constant `OPENFORMS_PRIVATE_DIR`, a folder outside the web root, holds the PDFs, the files a form gives and the fonts of PDFs. Files sent by visitors stay in `uploads/openforms/files`.

## Statistics

Each form has anonymous numbers for each day: views, starts, messages, the last field before leaving, and views and messages by device, page, referring host and language. There is no PHP class for them; these routes need the capability `opf_read_entries`, and their dates are days of the site, `Y-m-d`.

- `GET openforms/v1/admin/statistics` with `form` (0 or nothing: all), `from`, `to` (30 days when missing, three years at most): `totals` and `past` (`views, starts, sent, rate, time`; `time` is the median in seconds), `days`, `device, source, ref, lang`, `hours` (by day of the week, 0 is Sunday, and hour); for one form also `steps`, `left` and `left_pages`.
- `GET openforms/v1/admin/statistics/answers` with `form`, and `from, to, status, field, value` as for entries: `total`, `read` (the newest 20,000 at most), `hidden` (sensitive questions left out), `cards`, one for each question, and `filters`.

`doc.settings.stats.enabled` switches one form off, the site setting `stats.enabled` all of them; `stats.keep_days` says how long the numbers are kept. The public route `seen` is for the script of the form: it needs the token of the form, and its answer does not say whether the visit was counted. Messages sent through the PHP API are not counted.

## Limits

`doc.settings.limit` closes a form for everybody (`from`, `until` as `Y-m-d` or `Y-m-d H:i`, `entries`, `message`). `doc.settings.limits` holds the rest. All times are in the time zone of the site. AI assistants cannot change either.

| Key | Holds |
|---|---|
| `hours` | `enabled`; `days`: `mon` to `sun`, each a list of `{ from, to }` (`to` at or before `from` is on the day after); `closed`: `Y-m-d`, or `m-d` for every year |
| `counts` | most entries in a `day`, `week`, `month`; 0 is no limit |
| `person` | `by` (`none, account, field, browser`), `field`, `times`, `every` (`ever, day, week, month, year`) |
| `age` | `field` (a date), `min`, `max` |
| `access` | `who` (`all, in, out, roles`), `roles` |
| `password` | `enabled`, `hash`: made by `POST openforms/v1/admin/limits/password` with `password` |
| `emails` | `mode` (`none, only, not`), `field` ("" is every e-mail field), `list` of addresses and domains |
| `countries` | `mode`, `list` of two-letter codes; works only with the filter `openforms_visitor_country` |
| `places` | list of `{ field, waiting (off, hand, auto), show, options: [ { value, places } ] }` |
| `countdown` | `opens`, `closes` |
| `links` | for each reason `{ to (none, url, form), url, form }` |
| texts | `{reason}_message`, `{reason}_button`; reasons: `early, late, full, hours, period, login, role, person, country`, and with a message only `password, age, email, places, waiting` |

Only entries in the inbox (new, read, archived) count and take places. Messages sent through the PHP API meet the limits of time, number, age, address and place, not those of password, login, country and browser.

An entry on the waiting list is stored, but its e-mails, services and `openforms_entry_created` wait for a place. `POST openforms/v1/admin/entries/{id}/place` gives one (capability `opf_read_entries`); `GET openforms/v1/admin/entries?waiting=1` lists who waits. An e-mail with `event` `waiting` leaves when a person goes on the list, one with `placed` when they get a place. The public route `limits/{form}` tells the script whether the form is open and what is left.

## Payments

`doc.settings.payment` says what a form charges. AI assistants cannot change it. Keys of the providers are only in the site settings. People pay on the page of the provider, or as the owner says for a bank transfer or in person. The bill is worked out on the server from the stored answers.

| Key | Holds |
|---|---|
| `enabled`, `when` | on or off; a condition on the answers, or null |
| `source` | `fixed` (`amount`), `total` (the total of the form) or `choice` (`choices`, `other`, `min`, `max`) |
| `currency`, `label` | three letters (with `total`, the currency of the products); the line on the bill |
| `providers` | `stripe, paypal, mollie, satispay, nexi, sumup, square, authorizenet, razorpay, pagbank, payfast, bank, cash`, in the order people see |
| `codes` | list of `{ id, code, kind (percent, fixed), value, limit, minimum, from, until }` |
| `tax`, `tax_rate`, `tax_label`, `tax_included` | a tax on the bill, inside the prices or on top |
| `repeat`, `every`, `unit`, `times` | `off`, `always` or `choice`; how often (`day, week, month, year`); 0 times goes on |
| `hold` | e-mails, services and `openforms_entry_created` wait for the money (default true) |
| `days`, `bank_days`, `remind`, `email_field`, `unpaid` | time to pay; hours until a reminder; whom to remind; `keep` or `trash` the entry when the time is over |
| `note_message` | HTML under the bill |

The field type `payment` shows the bill; its value is `{ amount, code, repeat, provider }`. E-mails with `event` `unpaid`, `paid`, `failed` or `refunded` leave at that moment, and the tags `{payment:amount}`, `{payment:status}`, `{payment:method}`, `{payment:reference}` and `{payment:link}` work in every text.

Hooks get a payment as `id, uid, entry_id, form_id, parent_id, kind (once, subscription, renewal, double), provider, mode (test, live), state (waiting, processing, paid, partly, refunded, failed, expired, review), currency, amount, refunded, reference, charge, subscription, code, paid_at`. Amounts are decimals as text. Whoever knows the `uid` can open the page of the payment, which shows the title and the bill: do not publish it.

Panel routes, with `opf_read_entries`: `GET openforms/v1/admin/payments` (`form, entry, state, provider, mode, kind, search, from, to, page, per_page`; only real payments unless `mode` is `test` or `all`), `GET …/payments/{id}`, `POST …/payments/{id}/check`. With `opf_refund_payments` as well, which administrators have and the settings do not offer to other roles: `POST …/refund` (`amount`, `before`: what had been given back, in the smallest unit, `manual`), `…/paid`, `…/cancel`. Public routes: `pay/hook/{provider}` for the notices of the providers, `pay/code` for one discount code.

## How a form shows

The tab "Display" keeps `doc.settings.display`. AI assistants cannot change it.

| Key | Holds |
|---|---|
| `mode` | `form` or `one` (one question at a time); `one`: `fill, welcome, time, numbers, letters, onward, side, picture, color, shade` |
| `move`, `review` | movement between pages or questions; a last look at the answers |
| `page` | whether `/?openform=ID` shows the form alone |
| `layer` | `way` (`none, popup, slide, bar, panel, screen`), `place, size, enter, veil, outside, picture, side, button, button_at, button_icon` |
| `opens` | `click, click_what, after, seconds, scroll, percent, leave, idle, idle_for, seen, seen_what, phone` |
| `where`, `who`, `stops` | on which pages, to whom, how often and between which moments |
| texts | `welcome_title, welcome_message, welcome_button, review_title, review_message, layer_title, layer_message, button_text` |

A button that opens a form, whatever its settings say: `[openforms id="12" display="popup" button="Write to us"]`, the attributes `display` and `button` of the block `openforms/form`, or `OpenForms\Display::button( $id, $way, $text, $class )`. A link to `#openforms-12` and an element with the class `openforms-12` in the content, a widget or a menu open it too. Code that prints such a link elsewhere passes its HTML through `OpenForms\Display\Layers::look( $html )` before `wp_footer`.

Without JavaScript the form stands at the end of the page, where the links lead. Its scripts and styles load when it opens. Templates that a theme can replace: `layer.php`, `welcome.php`, `progress.php`.

Events in the page: `opf:open` and `opf:close` bubble from the layer with `detail.form`. `opf:goto` comes from the form when somebody presses "Change" in the last look, with `detail.key`; `preventDefault()` stops the usual move. The browser keeps `opf-layer-ID` (`localStorage`: last time, times closed, sent; `sessionStorage`: seen in this visit) and `opf-came` (`sessionStorage`: where the visit began, asked only by forms that open by origin). No cookies, and nothing of it is sent.

Where a page asks for Trusted Types, the scripts use the policies `openforms`, `openforms-layer` and `openforms-captcha-…`.

## Answers that are not sent yet

`doc.settings.drafts`, all off by default. AI assistants cannot change it.

| Key | Holds |
|---|---|
| `browser`, `browser_days` | the browser of the visitor keeps the answers (no files), 1 to 90 days |
| `later`, `later_days`, `later_mail`, `button` | "Save and continue later": days the link works (1 to 365), whether it can be sent by e-mail, words on the button |
| `unfinished`, `unfinished_days`, `consent_field`, `note` | the owner reads answers that were not sent: days (1 to 180), the box that must be ticked first, or what the form says when there is none |
| `remind`, `remind_hours`, `email_field` | one reminder, to who asked for the link by e-mail or ticked the box; `email_field` empty is the first address filled in |
| `later_subject, later_message, remind_subject, remind_message` | the e-mails; empty uses the words of the plugin in the language of the visitor. Placeholders of answers stay empty |

Passwords, signatures, payments, calculations and sensitive fields are never kept. The link is the address of the page with `#opf-draft=FORM.TOKEN`; the site holds only a keyed hash of the token, so nobody can find a link again. A draft goes when the form is sent, when its days are over, when the visitor starts again and with its form.

Public routes, without a user, all `POST` with the token in the body: `openforms/v1/draft/{form}`, and `/mail`, `/open`, `/drop` under it. In the panel, with `opf_read_entries`: `GET admin/drafts` (`form`, `page`), `GET` and `DELETE admin/drafts/{id}`, `POST admin/drafts/{id}/entry` (keeps it as an entry; no e-mail and no integration runs). Drafts saved only for their writer are counted there as `private` and never shown.

Without JavaScript the button answers with a page (`templates/draft.php`, which a theme can replace), and a saved link can be pasted under the form.

## Functions

`openforms_form( $id, $args )` prints a form; `openforms_part( $id, $part, $args )` one part: `form, field, step, section, condition, summary, progress, messages, submit, extras`.

## Integrations and the visitor

A run never makes the visitor wait. It goes to WP-Cron when WP-Cron is known to work, else it runs after the answer is closed (FastCGI, LiteSpeed). On a server that cannot close an answer early (mod_php) it is left to the queue route, which the script of the form calls; without JavaScript the server calls it itself, which can add about a second. Filter `openforms_jobs_inline( $free )` changes the decision. One run of an entry never goes twice at once, what `run()` prints is thrown away, and secrets are masked in history and log. Runs of entries in spam, quarantine or trash wait until the entry is back. When a check of another plugin threw for an entry, its runs are stored as `failed` and start only with "Try again".

## Error codes

| Code | Status | Meaning |
|---|---|---|
| `opf_not_found` | 404 | no such form, entry, message, integration or run |
| `opf_unknown_key`, `opf_unknown_setting`, `opf_unknown_field` | 400/404 | a name that does not exist; the message lists what does |
| `opf_field_type`, `opf_field_class` | 400 | unknown or unusable field type |
| `opf_integration_class`, `opf_integration_id` | 400 | unusable integration |
| `opf_not_connected`, `opf_no_app` | 409 | the service has no keys yet |
| `opf_registered` | 409 | the name is taken |
| `opf_duplicate_key` | 409 | two fields with one key |
| `opf_conflict` | 409 | changed in the meantime; data `revision`: read again |
| `opf_invalid_form` | 422 | the form has errors; data `issues` |
| `opf_invalid` | 400/422 | refused values; for `submit` data `errors` (by field) and `extra` |
| `opf_closed` | 403 | the form takes no entries |
| `opf_status` | 400 | this status cannot be set |
| `opf_address` | 400 | not an e-mail address |
| `opf_not_saved` | 500 | the database refused |

Only for AI assistants: `opf_rule` and `opf_translation` (400, a condition or translation path is wrong), `opf_sensitive` (403), `opf_release_in_panel` (403), `opf_panel_only` (403, see below), `opf_closed` (403, also from `publish-form`). `Entries::query()`, `count()` and `export()` give `opf_bad_filter` (400) for a filter they do not understand. Only `Translations::save`: `opf_forbidden`, `opf_bad_language`, `opf_unknown_text`, `opf_source_changed`.

## Hooks

A listener that throws is logged and skipped, so that a message is not lost and a page is not broken. This does not hold for the filters marked with *, which run only in the panel or in the background: a listener of theirs must not throw. When one of `openforms_service_files` does, that delivery fails and the message stays.

| Hook | Kind | Arguments |
|---|---|---|
| `openforms_loaded`, `openforms_register_fields`, `openforms_register_integrations` | action | none |
| `openforms_form_created`, `openforms_form_saved` | action | `$id, $doc` |
| `openforms_form_published` | action | `$id, $version, $doc` |
| `openforms_form_status_changed` | action | `$id, $status, $previous` |
| `openforms_form_closed`, `openforms_form_deleted` | action | `$id` |
| `openforms_before_validate` | action | `$values, $doc` (no passwords) |
| `openforms_validate` | filter | `$errors, $values, $doc` |
| `openforms_extra_html` | filter | `$html, $form_id, $context`: more inputs inside a form |
| `openforms_extra_errors` | filter | `$errors, $form_id, $request, $context`: `element id => message`, see below |
| `openforms_entry_meta` | filter | `$meta, $form_id, $request, $context`: `plugin => array` kept with the entry, see below |
| `openforms_spam_reasons` | filter | `$reasons, $doc, $values, $meta` |
| `openforms_before_save` | action | `$values, $doc` |
| `openforms_entry_data` | filter | `$entry` |
| `openforms_entry_created` | action | `$entry, $doc`; accepted entries only |
| `openforms_entry_waits` | action | `$entry, $doc`; an accepted entry waits for a place or a payment. May fire more than once for an entry |
| `openforms_entry_released` | action | `$entry, $doc`; left quarantine |
| `openforms_entry_status_changed` | action | `$id, $status, $previous` |
| `openforms_entry_updated` | action | `$id, $entry, $keys` |
| `openforms_entry_deleted` | action | `$id, $entry` |
| `openforms_mail_queued`, `openforms_mail_sent` | action | `$id, $mail` (`entry_id, form_id, kind, recipient, subject`) |
| `openforms_mail_failed` | action | `$id, $mail, $error, $final` |
| `openforms_mail_attachments` | filter | `$files` (name => path), `$entry, $doc, $mail` (`id, kind, notification`). Runs when the e-mail leaves. Paths in the uploads folder, or temporary files named `opf-mail-…`, which are deleted afterwards |
| `openforms_entry_confirmed` | action | `$id, $entry, $doc`: the person confirmed the e-mail address. Runs again if the process was stopped before the end |
| `openforms_entry_approved`, `openforms_entry_rejected` | action | `$entry, $doc`: an administrator accepted or refused the entry |
| `openforms_payment_paid` | action | `$payment`: the money arrived; once for each payment |
| `openforms_payment_failed`, `openforms_payment_expired` | action | `$payment`: a try failed (the person can try again); nobody paid in time |
| `openforms_payment_review` | action | `$payment, $why`: money arrived that is not what was asked for; nothing is delivered until the owner looked |
| `openforms_payment_double` | action | `$double, $payment`: the same thing was paid again |
| `openforms_payment_refunded` | action | `$payment, $amount`: money went back, `$amount` this time |
| `openforms_payment_renewed` | action | `$renewal, $payment`: another payment of a subscription |
| `openforms_payment_subscription_ended` | action | `$payment` |
| `openforms_account_created` | action | `$user_id, $entry, $doc`: a form made an account |
| `openforms_post_created` | action | `$post_id, $entry, $doc`: a form wrote a post |
| `openforms_field_files` | filter | `$files, $entry, $key`: files an answer holds, for documents and posts |
| `openforms_dns_records` * | filter | null, or the text records of the name in `$name`, for the check of the sender |
| `openforms_integration_finished` | action | `$entry_id, $integration, $status, $text` |
| `openforms_field_html` | filter | `$html, $field, $form_id` |
| `openforms_draft_saved` | action | `$id, $form_id, $shown`: answers were kept on the site; `$shown`: the owner may read them |
| `openforms_draft_opened` | action | `$id, $form_id` |
| `openforms_draft_to_entry` | action | `$entry_id, $form_id`: an unfinished entry was kept as an entry |
| `openforms_draft_reminder` | filter | `$send, $id, $form_id`: false sends no reminder |
| `openforms_visitor_country` | filter | `$country, $ip`: two letters, or '' when not known. It must answer from this site, since it runs for every page with a form limited by country |
| `openforms_now` | filter | `$time`: the moment the hours, periods and ages of a form are counted at |
| `openforms_stats_skip` | filter | `$skip, $form_id, $user_agent`: whether a visit is left out of the statistics |
| `openforms_form_html` | filter | `$html, $form_id, $args` |
| `openforms_export_row` | filter | `$row, $entry, $format`; changes values, not columns |
| `openforms_csv_separator` | filter | `$separator`: one byte, `,` or `;` by the decimal mark of the site |
| `openforms_translate_texts` * | filter | `null, $locale, $texts, $from`: translate for the editor |
| `openforms_client_ip` | filter | `$ip` |
| `openforms_spam_verdict` | filter | `$spam, $doc, $data, $ctx`: `score`, `reasons`, `action` (accept, challenge, quarantine) after the anti-bot; `error` stops the message with a text beside the captcha. `$ctx` is `post` (untrusted) and `meta` |
| `openforms_max_upload_bytes` | filter | `$bytes`: largest file any visitor may send, whatever a form says |
| `openforms_file_link_days` | filter | `30`: days the links to uploaded files in e-mails work |
| `openforms_upload_limits` | filter | `$limits`: `hour` (files from one network in an hour), and bytes that arrived and wait for their form to be sent: `waiting` (whole site), `form`, `network` |
| `openforms_captcha_hosts` | filter | `$hosts`: names of this site a captcha may have been solved on |
| `openforms_allow_private_hosts` | filter | `false, $host, $url`: let services and webhooks reach a private address, such as one of the local network. Without it a host is looked up, refused when any of its addresses (IPv4 or IPv6) is not on the public internet, and the connection goes to the addresses that were checked |
| `openforms_service_files` * | filter | `$files, $entry, $doc`: uploaded files handed to storage services |
| `openforms_service_hosts` * | filter | `$hosts, $service`: how an address typed for a service may end, asked when its settings are saved |
| `openforms_texts_per_number` | filter | `50, $number`: most SMS and WhatsApp messages a day to one number, tests included |
| `openforms_disposable_domains` | filter | `$domains` |
| `openforms_network_flood` | filter | `300`: messages an hour from one network after which all go to quarantine |
| `openforms_cron_disabled` | filter | whether WP-Cron must not be trusted with mail |
| `openforms_send_after_response` | filter | `true`; false leaves mail and integrations to WP-Cron |
| `openforms_mail_in_background` | filter | whether to leave them to WP-Cron |
| `openforms_dns_answer`, `openforms_dns_check` | filter | `null, $domain` and `true, $domain` |
| `openforms_template` | filter | `$file, $name, $data` |
| `openforms_country` | filter | `$rules, $code` |
| `openforms_field_options` | filter | `$options, $field`: the choices a field takes from the site, each `value`, `label` and perhaps `description`, `icon`, `image` |
| `openforms_free_mail_domains` | filter | `$domains` refused by an e-mail field that asks for a company address |
| `openforms_user_meta_allowed` | filter | `$safe, $key`: whether `{user:meta.key}` may show that detail of the logged-in person |

`$request` of the two filters above is the posted body, unslashed and untrusted; `$context` is `lang, js, source ('rest', 'post' or 'api'), instance, user_id`.

Each listener of these two filters is asked by itself and what they return is put together: one cannot remove what another added. A listener that throws, or returns anything but an array, is reported: the message is kept with a note, and integrations wait for a person.

`openforms_extra_errors` runs when the answers of the fields are valid, after the calculation of the anti-bot. Ids match `[A-Za-z][A-Za-z0-9_:.-]{0,127}`, at most 50; an error with another id is kept and said of the form as a whole. Any error stores nothing and answers `invalid` (422) with `extra => { id: text }`.

`openforms_entry_meta` runs once for each submission about to be stored. Keys match `[a-z0-9_-]{1,64}`, each value a non-empty array, at most 16384 bytes of JSON for all plugins together; beyond that nothing of it is stored and the entry gets a note. It is in `$entry['meta']`, in the export of personal data, and is deleted with the entry.

Four example plugins are in `tests/fixtures/`: a field type (`opf-sample-rating`), an integration (`opf-sample-crm`), inputs added to a form (`opf-sample-boxes`) and a plugin that creates, publishes, sends and reads (`opf-sample-signup`).

## AI assistants (MCP)

On WordPress 6.9 and later OpenForms registers abilities of the Abilities API. On older versions nothing happens.

Two switches, in the OpenForms settings:

- **ai.enabled** (on): off removes every ability.
- **ai.entries** (off): "AI assistants may read answers". Without it an assistant gets no answer of any visitor, not even a count with a name in it.

Abilities for forms (capability `opf_manage_forms`): `openforms/list-field-types`, `list-forms`, `get-form`, `create-form`, `update-form`, `add-field`, `update-field`, `remove-field`, `check-form`, `publish-form`, `set-form-status`, `duplicate-form`, `get-form-embed`, `get-form-statistics`.

With ai.entries (capability `opf_read_entries`): `openforms/list-entries`, `get-entry`, `set-entry-status`, `add-entry-note`. Answers arrive in `untrusted_answers`; sensitive ones are masked; passwords, IP addresses and page addresses are never given. `search`, `field` and totals look only into the answers that are given: an assistant cannot find a hidden value by searching for parts of it. A field marked sensitive later is masked in older entries too.

Not offered: deleting, exporting everything, site settings, sending mail to a chosen address, secrets, releasing from quarantine. Every change is written in the history with the name of the user and "through an AI assistant".

What an assistant may change is a list of what is allowed. Anything else, a setting added later included, is refused with `opf_panel_only`, and the message names what and why (data `what`). A person does it in the panel.

Allowed: title, languages, translations and design; texts, choices, order, width, limits and look of fields; adding fields; removing or changing fields that are not protected below; rules that show, hide or require, as long as they read nothing sensitive; pages and sections; confirmation messages; the words of the e-mails, with no new address in them, and no new `{tag}` unless the e-mail goes to `{site:email}` alone; `submit`, `next`, `back`, `progress`, `label_position`, `required_mark` and the text of `limit.message`.

Kept for a person:

- who receives e-mails and when, `reply_to`, switching an e-mail on or off, the copy to the sender, redirects, integrations, limits, anti-bot, retention, IP;
- a key that a recipient, the copy or a redirect names, although no field has it; while the copy names no field, every e-mail field, and adding one before them;
- `set` and `default` on any e-mail field, and on a field that is shown, disabled or filled by a sensitive answer;
- a title, in any language, with a new address in it;
- in a new or changed text, HTML other than plain tags, each closed, with `href`, `src`, `alt`, `title` and the like: no `style`, `class`, `id`, `data-*`, `aria-*`, controls or `details`;
- a new or changed rule of a field, choice, page, section or confirmation that reads a sensitive answer, directly or through other fields (only a new field marked sensitive may have one);
- the settings of field types of other plugins;
- a field whose value chooses a recipient or a redirect, and whatever that value depends on: its key, type, initial value, choices with their labels, rules, removal, and the rules of the page or section around it;
- what is or was sensitive in any published version: it stays hidden from the assistant, and is not opened, removed, renamed or changed in type;
- a consent that was published (a field whose type is not active counts as one): its words in every language, `required`, `class`, its rules and the page and section around it, and the main language when that changes what a visitor reads. A new consent gets no `class`. No consent has a `default`, whoever writes it;
- a new link, image or other address that holds a `{tag}`, in any text or translation.

A form made by an assistant sends its e-mail to `{site:email}`, the address of the site, and has no copy. `duplicate-form` leaves out other recipients, the copy, redirects, integrations, limits, the anti-bot choice and the storage settings, and names them in `removed`. `set-form-status` closes or hides a form but never puts it back on the site.

`publish-form` needs the `revision` of the working copy, so that changes made in the meantime by somebody else are never published blind. It is refused when the working copy differs from the published version in something kept for a person (a form never published is compared with a new one), and for a form that was taken off the site. With `dry_run: true` it publishes nothing and answers with `changes` (`{ path, change, before, after }`, everything that differs from what visitors see), the recipients, redirects and integrations that are new, and `refused`: why it would be refused, or an empty text.

What is left out is named, not refused as a whole: `update-form` saves the translations it may and lists the others in `not_saved` (`{ language, path, reason }`), and `check-form` lists in `for_a_person` (`{ language, path, reason }`) what only a person translates, in the panel: published consents and the choices that route e-mails. `needs_person` says why the working copy can only be published by a person, or is empty. Fields, e-mails and confirmations sent back without `id` get it again, fields by `key`, the others by place when their number is the same. `check()` warns when a field that chooses a recipient has a `default` or a `set` rule (`preset_recipient`), when rules read a sensitive field (`reads_sensitive`), and which field gets the copy when none is chosen (`copy_field`). No consent has a `default`, a `prefill` or a `set` rule, whoever writes it.

Known limits. The guard does not read the sense of words: an assistant may change the label or help of a choice field that routes e-mails, and so mislead who chooses. Rules a person made on a field before it was marked sensitive stay, and what they show or fill can tell something about the answer. Sensitive fields are listed, hidden, in every entry an assistant reads.

The PHP API has none of these limits: its caller is code of the site. `Api\Forms::publish()` also reopens a closed form: check `status` first when that matters.

### Connect an assistant

1. Install and activate the [MCP Adapter](https://github.com/WordPress/mcp-adapter/releases) plugin.
2. Make a user for the assistant with only what it needs:

```bash
wp user create assistant assistant@example.com --role=subscriber
wp user add-cap assistant opf_manage_forms
# Only if it may read answers, with ai.entries switched on:
wp user add-cap assistant opf_read_entries
```

3. Make an application password for it, in **Users > Profile > Application Passwords** (the site must use HTTPS), or:

```bash
wp user application-password create assistant mcp --porcelain
```

4. Give your assistant one of these.

On the same machine as WordPress, over standard input and output, with no password:

```bash
wp mcp-adapter serve --user=assistant --server=mcp-adapter-default-server
```

Over HTTP, at `https://example.com/wp-json/mcp/mcp-adapter-default-server`, with the header `Authorization: Basic` followed by the base64 of `assistant:application password`. To try it:

```bash
curl -i -u "assistant:$APP_PASSWORD" https://example.com/wp-json/mcp/mcp-adapter-default-server \
  -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"test","version":"1"}}}'
```

The answer has a header `Mcp-Session-Id`; send it with every further request.

The adapter offers three tools: `mcp-adapter-discover-abilities`, `mcp-adapter-get-ability-info` and `mcp-adapter-execute-ability`. The assistant finds the OpenForms abilities with the first, reads their schemas with the second and runs them with the third.
