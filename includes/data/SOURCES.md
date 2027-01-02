# Third-party data

Licence of the plugin: GPL v2 or later. Everything below is compatible with GPL v2. mPDF is under version 2 only, so the plugin together with it can be passed on under GPL v2, not under a later version alone.

## Address rules: `includes/data/countries/{CC}.php`

- Source: Google Address Data Service, `https://chromium-i18n.appspot.com/ssl-address/data`, the metadata used by [google/libaddressinput](https://github.com/google/libaddressinput).
- Licence: Creative Commons Attribution 4.0 (CC BY 4.0). The repository's README says: "Source code licensed under the Apache 2.0. Data licensed under the CC-BY 4.0". Only the data is used, none of the source code.
- Compatibility: the FSF lists CC BY 4.0 as compatible with all versions of the GNU GPL (<https://www.gnu.org/licenses/license-list.html#ccby>).
- Attribution: "Address data: Google, libaddressinput, CC BY 4.0 (<https://creativecommons.org/licenses/by/4.0/>)". Changes: reduced to part order, required parts, postcode rule and example, label kinds and region lists, rewritten as PHP arrays; the Argentinian postcode rule is loosened to accept the four-digit and five-character forms.
- Last read: 30 December 2026. Each file carries the date it was built (`checked`).

## Country names: `includes/data/countries/names/`

- Source: Unicode CLDR 45, through `Intl.DisplayNames` of Node.js 20.
- Licence: Unicode License v3 (<https://www.unicode.org/license.txt>), a permissive licence compatible with the GPL. Its notice must travel with the data:

```text
UNICODE LICENSE V3

COPYRIGHT AND PERMISSION NOTICE

Copyright © 1991-2026 Unicode, Inc.

NOTICE TO USER: Carefully read the following legal agreement. BY
DOWNLOADING, INSTALLING, COPYING OR OTHERWISE USING DATA FILES, AND/OR
SOFTWARE, YOU UNEQUIVOCALLY ACCEPT, AND AGREE TO BE BOUND BY, ALL OF THE
TERMS AND CONDITIONS OF THIS AGREEMENT. IF YOU DO NOT AGREE, DO NOT
DOWNLOAD, INSTALL, COPY, DISTRIBUTE OR USE THE DATA FILES OR SOFTWARE.

Permission is hereby granted, free of charge, to any person obtaining a
copy of data files and any associated documentation (the "Data Files") or
software and any associated documentation (the "Software") to deal in the
Data Files or Software without restriction, including without limitation
the rights to use, copy, modify, merge, publish, distribute, and/or sell
copies of the Data Files or Software, and to permit persons to whom the
Data Files or Software are furnished to do so, provided that either (a)
this copyright and permission notice appear with all copies of the Data
Files or Software, or (b) this copyright and permission notice appear in
associated Documentation.

THE DATA FILES AND SOFTWARE ARE PROVIDED "AS IS", WITHOUT WARRANTY OF ANY
KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF
MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT OF
THIRD PARTY RIGHTS.

IN NO EVENT SHALL THE COPYRIGHT HOLDER OR HOLDERS INCLUDED IN THIS NOTICE
BE LIABLE FOR ANY CLAIM, OR ANY SPECIAL INDIRECT OR CONSEQUENTIAL DAMAGES,
OR ANY DAMAGES WHATSOEVER RESULTING FROM LOSS OF USE, DATA OR PROFITS,
WHETHER IN AN ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION,
ARISING OUT OF OR IN CONNECTION WITH THE USE OR PERFORMANCE OF THE DATA
FILES OR SOFTWARE.

Except as contained in this notice, the name of a copyright holder shall
not be used in advertising or otherwise to promote the sale, use or other
dealings in these Data Files or Software without prior written
authorization of the copyright holder.
```

## Telephone rules

- Source: a table in `tools/countries.mjs`, written by the AI model that built this plugin (Claude, by Anthropic) from what it knows of the public national numbering plans (ITU-T E.164). No document was consulted while writing it.
- For each territory: calling code, shortest and longest national number, trunk prefix, and the first digits and length used for the example.
- Ranges are kept wide: the tool adds a margin of one digit below and three above (never past the 15 digits of E.164), except for calling codes 1 and 7, which have one length, and for the countries listed with their own range in the tool. A real number must not be refused, so some wrong ones are accepted.
- Examples are not real or recalled numbers: the tool builds each one from the first digits of the table followed by the run 2345678901... up to the length of the table. One may coincide by chance with an assigned number or with another library's example.
- No code or metadata of libphonenumber is used or shipped.
- The table has not been checked country by country against the current ITU notices. Corrections: edit the table and rebuild, or use the filter `liberonda_forms_country`.

## Icons: `includes/data/icons/`

- Source: [Lucide](https://lucide.dev) 1.97.0, npm package `lucide-static`. 638 of its icons, reduced to their shapes; the search words and themes are ours.
- Licence: ISC; the icons that come from Feather are under the MIT licence. Both are compatible with the GPL. The notice of the package:

```text
ISC License

Copyright (c) 2026 Lucide Icons and Contributors

Permission to use, copy, modify, and/or distribute this software for any
purpose with or without fee is hereby granted, provided that the above
copyright notice and this permission notice appear in all copies.

THE SOFTWARE IS PROVIDED "AS IS" AND THE AUTHOR DISCLAIMS ALL WARRANTIES
WITH REGARD TO THIS SOFTWARE INCLUDING ALL IMPLIED WARRANTIES OF
MERCHANTABILITY AND FITNESS. IN NO EVENT SHALL THE AUTHOR BE LIABLE FOR
ANY SPECIAL, DIRECT, INDIRECT, OR CONSEQUENTIAL DAMAGES OR ANY DAMAGES
WHATSOEVER RESULTING FROM LOSS OF USE, DATA OR PROFITS, WHETHER IN AN
ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION, ARISING OUT OF
OR IN CONNECTION WITH THE USE OR PERFORMANCE OF THIS SOFTWARE.

---

The following Lucide icons are derived from the Feather project:

airplay, alert-circle, alert-octagon, alert-triangle, aperture, arrow-down-circle, arrow-down-left, arrow-down-right, arrow-down, arrow-left-circle, arrow-left, arrow-right-circle, arrow-right, arrow-up-circle, arrow-up-left, arrow-up-right, arrow-up, at-sign, calendar, cast, check, chevron-down, chevron-left, chevron-right, chevron-up, chevrons-down, chevrons-left, chevrons-right, chevrons-up, circle, clipboard, clock, code, columns, command, compass, corner-down-left, corner-down-right, corner-left-down, corner-left-up, corner-right-down, corner-right-up, corner-up-left, corner-up-right, crosshair, database, divide-circle, divide-square, dollar-sign, download, external-link, feather, frown, hash, headphones, help-circle, info, italic, key, layout, life-buoy, link-2, link, loader, lock, log-in, log-out, maximize, meh, minimize, minimize-2, minus-circle, minus-square, minus, monitor, moon, more-horizontal, more-vertical, move, music, navigation-2, navigation, octagon, pause-circle, percent, plus-circle, plus-square, plus, power, radio, rss, search, server, share, shopping-bag, sidebar, smartphone, smile, square, table-2, tablet, target, terminal, trash-2, trash, triangle, tv, type, upload, x-circle, x-octagon, x-square, x, zoom-in, zoom-out

The MIT License (MIT) (for the icons listed above)

Copyright (c) 2013-present Cole Bemis

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

- Rebuild: unpack `lucide-static` (`npm pack lucide-static`) in a folder outside the plugin and run `node tools/icons.mjs [folder]/package`.

## List of fonts: `includes/data/fonts.php`

- Source: names, kinds and weights of 135 families of [Google Fonts](https://fonts.google.com), read from the npm package `google-font-metadata` 6.0.8 (MIT). Only these facts are used, no code.
- No font file is shipped. When an administrator chooses a family, the server of the site downloads it from Google Fonts and keeps it in `uploads/liberonda-forms/fonts`. The families are published under the SIL Open Font License, the Apache License or the Ubuntu Font Licence, which allow it.

## Flags: `assets/public/flags.webp`

- Source: [flag-icons](https://github.com/lipis/flag-icons) 7.10.0, the flags of the countries in `includes/data/countries`, drawn as one small picture.
- Licence: MIT.
- Rebuild: `npm pack flag-icons` in a folder outside the plugin, unpack it and run `node tools/flags.mjs [folder]/package`.

```text
The MIT License (MIT)

Copyright (c) 2013 Panayiotis Lipiridis

Permission is hereby granted, free of charge, to any person obtaining a copy of
this software and associated documentation files (the "Software"), to deal in
the Software without restriction, including without limitation the rights to
use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies
of the Software, and to permit persons to whom the Software is furnished to do
so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

## Script of Friendly Captcha: `assets/public/vendor/friendly-captcha/`

- Source: npm package `@friendlycaptcha/sdk` 1.1.6, unchanged: `site.min.js` and, readable, `site.js`. https://github.com/FriendlyCaptcha/friendly-captcha-sdk
- Licence: Mozilla Public License 2.0 (`LICENSE.txt` beside it). It is not marked "Incompatible With Secondary Licenses", so it may be passed on together with a work under the GPL (section 3.3).
- The documentation of the service lets a site serve it itself: https://developer.friendlycaptcha.com/docs/v2/getting-started/install. Only a form with Friendly Captcha loads it.
- Update: `npm pack @friendlycaptcha/sdk`, copy the three files, change `SDK` in `includes/captcha/class-friendly.php` and this text.

## Rebuilding the countries

`node tools/countries.mjs [cache directory]` writes everything again. It downloads about 250 small files, one at a time.

## Marks of services

`assets/brand/services/marks.json` holds colour and outline of the marks shown in Liberonda Forms > Integrations, taken from Simple Icons 16.42.0 (https://simpleicons.org, npm package `simple-icons`), licence CC0 1.0. The licence covers the drawing, not the trademark: the marks belong to their owners and only say which service is meant.

What the owners say about showing the mark for an integration, read on 30 December 2026:

- Allowed or offered for this use: GitHub (https://github.com/logos, "Show integration"), n8n (https://guidelines.n8n.design/logo), ClickUp (https://clickup.com/brand, white or black), Campaign Monitor (https://www.campaignmonitor.com/company/brand/), Airtable (https://airtable.com/newsroom).
- No clear answer found, mark shown: Brevo, Google Analytics, Google Calendar, Google Chat, Google Sheets, Help Scout, HubSpot, IFTTT, Intercom, Kit, Mailchimp, Make, Meta, Notion, Telegram, Vonage, WhatsApp, Zapier, Zendesk, Zoho.
- Not allowed, or only in colours and shapes that this page does not use, so an icon is shown: Slack (https://slack.com/terms-of-service/slack-brand), Twilio (https://www.twilio.com/legal/logo-use), Discord (https://discord.com/branding), Cloudflare Turnstile (https://www.cloudflare.com/trademark/), Salesforce (https://www.salesforce.com/company/legal/tmcusageguidelines/), Jira and Trello (https://www.atlassian.com/legal/trademark), Asana (https://asana.com/brand), Dropbox (https://www.dropbox.com/branding), Google Drive (https://developers.google.com/drive/web/branding).
- No mark in Simple Icons and no permission found, so an icon is shown: reCAPTCHA, hCaptcha and the others.

`assets/brand/services/icons.json` holds the icons shown instead: shapes of Lucide, copied from `includes/data/icons/shapes.php` (licence under "Icons").

## Marks of social networks: `assets/mail/`

Pictures for the links in e-mails, drawn by `tools/social.mjs`. The marks belong to their owners and only say where a link leads.

## Font of the panel: `assets/admin/fonts/`

Schibsted Grotesk by The Schibsted-Grotesk Project Authors, SIL Open Font License 1.1 (`OFL.txt` beside it), from https://github.com/schibsted/schibsted-grotesk.

## PDF library and fonts

`includes/lib/vendor-prefixed` holds these libraries, moved under the namespace `LiberondaFormsLib` by `node tools/pdf-lib.mjs`, so that a copy in another plugin does not clash. Nothing else is changed, except that parts the plugin does not use are left out. Each has its licence in its folder.

- mPDF 8.3.3, GPL-2.0-only: https://github.com/mpdf/mpdf
- setasign/fpdi 2.6.12, myclabs/deep-copy 1.13.4, psr/log and psr/http-message, MIT
- mpdf/psr-log-aware-trait and mpdf/psr-http-message-shim, MIT according to their `composer.json` (in `Mpdf/src`)
- Inside mPDF: `TTFontFile.php` is marked LGPL and `Conversion/DecToRoman.php` GPL v2 or later; `Mpdf/CREDITS.txt` names the other authors

`includes/lib/fonts` holds Noto fonts by the Noto Project Authors, SIL Open Font License 1.1 (`OFL.txt`), from Google Fonts. They have no reserved font name. The copyright line of each family is in the file itself. `tools/pdf-fonts.mjs` writes the tables GSUB, GPOS and GDEF again in a form mPDF can read; no letter is redrawn. Fonts for Chinese, Japanese and Korean, under the same licence, are fetched from Google Fonts only when the owner asks for them in the editor.
