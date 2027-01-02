# AGENTS.md: Liberonda Forms

> **Self-update rule:** after a new file, class refactor, API or database change, re-read this file and update what is stale.

## 1. Identity

| | |
|---|---|
| Slug, text domain | `liberonda-forms` |
| Requires | WordPress 6.5, PHP 7.4 |
| PHP namespace | `Liberonda Forms` (`Liberonda\Forms\Sub\Some_Class` is `includes/sub/class-some-class.php`) |
| Prefixes | `liberonda_forms_` (functions, hooks), `LIBERONDA_FORMS_` (constants), `liberonda_forms_` (options, tables, cron, posted names), `lbf-` (CSS) |
| REST namespace | `liberonda-forms/v1` (public: `token`, `submit`, `upload`, `copy`, `country`, `queue`, `me`, `limits`, `connected`, `seen`, `draft`, `pay/hook/{id}`, `pay/code`; panel: `admin/…`, `translations`, `forms/…/translations`) |
| Tables | `{prefix}liberonda_forms_` + `forms, versions, entries, values, notes, mail, words, jobs, files, payments, drafts, marks, stats` |
| Database version | `1` (`LIBERONDA_FORMS_DB_VERSION`) |
| Capabilities | `liberonda_forms_manage_forms`, `liberonda_forms_read_entries`, `liberonda_forms_manage_settings`, `liberonda_forms_translate_forms`, `liberonda_forms_refund_payments` (administrator) |

Design (Italian) and contracts between the parts: `docs/superpowers/`, kept by the owner and not in the repository. Public API: `docs/API.md`. Users and developers: `readme.txt`, `README.md`.

## 2. Rules that must not be broken

- A document enters only through `Schema::sanitize()`, and is cleaned again when read.
- A form has a working copy and published versions. Visitors see versions only. Saving and publishing check the revision under a row lock (`Form_Lock`).
- A message is saved before anything else happens to it. Nothing the anti-bot stops is thrown away; a failing filter or mail never turns a saved message into an error.
- Cached pages have no nonce: public routes do nothing in the name of a user. No cookies for visitors.
- A public route says so: `Rest::ANYONE` and a comment with the reason. An empty capability lets nobody in.
- Styles and scripts go through WordPress (`wp_enqueue_*`, `Assets::inline_style()`, `Assets::tag()` where no queue is printed, `wp_get_inline_script_tag()`), never a tag written by hand. E-mails and PDFs are the exception.
- No request to outside services unless the owner switches that service on. A form with no service on makes none, and nothing of an outside service loads in a page unless its form uses it. Only a captcha and a payment may make the visitor wait, with a short timeout. DNS is asked by WP-Cron, or when an administrator presses the button that checks the sender.
- Keys of services: only in site settings, encrypted (`Services\Vault`), never in a document or sent back to the browser. Requests go through `Services\Http`, which refuses private hosts.
- The conditions of `class-logic.php` and of the script agree: `tests/vectors/logic.json`. So do the telephone numbers of `Phone_Numbers` and of `assets/public/phone.js`: `tests/vectors/phone.json`.
- Every place that names a field is reached by `src/admin/editor/references.js`. A new setting goes in `tests/vectors/references.json`, with `zz_target` where it holds the key of a field.
- SQL through `$wpdb->prepare()` with `%i`. No `unserialize` of outside data.
- Index keys stay within 767 bytes. Change the schema together with `LIBERONDA_FORMS_DB_VERSION`.
- A file of a visitor arrives before its message (`files`: `part`, `temp`, `kept`, `gone`) and is given out only by a signed link. `network` is a daily keyed hash, emptied when a message takes the file.
- Every service, captcha or embed that is added goes in "External services" of `readme.txt`, with what it receives, its terms and privacy policy; every third-party file in `includes/data/SOURCES.md`.
- Data is removed on uninstall only with `delete_data`. Keys, scheduled events and transients always go.
- WordPress coding standards, PHP 7.4 syntax, visible texts through `__( …, 'liberonda-forms' )`, files of about 500 lines at most.

## 3. Map

```
liberonda-forms.php            constants, autoloader, activation, boot
uninstall.php            opt-in removal, per site on multisite
includes/
  class-plugin.php       boot order of the modules
  class-install.php      tables, capabilities, upgrade, deactivation, uninstall
  class-settings.php     settings, secret key, signed tokens
  class-schema.php       document sanitiser, translations   (class-cleaner.php: its parts, class-safe-style.php: styles a text may have)
  class-schema-texts.php texts of a document, their translations and the originals they were made from (called through Schema; class-standard-texts.php: the plugin's own words in a form, which one form may translate otherwise)
  class-forms.php        forms and versions                 (class-form-check.php: problems, class-form-lock.php: revisions)
                         (class-ready-forms.php: ready forms, class-ready-parts.php: what they share, data/templates/: one file per category,
                         names of the categories in data/ready-categories.php)
                         (class-form-queries.php: lists and totals, class-form-notices.php: notes of other plugins)
  class-fields.php       registry of field types            (fields/: one class per type; traits: field-settings, part of Field; shared by types: composed, affixed, choice-looks, choice-controls, phone-numbers; option-sources: choices taken from the site, text-kinds: IBAN, VAT, patterns)
  class-start-values.php starting values that depend on the visitor (route `me`: data of the logged-in person)
  class-unique.php       answers accepted once
  class-logic.php        conditions
  class-letters.php      small and capital letters, cutting, also without mbstring (never call mb_strtolower, mb_strcut… elsewhere)
  class-calculations.php totals and formulas                (class-formula.php, class-formula-parser.php: the language, class-calculation-check.php: mistakes, class-money.php; the script agrees: tests/vectors/calc.json)
  class-uploads.php      files of the answers               (class-upload-rules.php: what is refused, class-upload-limits.php: how much may arrive, class-upload-store.php: where they are, class-signature-image.php, class-rest-uploads.php: pieces)
  class-languages.php    languages of the site
  class-renderer*.php    HTML of a form and its parts       (class-templates.php, ../templates/)
  class-design.php, class-assets.php, class-page-data.php   styles, scripts, data for the script
                         (class-design-tokens.php: the table of what can be styled, class-design-presets.php and data/presets.php: ready looks, class-design-scheme.php: a look in light or dark,
                         class-custom-css.php: the owner's CSS, class-fonts.php, class-font-files.php: Google Fonts kept on the site, class-icons.php: Lucide, built by tools/icons.mjs)
  class-blocks.php, class-shortcodes.php, class-bindings.php, class-preview.php
  class-preview-render.php draws an unsaved form for the panel (class-design-library.php: designs saved by the owner)
  class-submission.php   receiving, both roads           (class-submission-key.php: repeats, class-submission-page.php: no script, class-submission-record.php: the entry filter)
  class-submission-answer.php what the visitor is told about an accepted message
  class-extras.php       errors and data other plugins add to a submission
  class-translations.php translations of a form          (class-rest-translations.php, class-translation-shape.php: what a translation may hold, compat/class-liberonda-translate.php)
  class-answers.php      parsing and validation
  class-confirmation.php, class-merge-tags.php
  class-entries.php      stored messages                    (class-entry-search.php: list and numbers, class-exporter.php: CSV and JSON)
  class-mailer.php       mail queue                         (class-notifications.php, class-copy.php, class-receipt.php)
  class-mail-design.php  e-mail designer: options of an e-mail (class-mail-blocks.php: the document, class-mail-render.php: HTML and text, class-mail-themes.php: looks, class-mail-starters.php, class-mail-sample.php)
                         (class-mail-optin.php: confirmed address, class-mail-attachments.php, class-mail-server.php: own SMTP, class-mail-check.php: SPF, DKIM, DMARC, class-rest-mail.php)
  class-mail-delivery.php one message handed to wp_mail() (class-smtp.php: the bounded SMTP talk)
  class-privacy.php      retention, export, erasure
  class-mail-cron.php, class-mail-spill.php   when WP-Cron cannot be trusted, messages the table refused
  class-hooks.php, class-seal.php        actions for other plugins, printed forms kept out of shortcodes
  class-columns.php, class-email-address.php, class-countries.php   columns of the list, one form of an address, country rules
  class-roles.php, class-transfer.php, class-place.php   who may do what, import and export, a form on a page
  class-stats.php        statistics: what is counted and when (stats/: class-store.php: daily counters and made-up numbers, class-visit.php: programs, device, page, referrer, class-routes.php, class-figures.php: the page Statistics, class-reports.php: summary of the answers, with class-questions.php, class-tally.php, class-numbers.php, class-words.php; class-download.php: CSV; script: assets/public/stats.js)
  class-rest*.php        routes
  class-admin.php        menu and panel
  spam/                  one class per signal, class-guard.php adds them up
  api/                   the public API (Liberonda\Forms\Api), documented in docs/API.md
  class-abilities*.php   abilities for AI assistants        (class-form-log.php: their changes to a form)
  class-integrations.php runs the integrations of other plugins (class-field-guard.php, class-field-base.php: their field types)
  class-integration-spill.php runs the table refused
  class-integration-settings.php, class-redactor.php, class-after-response.php: parts of the above
  class-abilities-guard.php what an assistant may change, a list of what is allowed (class-abilities-kept.php: protected fields, class-abilities-text.php: tags in addresses, class-abilities-flow.php: rules that read sensitive answers, class-abilities-partial.php: what is saved in part, class-abilities-markup.php: the HTML it writes, class-abilities-copy.php, class-abilities-changes.php; class-form-gate.php: checks under the save)
  class-form-parts.php   groups a module adds to the settings of a form (after sending, captcha, e-mails)
  functions.php          liberonda_forms_form(), liberonda_forms_part()
  class-media-check.php  files of the media library in a form: only those the person may read
  services/              the services of Liberonda Forms > Integrations (class-library.php: list, class-connection.php, class-service.php: bases, class-http.php: every request, class-vault.php: keys, class-delivery.php: values of one message, class-payload.php: webhooks, class-feeds.php: what a form sends, class-runner.php, class-oauth.php, class-rest-services.php, class-address.php: which hosts may be asked, class-places.php: a secret goes only where it was entered for; one class per service in the folders)
  payments/              money: class-payments.php (module: what an entry costs, what waits for it), class-form-settings.php (group `payment`), class-quote.php (the bill, always on the server), class-units.php (whole numbers of cents), class-codes.php, class-store.php (table, locks), class-flow.php (to the provider and back: nothing is believed before it was asked), class-arrival.php (what follows, once), class-notice.php (webhooks), class-page.php (/?liberonda_forms_pay=UID, templates/pay.php), class-worker.php (polling, expiry, reminder), class-subscriptions.php, class-desk.php (refunds, paid by hand), class-listing.php, class-rest-payments.php, class-export.php, class-tags.php, class-advice.php, class-bill.php (data of assets/public/payment.js: same sums as the quote), class-gateway.php and class-gateways.php, class-stripe.php, class-paypal.php. Panel: src/admin/editor/payment/, src/admin/pages/payment*.jsx. Tests: payments-test.php, payments-desk-test.php, payments-paypal-test.php, on payments-kit.php
  payments/class-{mollie,satispay,nexi,sumup,square,authorizenet,razorpay,pagbank,payfast,bank,cash}.php   one provider each, on class-gateway.php (class-provider-values.php: trait with names of a try and amounts); tests: payment-providers-test.php
  captcha/               captchas and Akismet (class-captcha.php: choices, box, verdict; script: assets/public/captcha.js)
  compat/                Liberonda Privacy, Liberonda Translate, Elementor
  after/                 what happens after sending, off by default: class-after.php calls the parts (class-parts.php: their list, class-screen.php: thank-you screen, class-downloads.php, class-file-card.php: how a file looks in e-mails, on pages and in plain text, class-pdf*.php, class-accounts.php, class-posts.php, class-approval.php, class-calendar.php, class-front-*.php: entries on pages, class-vault.php: private files, class-secrets.php: passwords, never stored, class-origin.php: who is logged in, on cached pages). Templates of documents: ../templates/pdf-*.php
  repeater/              repeating groups, type `repeater` (fields/class-repeater.php): class-rows.php: fields of a group, reading and counting rows, class-check.php: errors by row, class-view.php: rows as text and tables. HTML: class-renderer-rows.php. `Rows::flat()` gives every field of a form, also those in groups; `Rows::level()` a document to judge as if there were none. Script: assets/public/repeater.js, src/public/form/03-rows.js
  class-restrictions.php who may send a form, when and how often (group `limits`): what Submission_Parts and the renderer ask
  restrictions/          class-group.php: its settings, class-clock.php: hours and periods in the zone of the site, class-rules.php: who is refused, class-places.php and class-waiting.php: places of the choices and the waiting list (table `marks`: `waiting`, `told`, `browser`), class-password.php, class-addresses.php, class-screen.php: what a closed form says, class-live.php: routes, class-checks.php. Script: assets/public/limits.js; panel: src/admin/editor/limits/
  class-display.php      how a form shows (group `display` of its settings)
  display/               class-options.php: its settings, class-screen.php: one question at a time, welcome, last look, class-layers.php: pop-up, corner box, panel, full screen, bar and the button that opens them (class-needs.php: files held back until it opens, class-look.php: colours, class-rules.php: when and to whom, class-places.php: on which pages), class-window.php: the address `/?liberonda_form=ID`, window.php: a page that is only the form, class-sample.php: the sample of the panel. Scripts: assets/public/one.js, steps.js, layer.js
  class-drafts.php       answers that are not sent yet (group `drafts` of the settings of a form, table `drafts`)
  drafts/                class-options.php: settings, words, problems, class-kept.php: what may be kept, class-store.php: the table, only hashes of tokens, class-saving.php: keep, open, send the link, delete, for both roads, class-visitor.php: public routes, class-plain.php: without JavaScript, class-view.php: button, note, page data, class-letters.php: the two e-mails, class-clock.php: reminder and expiry (`liberonda_forms_drafts_event`), class-panel.php: unfinished entries, class-personal.php: export and erasure. Script: assets/public/drafts.js; template: ../templates/draft.php
  lib/                   mPDF and fonts, built by tools/pdf-lib.mjs: do not edit
  data/                  ready forms, looks, fonts, icons, countries (built by tools/countries.mjs), SOURCES.md: licences
blocks/                  block.json files
src/admin, src/blocks    panel and block editor (React from wp.element); src/admin/editor/mail: the e-mail designer
  admin/editor/          the editor of a form: canvas.jsx, stage.jsx and dress.js (the real form, in a shadow tree, with the face the visitors' script gives it), inspector.jsx and field-*.jsx (settings of a field), commands.jsx (Ctrl+/)
  admin/editor/inside.js, group-fields.jsx   fields inside a repeating group: go through `flat()` and `mapFields()`, never `doc.fields` alone; its rows in an entry: admin/pages/entry-rows.jsx
  admin/stats/           statistics and answers: plot.jsx draws lines and columns, bars.jsx the charts that are tables
  admin/editor/drafts/   save and continue later; the list of unfinished entries is admin/pages/unfinished.jsx
  admin/editor/display/  the tab Display: kit.jsx (values, sketches), one.jsx, layer.jsx, audience.jsx, share.jsx, sample.jsx
  admin/look/            controls of a design: for one form, one field and the site
  admin/ui/              the kit every screen is made of
  admin/examples-note.jsx  tells the owner that legal and health texts of a ready form (flag `examples` in data/templates) are examples
src/public/form/         script of the forms, joined into assets/public/form.js
src/public/css, design/  styles, joined into form.css (always, for every form) and design.css (forms with a design, icons or tooltips)
src/public/parts/        styles of one kind of control, each a file of its own that only the forms with it load (class-style-parts.php)
assets/                  built files, visitor scripts and styles, fonts, icons
tools/, build.sh         builds, translations (i18n.mjs); tools/social.mjs draws assets/mail/, the marks of the networks in e-mails; tools/flags.mjs the flags
languages/               template and Italian (built files: do not edit .mo, .l10n.php, .json)
tests/                   env (Docker), php, e2e (Playwright), vectors
```

## 4. Build

```bash
npm ci
npm run build      # or npm run watch
npm run i18n       # renews languages/; needs gettext and the test site. Write new msgstr in the .po, run again
tests/env/translations.sh   # current, complete, loaded
./build.sh         # dist/liberonda-forms.zip
```

Do not edit `assets/public/form.js`, `*.min.*`, `assets/admin/*.js|css` or `assets/blocks/`: they are built.

## 5. Tests

```bash
tests/env/setup.sh        # site on http://localhost:8150, mail on :8151
tests/env/php.sh          # all PHP suites; php.sh core logic for some
tests/env/syntax.sh       # every PHP file with PHP 7.4; PHP=8.5 tests/env/syntax.sh for another version
tests/env/plugin-check.sh # Plugin Check of WordPress.org on dist/liberonda-forms.zip, no errors allowed
npm run test:e2e          # browser tests
```

- A suite is `tests/php/{name}-test.php` and ends with `liberonda_forms_done()`.
- The site is shared and may be in use while tests run: create your own data and delete it, put settings back, never reset. To test upgrade or uninstall, point `$wpdb` at copies of the tables.
- Playwright and `php.sh` take turns on a test site through `tests/env/lock.js`: a waiting run says who holds it, `LIBERONDA_FORMS_LOCK_WAIT` sets the seconds. For runs side by side use another site (`COMPOSE_PROJECT_NAME`, `LIBERONDA_FORMS_PORT`).
- A new suite takes turns with the others. Add it to `side` in `tests/env/php.sh` only if it writes nothing to the site.
- Counters of the anti-bot live an hour: a suite repeated soon after can meet its own limits.
- The examples of `README.md` are run by `docs-test.php`.
- To test on the oldest WordPress and PHP, on a site of its own: `LIBERONDA_FORMS_WP_IMAGE=wordpress:php7.4-apache LIBERONDA_FORMS_CLI_IMAGE=wordpress:cli-php7.4 LIBERONDA_FORMS_WP_VERSION=6.5.5`.

## 6. Checks and release

- `.github/workflows/checks.yml` runs all of the above on pull requests and on the main branch. A new browser test file goes in one of its groups.
- To release: same version in the header, `LIBERONDA_FORMS_VERSION`, `Stable tag` and the changelog (`node tools/version.mjs` checks them), then push the tag `v1.2.3`. `release.yml` repeats the checks and publishes the ZIP that was checked.
- WordPress.org is sent the same ZIP only when the repository variable `WORDPRESS_ORG_DEPLOY` is `true`.
