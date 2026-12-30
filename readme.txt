=== OpenForms ===
Contributors: lucafont
Tags: forms, contact form, multilingual, anti-spam, privacy
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free multilingual forms that work with and without JavaScript, with stored entries, e-mail, a local anti-bot with quarantine and privacy tools.

== Description ==

OpenForms makes the forms of your site and keeps the answers in your own database. There is no paid version and no account to create.

= What it does =

* Text, name, e-mail, telephone, address, country, choice, date, consent and many more fields.
* Several pages, conditions, a limit of answers, opening and closing dates, ready-made forms.
* One form holds all its languages, right to left included. It offers the languages of OpenTranslate or Polylang when one of them is active.
* A block, also split into its parts, a shortcode, PHP functions, block bindings and Elementor widgets.
* A list of the answers with search and notes, and export as CSV or JSON.
* E-mail notifications with a queue, retries and a log, and a copy for the person who wrote.
* A local anti-bot with quarantine. Nothing it stops is thrown away.
* Automatic deletion and the export and erasure tools of WordPress.

= Good to know =

* Without JavaScript the anti-bot is stricter: with the default settings a message with 2 or more links goes to quarantine.
* "Sent" in the mail log means that WordPress accepted the message, not that it was delivered.
* Telephone rules do not come from an official source. They are kept wide, so some wrong numbers are accepted.
* Behind a proxy or a CDN, a developer should tell the plugin where the visitor's address is, with the filter `openforms_client_ip`.
* WP-Cron should run to retry e-mails and to delete old entries. Where it has not been seen to run, e-mails are sent at the end of the visitor's request.
* This version has no file upload field and no payments, and its own texts are in English and Italian; the texts of your forms can be in any language.

== Installation ==

1. Upload the zip in Plugins > Add New > Upload Plugin and activate it.
2. Open OpenForms, choose a ready-made form and publish it.
3. Add the Form block to a page, or the shortcode `[openforms id="1"]`.

== Frequently Asked Questions ==

= What is stored about a visitor? =

The answers, date, language, page address, user account if logged in, a keyed hash of the e-mail address, the spam score with its reasons and the e-mails prepared for the message. The IP address only if you switch it on. For the anti-bot, short-lived keyed hashes of network, e-mail address and long texts. No cookies are set.

= How long are answers kept? =

For ever, unless you set a number of days for the site or for a form.

= Can a visitor ask for export or erasure? =

Yes, through Tools > Export Personal Data and Erase Personal Data of WordPress, by e-mail address.

= Is data sent to other services? =

The plugin calls no web service. See "External services".

= What happens when I delete the plugin? =

Forms and answers stay, unless you turn on "delete data" in the settings.

== External services ==

OpenForms uses no web service: it makes no HTTP request to other servers, and visitor pages load nothing from them. Two things leave your server:

* To see whether the domain of an e-mail address can receive mail, your server asks its DNS resolver about that domain, and about wordpress.org to see that the resolver works. A developer can switch this off with the filter `openforms_dns_check`, returning false.
* E-mails are sent through the mail service of your site.

== Source code ==

The minified scripts and styles are built with esbuild. Their readable sources are in the plugin: `src/`, and the `.js` and `.css` files beside the `.min` ones in `assets/public/`. To build: `npm ci` and `npm run build`.

== Changelog ==

= 0.1.0 =
* First version: form editor, form blocks, entries, e-mail, copy for the sender, local anti-bot with quarantine and privacy tools.
