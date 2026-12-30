# Third-party data

Licence of the plugin: GPL v2 or later. Everything below is compatible with it.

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
- The table has not been checked country by country against the current ITU notices. Corrections: edit the table and rebuild, or use the filter `openforms_country`.

## Rebuilding

`node tools/countries.mjs [cache directory]` writes everything again. It downloads about 250 small files, one at a time.
