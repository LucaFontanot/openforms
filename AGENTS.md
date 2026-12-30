# AGENTS.md: OpenForms

> **Self-update rule:** after a new file, class refactor, API or database change, re-read this file and update what is stale.

## 1. Identity

| | |
|---|---|
| Slug, text domain | `openforms` |
| Requires | WordPress 6.5, PHP 7.4 |
| PHP namespace | `OpenForms` (`OpenForms\Sub\Some_Class` is `includes/sub/class-some-class.php`) |
| Prefixes | `openforms_` (functions, hooks), `OPENFORMS_` (constants), `opf_` (options, tables, cron, posted names), `opf-` (CSS) |
| REST namespace | `openforms/v1` (public: `token`, `submit`, `copy`, `country`, `queue`; panel: `admin/…`) |
| Tables | `{prefix}opf_` + `forms, versions, entries, values, notes, mail, words, jobs` |
| Capabilities | `opf_manage_forms`, `opf_read_entries`, `opf_manage_settings`, `opf_translate_forms` (administrator) |

Design (Italian) and contracts between the parts: `docs/superpowers/`, kept by the owner and not in the repository. Public API: `docs/API.md`. Users and developers: `readme.txt`, `README.md`.

## 2. Rules that must not be broken

- A document enters only through `Schema::sanitize()`, and is cleaned again when read.
- A form has a working copy and published versions. Visitors see versions only. Saving and publishing check the revision under a row lock (`Form_Lock`).
- A message is saved before anything else happens to it. Nothing the anti-bot stops is thrown away; a failing filter or mail never turns a saved message into an error.
- Cached pages have no nonce: public routes do nothing in the name of a user. No cookies for visitors.
- No request to outside services. DNS is asked by WP-Cron only, never while the visitor waits.
- The conditions of `class-logic.php` and of the script agree: `tests/vectors/logic.json`.
- SQL through `$wpdb->prepare()` with `%i`. No `unserialize` of outside data.
- Index keys stay within 767 bytes. Change the schema together with `OPENFORMS_DB_VERSION`.
- Data is removed on uninstall only with `delete_data`. Keys, scheduled events and transients always go.
- WordPress coding standards, PHP 7.4 syntax, visible texts through `__( …, 'openforms' )`, files of about 500 lines at most.

## 3. Map

```
openforms.php            constants, autoloader, activation, boot
uninstall.php            opt-in removal, per site on multisite
includes/
  class-plugin.php       boot order of the modules
  class-install.php      tables, capabilities, upgrade, deactivation, uninstall
  class-settings.php     settings, secret key, signed tokens
  class-schema.php       document sanitiser, translations   (class-cleaner.php: its parts)
  class-forms.php        forms and versions                 (class-form-check.php: problems, class-form-lock.php: revisions)
                         (class-form-queries.php: lists and totals, class-form-notices.php: notes of other plugins)
  class-fields.php       registry of field types            (fields/: one class per type)
  class-logic.php        conditions
  class-languages.php    languages of the site
  class-renderer*.php    HTML of a form and its parts       (class-templates.php, ../templates/)
  class-design.php, class-assets.php, class-page-data.php   styles, scripts, data for the script
  class-blocks.php, class-shortcodes.php, class-bindings.php, class-preview.php
  class-submission.php   receiving, both roads           (class-submission-key.php: repeats, class-submission-page.php: no script, class-submission-record.php: the entry filter)
  class-extras.php       errors and data other plugins add to a submission
  class-translations.php translations of a form          (class-rest-translations.php, class-translation-shape.php: what a translation may hold, compat/class-opentranslate.php)
  class-answers.php      parsing and validation
  class-confirmation.php, class-merge-tags.php
  class-entries.php      stored messages                    (class-entry-search.php: list and numbers, class-exporter.php: CSV and JSON)
  class-mailer.php       mail queue                         (class-notifications.php, class-copy.php, class-receipt.php)
  class-mail-delivery.php one message handed to wp_mail() (class-smtp.php: the bounded SMTP talk)
  class-privacy.php      retention, export, erasure
  class-mail-cron.php, class-mail-spill.php   when WP-Cron cannot be trusted, messages the table refused
  class-hooks.php, class-seal.php        actions for other plugins, printed forms kept out of shortcodes
  class-columns.php, class-email-address.php, class-countries.php   columns of the list, one form of an address, country rules
  class-roles.php, class-transfer.php, class-place.php   who may do what, import and export, a form on a page
  class-rest*.php        routes
  class-admin.php        menu and panel
  spam/                  one class per signal, class-guard.php adds them up
  api/                   the public API (OpenForms\Api), documented in docs/API.md
  class-abilities*.php   abilities for AI assistants        (class-form-log.php: their changes to a form)
  class-integrations.php runs the integrations of other plugins (class-field-guard.php, class-field-base.php: their field types)
  class-integration-settings.php, class-redactor.php, class-after-response.php: parts of the above
  class-abilities-guard.php what an assistant may change, a list of what is allowed (class-abilities-kept.php: protected fields, class-abilities-text.php: tags in addresses, class-abilities-flow.php: rules that read sensitive answers, class-abilities-partial.php: what is saved in part, class-abilities-markup.php: the HTML it writes, class-abilities-copy.php, class-abilities-changes.php; class-form-gate.php: checks under the save)
  compat/                OpenGDPR, OpenTranslate, Elementor
  data/                  ready-made forms, countries (built by tools/countries.mjs), SOURCES.md
blocks/                  block.json files
src/admin, src/blocks    panel and block editor (React from wp.element)
src/public/form/         script of the forms, joined into assets/public/form.js
assets/                  built files, visitor scripts and styles, fonts, icons
tools/, build.sh         builds, translations (i18n.mjs)
languages/               template and Italian (built files: do not edit .mo, .l10n.php, .json)
tests/                   env (Docker), php, e2e (Playwright), vectors
```

## 4. Build

```bash
npm ci
npm run build      # or npm run watch
npm run i18n       # renews languages/; needs gettext and the test site. Write new msgstr in the .po, run again
tests/env/translations.sh   # current, complete, loaded
./build.sh         # dist/openforms.zip
```

Do not edit `assets/public/form.js`, `*.min.*`, `assets/admin/*.js|css` or `assets/blocks/`: they are built.

## 5. Tests

```bash
tests/env/setup.sh        # site on http://localhost:8150, mail on :8151
tests/env/php.sh          # all PHP suites; php.sh core logic for some
tests/env/syntax.sh       # every PHP file with PHP 7.4; PHP=8.5 tests/env/syntax.sh for another version
tests/env/plugin-check.sh # Plugin Check of WordPress.org on dist/openforms.zip, no errors allowed
npm run test:e2e          # browser tests
```

- A suite is `tests/php/{name}-test.php` and ends with `opf_done()`.
- The site is shared and may be in use while tests run: create your own data and delete it, put settings back, never reset. To test upgrade or uninstall, point `$wpdb` at copies of the tables.
- Playwright and `php.sh` take turns on a test site through `tests/env/lock.js`: a waiting run says who holds it, `OPF_LOCK_WAIT` sets the seconds. For runs side by side use another site (`COMPOSE_PROJECT_NAME`, `OPF_PORT`).
- A new suite takes turns with the others. Add it to `side` in `tests/env/php.sh` only if it writes nothing to the site.
- Counters of the anti-bot live an hour: a suite repeated soon after can meet its own limits.
- The examples of `README.md` are run by `docs-test.php`.
- To test on the oldest WordPress and PHP, on a site of its own: `OPF_WP_IMAGE=wordpress:php7.4-apache OPF_CLI_IMAGE=wordpress:cli-php7.4 OPF_WP_VERSION=6.5.5`.

## 6. Checks and release

- `.github/workflows/checks.yml` runs all of the above on pull requests and on the main branch. A new browser test file goes in one of its groups.
- To release: same version in the header, `OPENFORMS_VERSION`, `Stable tag` and the changelog (`node tools/version.mjs` checks them), then push the tag `v1.2.3`. `release.yml` repeats the checks and publishes the ZIP that was checked.
- WordPress.org is sent the same ZIP only when the repository variable `WORDPRESS_ORG_DEPLOY` is `true`.
