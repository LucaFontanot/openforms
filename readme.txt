=== Liberonda Forms ===
Contributors: lucafont
Tags: forms, contact form, multilingual, anti-spam, privacy
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free multilingual forms that work with and without JavaScript, with a visual editor, e-mails, integrations and an anti-bot on your own server.

== Description ==

Liberonda Forms makes the forms of your site and keeps the answers in your own database. There is no paid version and no account to create.

= What it does =

* 55 kinds of field. 43 take an answer: text, name, e-mail, telephone, address, choices, dates, ratings, tables of answers, ranking, sliders, consents, file upload, signature, products, quantities, calculations, payments and groups of fields that repeat, such as one for each participant. The others are titles, texts, pictures, videos, maps, sections and pages.
* 88 ready forms to start from, such as contacts, quotes, bookings, orders, surveys, sign-ups and contracts.
* File uploads that arrive in pieces, in a private folder, and signatures drawn or typed.
* Totals and formulas, worked out in the browser and again on the server.
* Payments with Stripe, PayPal, Mollie, Satispay, Nexi, SumUp, Square, Authorize.net, Razorpay, PagBank, PayFast, bank transfer or in person: fixed amounts, totals, donations, subscriptions, discount codes and refunds. People pay on the page of the provider.
* Conditions on fields, choices, pages, e-mails and messages.
* One question at a time, with a welcome and a last look at the answers, or all together. In the page, or as a pop-up, a corner box, a side panel, full screen or a bar, opened by a button, after some seconds, while scrolling or when somebody is about to leave.
* Save and continue later: the answers stay in the browser of the visitor, or on your site behind a private link. If you want, you also see entries that were not finished.
* Limits: opening hours, number of entries, once per person, password, age, roles, e-mail addresses, countries, and places for each choice with a waiting list.
* Statistics without cookies: how many people see, start and send each form and where they stop, and a summary of the answers with charts.
* Design: 31 ready looks, and colours, fonts, spacing and icons for the whole form or for one field. Google Fonts are kept on your site.
* An e-mail designer with blocks and 12 themes, attachments, confirmation of the address, your own mail server, a queue with retries and a log.
* After sending: give a file, make a PDF, add to the calendar, make an account, write a post, ask for your approval, show the entries on a page.
* 63 integrations for e-mail marketing, CRM, chat, SMS, automation, storage, projects, support and analytics, with a webhook for the rest.
* A local anti-bot with quarantine: nothing it stops is thrown away. If you want more, reCAPTCHA, hCaptcha, Cloudflare Turnstile, Friendly Captcha and Akismet.
* One form holds all its languages, right to left included. It offers the languages of Liberonda Translate or Polylang when one of them is active.
* A block, also split into its parts, shortcodes, PHP functions, block bindings and Elementor widgets.
* A list of the answers with search, notes and corrections, and export as CSV or JSON.
* Automatic deletion and the export and erasure tools of WordPress.

= Good to know =

* Without JavaScript the anti-bot is stricter: with the default settings a message with 2 or more links goes to quarantine. A captcha cannot be solved without JavaScript either, so such messages go to quarantine.
* "Sent" in the mail log means that the message was handed over, not that it was delivered.
* Telephone rules do not come from an official source. They are kept wide, so some wrong numbers are accepted.
* Behind a proxy or a CDN, a developer should tell the plugin where the visitor's address is, with the filter `liberonda_forms_client_ip`.
* WP-Cron should run to retry e-mails and to delete old entries. Where it has not been seen to run, e-mails are sent at the end of the visitor's request.
* The plugin's own texts are in English and Italian; the texts of your forms can be in any language.

== Installation ==

1. Upload the zip in Plugins > Add New > Upload Plugin and activate it.
2. Open Liberonda Forms, choose a ready-made form and publish it.
3. Add the Form block to a page, or the shortcode `[liberonda_forms id="1"]`.

== Frequently Asked Questions ==

= What is stored about a visitor? =

The answers with the files sent, date, language, page address, user account if logged in, a keyed hash of the e-mail address, the spam score with its reasons and the e-mails prepared for the message. The IP address only if you switch it on. For the anti-bot and the limits of uploads, short-lived keyed hashes of network, e-mail address and long texts. A form connected to Google Analytics or Meta also keeps the numbers in the cookies those services have already set, and for Meta the name of the browser.

For the statistics, numbers for each day that say nothing about a single person. Answers that were not sent are kept on your site only if you switch on "Save and continue later" or the unfinished entries, and for the days you choose. A payment keeps its amount, state and reference, never a card number. A form with a limit for each person keeps a hash that tells whether somebody sent it already.

= Are cookies set? =

Liberonda Forms sets none, except the usual login cookie of WordPress when a form makes an account and you chose to log the person in. The browser of the visitor remembers some things in its own storage: that a pop-up was closed, answers not sent yet if you switch that on, a random number for the limit by browser. A captcha, a video or a map can set cookies of its own once it is loaded.

= Where are uploaded files? =

In a folder of your uploads that is closed to visitors on Apache and IIS. On nginx the names, which cannot be guessed, protect them, and the panel says how to close the folder. Files are given out only through signed links. A file whose form was never sent is deleted after a day.

= How long are answers kept? =

For ever, unless you set a number of days for the site or for a form.

= Can a visitor ask for export or erasure? =

Yes, through Tools > Export Personal Data and Erase Personal Data of WordPress, by e-mail address.

= Is data sent to other services? =

Only to those you connect or choose in a form. "External services" says which, what they receive and when.

= What happens when I delete the plugin? =

Forms and answers stay, unless you turn on "Delete all forms and entries" in the settings.

== External services ==

A new installation contacts none of the services below. Each one works only after you connect it or choose it in a form. Keys are stored encrypted and are never shown again.

**When data leaves.** Services in the groups from "E-mail marketing" to "Analytics and ads" are asked by your server, never by the visitor's browser: after an accepted message, if the form has a connection to the service, and when you test a connection or the editor reads your lists from it. They receive the values you map in the connection, which are named here. Many let you add more fields. Passwords are never sent, and answers marked as sensitive only if you switch that on. Every service also sees the address of your server, and the key of your account.

= Always there =

* DNS: to see whether the domain of an e-mail address can receive mail, your server asks its own DNS resolver about that domain, and about wordpress.org to see that the resolver works. A button in the settings also reads the SPF, DKIM and DMARC records of your sender. The filter `liberonda_forms_dns_check`, returning false, switches both off.
* E-mails leave through the mail service of your site, or through the mail server you enter in the settings. Its owner receives the whole e-mails, under its own terms.

= Captcha and anti-spam =

A captcha loads its script in pages with a form that uses it: with the page, when someone starts the form, or after consent, as you choose. When the form is sent, your server sends the answer of the captcha, with your secret key, to the service.

* Google reCAPTCHA (v2, invisible and v3) and reCAPTCHA Enterprise: Google receives the visitor's IP address, browser data and behaviour on the page, and can set cookies. Enterprise runs in your own Google Cloud project, under the [Google Cloud terms](https://cloud.google.com/terms). [Terms](https://policies.google.com/terms), [privacy](https://policies.google.com/privacy).
* hCaptcha: IP address, browser data and behaviour on the page. [Terms](https://www.hcaptcha.com/terms), [privacy](https://www.hcaptcha.com/privacy).
* Cloudflare Turnstile: IP address and browser data. [Terms](https://www.cloudflare.com/website-terms/), [privacy](https://www.cloudflare.com/turnstile-privacy-policy/).
* Friendly Captcha: IP address and browser data. [Terms](https://friendlycaptcha.com/legal/terms/), [privacy](https://friendlycaptcha.com/legal/privacy-end-users/). Its script comes with the plugin; the check itself talks to eu.frcapi.com or global.frcapi.com.
* Akismet: no script. Before a message is accepted, your server sends its text answers, except those marked as sensitive, name, e-mail address, the visitor's IP address and browser, and the page. [Terms](https://akismet.com/tos/), [privacy](https://automattic.com/privacy/).

= Shown in a form =

* YouTube (youtube-nocookie.com): for a video field, loaded only when the visitor presses play. Google receives the IP address, browser data and the address of your site. [Terms](https://www.youtube.com/t/terms), [privacy](https://policies.google.com/privacy).
* Vimeo: the same. [Terms](https://vimeo.com/terms), [privacy](https://vimeo.com/privacy).
* OpenStreetMap: for a map field, loaded only when the visitor asks for the map: IP address, browser data and the place shown. [Terms](https://osmfoundation.org/wiki/Terms_of_Use), [privacy](https://osmfoundation.org/wiki/Privacy_Policy).
* Google Maps: the same. [Terms](https://maps.google.com/help/terms_maps/), [privacy](https://policies.google.com/privacy).
* A video field can also play a file from any address you write there, after a click.
* Google Calendar and Outlook.com: links to add an appointment. Its title, time, place and details are in the link, and go there only when the person follows it. Google: [terms](https://policies.google.com/terms), [privacy](https://policies.google.com/privacy); Microsoft: [terms](https://www.microsoft.com/en-us/servicesagreement/), [privacy](https://privacy.microsoft.com/en-us/privacystatement).
* Google Fonts: when you choose one of its fonts, or a Chinese, Japanese or Korean font for a PDF, your server downloads the files and keeps them. Visitors load them from your site. Google receives the name of the font and the address of your server. [Terms](https://developers.google.com/terms), [privacy](https://developers.google.com/fonts/faq/privacy).

= E-mail marketing =

* ActiveCampaign: e-mail address, name, phone, lists, tags. [Terms](https://www.activecampaign.com/legal/terms-of-service), [privacy](https://www.activecampaign.com/legal/privacy-policy).
* AWeber: e-mail address, name, list, tags. [Terms](https://www.aweber.com/service-agreement.htm), [privacy](https://www.aweber.com/privacy.htm).
* Brevo: e-mail address, lists; for an SMS the phone number and the text. [Terms](https://www.brevo.com/legal/termsofuse/), [privacy](https://www.brevo.com/legal/privacypolicy/).
* Campaign Monitor: e-mail address, name, list, consent to be measured. [Terms](https://www.campaignmonitor.com/policies/#terms-of-use), [privacy](https://www.campaignmonitor.com/policies/#privacy-policy).
* Constant Contact: e-mail address, name, phone, company, job, lists. [Terms](https://www.constantcontact.com/legal/terms), [privacy](https://www.constantcontact.com/legal/privacy-center).
* Drip: e-mail address, name, phone, tags. [Terms](https://www.drip.com/terms), [privacy](https://www.drip.com/privacy).
* GetResponse: e-mail address, name, list, tags. [Terms](https://www.getresponse.com/legal), [privacy](https://www.getresponse.com/legal/privacy).
* Kit (ConvertKit): e-mail address, first name, tags. [Terms](https://kit.com/terms), [privacy](https://kit.com/privacy).
* Klaviyo: e-mail address, name, phone, consent, list. [Terms](https://www.klaviyo.com/legal/terms-of-service), [privacy](https://www.klaviyo.com/legal/privacy/privacy-notice).
* Mailchimp: e-mail address, audience, tags, groups. [Terms](https://mailchimp.com/legal/terms/), [privacy](https://www.intuit.com/privacy/statement/).
* MailerLite: e-mail address, groups. [Terms](https://www.mailerlite.com/legal/terms-of-service), [privacy](https://www.mailerlite.com/legal/privacy-policy).
* Mailjet: e-mail address, name, list. [Terms](https://www.mailjet.com/legal/terms/), [privacy](https://www.mailjet.com/legal/privacy-policy/).
* Moosend: e-mail address, name, list, tags. [Terms](https://moosend.com/terms/), [privacy](https://moosend.com/privacy-policy/).
* Omnisend: e-mail address, name, phone, consents, tags. [Terms](https://www.omnisend.com/terms/), [privacy](https://www.omnisend.com/privacy/).
* Sender: e-mail address, name, phone, groups. [Terms](https://www.sender.net/terms-of-service/), [privacy](https://www.sender.net/privacy-policy/).
* SendGrid Marketing (Twilio): e-mail address, name, phone, lists. [Terms](https://www.twilio.com/en-us/legal/tos), [privacy](https://www.twilio.com/en-us/legal/privacy).
* FluentCRM, MailPoet, Mailster and The Newsletter Plugin are plugins of your own site: Liberonda Forms hands them the contact there and makes no request.

= CRM =

* Freshsales: e-mail address, name, phone. [Terms](https://www.freshworks.com/terms/), [privacy](https://www.freshworks.com/privacy/).
* HubSpot: e-mail address, name, phone, company; subject, message and amount of a deal or ticket. [Terms](https://legal.hubspot.com/terms-of-service), [privacy](https://legal.hubspot.com/privacy-policy).
* Keap: e-mail address, name, phone, company, tags, reason of the consent. [Terms](https://keap.com/legal/terms-of-service), [privacy](https://keap.com/legal/privacy-policy).
* Pipedrive: e-mail address, name, phone, message; subject and amount of a deal. [Terms](https://www.pipedrive.com/en/terms-of-service), [privacy](https://www.pipedrive.com/en/privacy).
* Salesforce: the fields you map to a record; with Web-to-Lead: name, company, e-mail address, phone, source, message and the address of your site. [Terms](https://www.salesforce.com/company/legal/agreements/), [privacy](https://www.salesforce.com/company/legal/privacy/).
* Zoho CRM: the fields you map to a record. [Terms](https://www.zoho.com/terms.html), [privacy](https://www.zoho.com/privacy.html).

= Chat =

Each receives the title and text you write, usually with the answers, and, except Telegram, a link to the entry if you leave it on.

* Discord: posts in a channel. [Terms](https://discord.com/terms), [privacy](https://discord.com/privacy).
* Google Chat: posts in a space. [Terms](https://cloud.google.com/terms), [privacy](https://cloud.google.com/terms/cloud-privacy-notice).
* Slack: posts in a channel. [Terms](https://slack.com/terms-of-service), [privacy](https://slack.com/trust/privacy/privacy-policy).
* Microsoft Teams: posts in a channel or chat. [Terms](https://www.microsoft.com/en-us/servicesagreement/), [privacy](https://privacy.microsoft.com/en-us/privacystatement).
* Telegram: writes to a chat through your bot. [Terms](https://telegram.org/tos), [privacy](https://telegram.org/privacy).

= SMS and WhatsApp =

* Skebby: phone number, sender and text. [Terms](https://www.skebby.it/wp-content/uploads/Contratto-SKEBBY.pdf), [privacy](https://www.skebby.it/wp-content/uploads/Informativa-Privacy-Estesa-SKEBBY.pdf).
* Twilio: phone number, sender and text, or the values of a WhatsApp template. [Terms](https://www.twilio.com/en-us/legal/tos), [privacy](https://www.twilio.com/en-us/legal/privacy).
* Vonage: phone number, sender and text. [Terms](https://www.vonage.com/legal/), [privacy](https://www.vonage.com/legal/privacy-policy/).
* WhatsApp Cloud API (Meta): phone number, name of the template and its values. [Terms](https://www.facebook.com/legal/WhatsApp-Business-Platform-Cloud-API), [privacy](https://www.facebook.com/privacy/policy/).

= Automation =

Each receives what you choose: the whole message (answers with their labels, title of the form, date, page, language and link to the entry) or only the values you name.

* IFTTT: starts an applet. [Terms](https://ifttt.com/terms), [privacy](https://ifttt.com/privacy).
* Integrately: starts an automation. [Terms](https://integrately.com/home/terms), [privacy](https://integrately.com/home/privacy).
* Make: starts a scenario. [Terms](https://www.make.com/en/terms-and-conditions), [privacy](https://www.make.com/en/privacy-notice).
* n8n: starts a workflow, in its cloud or on a server of yours. [Terms](https://n8n.io/legal/), [privacy](https://n8n.io/legal/privacy/).
* Pabbly Connect: starts a workflow. [Terms](https://www.pabbly.com/terms-conditions/), [privacy](https://www.pabbly.com/privacy-policy/).
* Zapier: starts a Zap. [Terms](https://zapier.com/legal/terms-of-service), [privacy](https://zapier.com/privacy).
* Webhook: any address you enter. The terms are those of its owner.

= Sheets and storage =

* Airtable: the fields you map to a record. [Terms](https://www.airtable.com/company/tos), [privacy](https://www.airtable.com/company/privacy).
* Dropbox: uploaded files, or the message as a file, as you choose. [Terms](https://www.dropbox.com/terms), [privacy](https://www.dropbox.com/privacy).
* Google Drive: the same. [Terms](https://policies.google.com/terms), [privacy](https://policies.google.com/privacy).
* Google Sheets: the columns you map. [Terms](https://policies.google.com/terms), [privacy](https://policies.google.com/privacy).
* OneDrive: uploaded files, or the message as a file. [Terms](https://www.microsoft.com/en-us/servicesagreement/), [privacy](https://privacy.microsoft.com/en-us/privacystatement).
* Amazon S3: the same. A compatible storage of another company can be entered instead, and then its terms count. [Terms](https://aws.amazon.com/service-terms/), [privacy](https://aws.amazon.com/privacy/).

= Projects and calendar =

Each receives the title and text you write, usually with answers, and the options named here.

* Asana: task with project, person in charge and date. [Terms](https://asana.com/terms), [privacy](https://asana.com/terms/privacy-statement).
* ClickUp: task with list, tags and priority. [Terms](https://clickup.com/terms), [privacy](https://clickup.com/terms/privacy).
* GitHub: issue with labels. [Terms](https://docs.github.com/en/site-policy/github-terms/github-terms-of-service), [privacy](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement).
* Google Calendar: appointment with date, time and place. [Terms](https://policies.google.com/terms), [privacy](https://policies.google.com/privacy).
* Jira: issue with project, type and labels. [Terms](https://www.atlassian.com/legal/cloud-terms-of-service), [privacy](https://www.atlassian.com/legal/privacy-policy).
* monday.com: item with board and columns. [Terms](https://monday.com/l/legal/tos/), [privacy](https://monday.com/l/privacy/privacy-policy/).
* Notion: page with properties. [Terms](https://www.notion.com/terms), [privacy](https://www.notion.com/trust/privacy-policy).
* Trello: card with list, labels and date. [Terms](https://www.atlassian.com/legal/cloud-terms-of-service), [privacy](https://www.atlassian.com/legal/privacy-policy).

= Customer support =

Each receives the name and e-mail address of the visitor and the message.

* Freshdesk: also phone, subject, priority and tags. [Terms](https://www.freshworks.com/terms/), [privacy](https://www.freshworks.com/privacy/).
* Help Scout: also subject and tags. [Terms](https://www.helpscout.com/company/legal/terms-of-service/), [privacy](https://www.helpscout.com/company/legal/privacy/).
* Intercom: also phone. [Terms](https://www.intercom.com/legal/terms-and-policies), [privacy](https://www.intercom.com/legal/privacy).
* Zendesk: also subject, group, priority and tags. [Terms](https://www.zendesk.com/company/agreements-and-terms/main-services-agreement/), [privacy](https://www.zendesk.com/company/agreements-and-terms/privacy-notice/).

= Analytics and ads =

* Google Analytics 4: an event with the title and number of the form, the page, the values you add and the visitor and session numbers in the cookies Google Analytics has already set on your site. [Terms](https://marketingplatform.google.com/about/analytics/terms/us/), [privacy](https://policies.google.com/privacy).
* Meta Conversions API: an event with the page, e-mail address, phone and name as SHA-256 hashes, the browser, and the numbers in the cookies Meta has already set on your site. [Terms](https://www.facebook.com/legal/technology_terms), [privacy](https://www.facebook.com/privacy/policy/).

= Payments =

Only for a form that asks for a payment, with a provider you connected. When a person starts to pay, your server sends the provider what is named here and the addresses of your site to come back to and to send notices to. The person then pays on the page of the provider, which sees their IP address and what they enter there: nothing of a card passes through your site. Afterwards your server asks the provider how the payment stands, and sends refunds and the end of a subscription when you order them. Testing the keys asks the provider about your account. Bank transfer and payment on the spot contact nobody.

* Authorize.net (Visa): amount, title, reference and e-mail address of the person. The page opens with a token that the browser of the person brings there. [Terms](https://www.authorize.net/about-us/terms.html), [privacy](https://www.visa.com/en-us/legal/privacy-policy).
* Mollie: amount, title, reference and language; for a subscription also the e-mail address. [Terms](https://www.mollie.com/legal/user-agreement), [privacy](https://www.mollie.com/legal/privacy).
* Nexi XPay: amount, title, reference, language and e-mail address of the person. [Terms](https://www.nexi.it/it/trasparenza), [privacy](https://www.nexi.it/it/privacy).
* PagBank (PagSeguro): amount, title and reference. [Terms](https://pagbank.com.br/sobre/regras-de-uso), [privacy](https://sobreuol.noticias.uol.com.br/normas-de-seguranca-e-privacidade/pagbank/).
* PayPal: amount, title, reference and language. For subscriptions a product and a plan with title and amount are added to your account. [Terms](https://www.paypal.com/legalhub/useragreement-full), [privacy](https://www.paypal.com/legalhub/privacy-full).
* PayFast: amount, title, reference, e-mail address of the person, your merchant ID and merchant key. The browser of the person brings them there in a signed form, as PayFast asks. Its notices are sent back to it by your server, to have them confirmed. Its terms are on [its site](https://payfast.io/), [privacy](https://payfast.io/privacy-policy/).
* Razorpay: amount, title, reference and e-mail address of the person; for a subscription no address. [Terms](https://razorpay.com/terms/), [privacy](https://razorpay.com/privacy-policy/).
* Satispay: amount and reference. When you enter an activation code, your server sends it with the public key it made. [Terms](https://www.satispay.com/en-it/legal-hub/terms-and-conditions/business/), [privacy](https://www.satispay.com/en-it/legal-hub/privacy-policy/).
* Square: amount, title, reference and e-mail address of the person. For subscriptions a plan with title and amount is added to your catalogue. [Terms](https://squareup.com/us/en/legal/general/ua), [privacy](https://squareup.com/us/en/legal/general/privacy).
* Stripe: amount, title, reference, language and e-mail address of the person. [Terms](https://stripe.com/legal/ssa), [privacy](https://stripe.com/privacy).
* SumUp: amount, title and reference. [Terms](https://www.sumup.com/en-gb/terms/), [privacy](https://www.sumup.com/en-gb/privacy/).

== Source code ==

The minified scripts and styles are built with esbuild. Their readable sources are in the plugin: `src/`, and the `.js` and `.css` files beside the `.min` ones in `assets/public/`. To build: `npm ci` and `npm run build`. The PDF library is mPDF, unchanged except for its namespace and the parts left out: `tools/pdf-lib.mjs` says how, and its source is at https://github.com/mpdf/mpdf.

== Credits and licences ==

The plugin includes work of others. Notices and details are in `includes/data/SOURCES.md`.

* mPDF 8.3.3, GPL 2.0 only, with FPDI, DeepCopy and the PSR interfaces, MIT.
* Noto fonts (PDF) and Schibsted Grotesk (panel), SIL Open Font License 1.1.
* Icons of Lucide, ISC, some of them from Feather, MIT.
* Flags of flag-icons, MIT.
* Address rules of Google libaddressinput, CC BY 4.0. Country names of Unicode CLDR, Unicode License 3.0.
* Marks of services from Simple Icons, CC0 1.0.

Names and marks of services and social networks belong to their owners. They only say which service is meant; no owner sponsors or endorses this plugin.

== Changelog ==

= 0.3.0 =
* Payments with Stripe, PayPal, Mollie, Satispay, Nexi, SumUp, Square, Authorize.net, Razorpay, PagBank, PayFast, bank transfer or in person: fixed amounts, totals, donations, subscriptions, discount codes, taxes and refunds. A page lists what was paid.
* New tab Display: one question at a time, pop-up, corner box, side panel, full screen or bar, with rules for when, where and to whom it opens. A page that shows only the form.
* Save and continue later, answers kept in the browser, unfinished entries and one reminder.
* Limits: opening hours, entries for each day or person, password, age, roles, e-mail addresses, countries, places for each choice with a waiting list.
* Statistics without cookies, and a summary of the answers with charts.
* Groups of fields that repeat, also in totals, e-mails, PDFs and exports.
* For developers: new hooks and routes, listed in the API document. "payment" and "repeater" are now field types of Liberonda Forms: a type of another plugin with one of these names must be renamed.

= 0.2.0 =
* New fields: file upload, signature, rating, scale, table of answers, ranking, slider, switch, colour, product, quantity, calculation, progressive number, and titles, texts, pictures, videos, maps, notices, buttons, lines and spaces.
* New editor: the form is edited as visitors see it, with the settings of each field beside it.
* Design: 31 ready looks, settings for every part of a form or of one field, icons, Google Fonts kept on the site, your own CSS.
* E-mail designer with blocks and themes, attachments, confirmation of the address, own mail server, check of the sender.
* Integrations page with 63 services. Captchas and Akismet.
* After sending: files, PDF, calendar, accounts, posts, approval, entries on pages.
* 88 ready forms.
* Names and addresses: "Names of the boxes" can be hidden or shown inside them.
* Languages: every text of a form is listed beside its translation, names of boxes and error messages included, and the page says when a translation is not published yet.
* For developers: new hooks, listed in the API document. A field type of another plugin whose name Liberonda Forms now uses must be renamed.

= 0.1.0 =
* First version: form editor, form blocks, entries, e-mail, copy for the sender, local anti-bot with quarantine and privacy tools.

== Upgrade Notice ==

= 0.3.0 =
The tables of the database are updated by themselves. Make a backup first. If the site keeps its pages in a cache, empty it after the update. Payments are new: try them in the test mode of your provider before you ask for money.

= 0.2.0 =
The tables of the database are updated by themselves. Make a backup first. If the site keeps its pages in a cache, empty it after the update. If another plugin adds field types, check them.
