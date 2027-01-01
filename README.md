# PHIL

**Proclaim Honestly, Interact Liberally: open PHP libraries and Symfony bundles for websites that publish, take part
and protect their visitors.**

PHIL is a set of small `phil/*` packages, each doing one thing: a library in plain PHP, usually paired with a Symfony
bundle that wires it into forms, validation, Twig, Doctrine and configuration. They are typed for PHPStan at its maximum
level and tested down to the mutation of every line of their domain.

This repository is the **monorepo** where every package is developed, tested and documented together. Each package is
then split into its own **read-only** repository, from which Composer installs it through Packagist.

## Principles

Twelve principles hold for every package; the [contribution guide](CONTRIBUTING.md#principles) turns each one into the
rules a change follows.

1. **Secure by default.** The careful settings are the ones you get without doing anything, and every input is
   treated as hostile until proven otherwise.
2. **Open, all of it.** Every package is MIT, developed in the open, with no contributor agreement to sign.
3. **Symfony-native.** If you know Symfony, you know where to look: Composer, a Flex recipe, a standard bundle, your
   usual configuration files.
4. **Bilingual, every language.** Documented in English and in French, kept in step; built for every language, not
   only ours.
5. **Private by design.** Built for Québec's Law 25 and the GDPR: nothing leaves for a third party unless the site
   says so.
6. **Fast, measured, worker-safe.** Speed is measured by benchmarks on the hot paths, not assumed, and every package
   is safe in a long-running worker.
7. **Accessible by default.** Semantic HTML first, usable with a keyboard and a screen reader, and never information
   carried by colour alone.
8. **A real need.** A package exists because a real site needs it; ideas without a user stay in incubation.
9. **Little to configure.** It works with no configuration; options exist only for genuine choices.
10. **Works alone, better together.** Each package is useful on its own; together they share names, configuration and
    extension points.
11. **Predictable and extensible.** Documented extension points let add-ons plug in without patches, and nothing
    happens by hidden magic.
12. **Proven quality.** PHPStan at its maximum, every mutant killed, every requirement at its latest published minor,
    the next PHP and Symfony tested from their first release candidate.

## Packages

### Enums

| Package | Description |
|---|---|
| [`phil/enums`](https://github.com/parler-haut-interagir-librement/enums) | Traits and attributes that make PHP enums easier to list, compare, describe and group into sets. |
| [`phil/enums-bundle`](https://github.com/parler-haut-interagir-librement/enums-bundle) | Your PHP enums in Symfony forms, translations, Twig, validation, Doctrine and API contracts. |

### Architecture

| Package | Description |
|---|---|
| [`phil/resource`](https://github.com/parler-haut-interagir-librement/resource) | Point at any record of your application by its kind and identifier, such as `page:42`. |
| [`phil/ddd`](https://github.com/parler-haut-interagir-librement/ddd) | The few types every bounded context shares, without a framework: identifiers, domain events, errors, command and query bus contracts. |
| [`phil/ddd-bundle`](https://github.com/parler-haut-interagir-librement/ddd-bundle) | phil/ddd in Symfony: command and query buses on Messenger, handler attributes, Doctrine identifier types and `make:ddd:*` commands. |
| [`phil/rector`](https://github.com/parler-haut-interagir-librement/rector) | Rector rules that upgrade an application from one version of a PHIL package to the next, applied only when that version is installed. |
| [`phil/references-bundle`](https://github.com/parler-haut-interagir-librement/references-bundle) | Know where each resource is used, and refuse to delete one that something still needs. |
| [`phil/trash-bundle`](https://github.com/parler-haut-interagir-librement/trash-bundle) | A trash for deleted pages and other resources: restore them, or purge them after a set time. |
| [`phil/tenancy-bundle`](https://github.com/parler-haut-interagir-librement/tenancy-bundle) | The active tenant of a multi-tenant application: resolved from the account or the host, kept by a fail-closed Doctrine filter, carried across Messenger, sessions, mail and caches. |
| [`phil/tenancy-database-bundle`](https://github.com/parler-haut-interagir-librement/tenancy-database-bundle) | A database for each tenant, or the shared one: the connection follows the tenant, migrations run per database, and a tenant moves from one database to another, verified and reversible. |
| [`phil/settings-bundle`](https://github.com/parler-haut-interagir-librement/settings-bundle) | Settings people change themselves: declared by packages, read typed with their default, a preferences centre and site settings, and display preferences applied to the page. |
| [`phil/outbox`](https://github.com/parler-haut-interagir-librement/outbox) | A transactional outbox: events recorded with the write they describe, relayed at least once, in order per key, with retries and dead records. |
| [`phil/outbox-bundle`](https://github.com/parler-haut-interagir-librement/outbox-bundle) | The outbox in Symfony: a table of the Doctrine DBAL connection, a relay command safe in worker mode, a scheduled trigger and an optional bridge to Messenger. |
| [`phil/rules`](https://github.com/parler-haut-interagir-librement/rules) | Decide prices, promotions, access or audiences with stored rules: typed all/any/not conditions, bounded cost, a trace of why, versioned JSON, no eval. |
| [`phil/rules-bundle`](https://github.com/parler-haut-interagir-librement/rules-bundle) | Store named business rules and check them anywhere in Symfony: conditions as tagged services, evaluated with the facts of the request or the user. |
| [`phil/bulk-actions`](https://github.com/parler-haut-interagir-librement/bulk-actions) | Change thousands of records safely from an admin list: server-side selection, per-field edits, preview, per-item voters and versions, chunked runs, retries. |

### Text and documents

| Package | Description |
|---|---|
| [`phil/slug`](https://github.com/parler-haut-interagir-librement/slug) | URL slugs made from titles and names, as a type that accepts nothing else. |
| [`phil/slug-bundle`](https://github.com/parler-haut-interagir-librement/slug-bundle) | Named sluggers declared in the configuration, autowired by name and usable in Twig. |
| [`phil/ujo`](https://github.com/parler-haut-interagir-librement/ujo) | UJO (Universal JSON Output) documents as values you can trust: read strictly, checked block by block, rendered as safe HTML. |
| [`phil/ujo-bundle`](https://github.com/parler-haut-interagir-librement/ujo-bundle) | UJO (Universal JSON Output) documents in a Symfony application: a field that checks them, a constraint, and safe HTML in Twig. |
| [`phil/typography`](https://github.com/parler-haut-interagir-librement/typography) | Real quotation marks, dashes, French spaces and soft hyphens in your HTML, in every language, without touching the markup. |
| [`phil/typography-bundle`](https://github.com/parler-haut-interagir-librement/typography-bundle) | Typographic quotes, dashes, French spaces and soft hyphens everywhere a Symfony application prints text. |
| [`phil/text-diff`](https://github.com/parler-haut-interagir-librement/text-diff) | What changed between two texts, word by word, paragraph by paragraph, or block by block — shown in HTML or listed. |
| [`phil/highlight`](https://github.com/parler-haut-interagir-librement/highlight) | Code in 24 languages coloured on the server, as plain HTML spans any stylesheet can theme. |
| [`phil/highlight-bundle`](https://github.com/parler-haut-interagir-librement/highlight-bundle) | Code coloured on the server in a Symfony application: in UJO documents, in templates, with a theme ready to link. |
| [`phil/css-sanitizer`](https://github.com/parler-haut-interagir-librement/css-sanitizer) | Let people style their pages without letting their CSS run code, load what it should not, or leave its frame. |
| [`phil/qr-code`](https://github.com/parler-haut-interagir-librement/qr-code) | QR codes drawn as SVG or PNG by PHP alone, with no service and no image library. |
| [`phil/markup`](https://github.com/parler-haut-interagir-librement/markup) | Markdown, BBCode, MediaWiki, DokuWiki, Creole, UJO, HTML or plain text, turned into HTML that is safe to show. |
| [`phil/markup-bundle`](https://github.com/parler-haut-interagir-librement/markup-bundle) | Markdown, BBCode, the wikis, UJO and user HTML rendered safely in Twig, converted into UJO, with phil/markup as Symfony services. |
| [`phil/timed-text`](https://github.com/parler-haut-interagir-librement/timed-text) | Subtitles, captions, chapters and transcripts read and written as WebVTT, SRT and Podcasting 2.0, in integer milliseconds, shifted, merged and split. |
| [`phil/svg-sanitizer`](https://github.com/parler-haut-interagir-librement/svg-sanitizer) | Let people upload and paste SVG images without letting them run code, load what they should not, or embed another document. |
| [`phil/qr-code-bundle`](https://github.com/parler-haut-interagir-librement/qr-code-bundle) | QR codes in a Symfony application: in Twig, in an accessible component, at a cached address, in UJO documents and in PDF documents. |
| [`phil/barcode`](https://github.com/parler-haut-interagir-librement/barcode) | Print and read EAN, UPC, ISBN, Code 128 and GS1 barcodes, including discount labels from a scanner; QR codes have their own package. |
| [`phil/barcode-bundle`](https://github.com/parler-haut-interagir-librement/barcode-bundle) | Barcodes in Symfony: Twig rendering, validation constraints and scanner input, on top of phil/barcode. |
| [`phil/block-editor-bundle`](https://github.com/parler-haut-interagir-librement/block-editor-bundle) | A block editor for Symfony forms, in Stimulus controllers, that writes UJO (Universal JSON Output) documents checked on the server. |
| [`phil/edit-lock-bundle`](https://github.com/parler-haut-interagir-librement/edit-lock-bundle) | One writer per block: edit leases, presence and block saves pushed through Mercure, for Symfony applications. |
| [`phil/footnotes-sidenotes`](https://github.com/parler-haut-interagir-librement/footnotes-sidenotes) | Footnotes and margin notes for UJO (Universal JSON Output) documents, on screen and in print. |
| [`phil/text-diff-bundle`](https://github.com/parler-haut-interagir-librement/text-diff-bundle) | What changed between two versions, shown in a template and walked through change by change. |
| [`phil/svg-chart`](https://github.com/parler-haut-interagir-librement/svg-chart) | Charts drawn as SVG on the server, from the configuration a chart editor already writes. |
| [`phil/content-warnings`](https://github.com/parler-haut-interagir-librement/content-warnings) | Content warnings for games, books, articles and events, and the themes each reader folds or hides. |
| [`phil/content-warnings-bundle`](https://github.com/parler-haut-interagir-librement/content-warnings-bundle) | Content warnings in Symfony applications: a catalogue from configuration, warnings on any entity, and content folded or hidden as each reader chooses. |
| [`phil/taxonomy-bundle`](https://github.com/parler-haut-interagir-librement/taxonomy-bundle) | Tags and a translated category tree for any kind of resource, with form types to edit them. |
| [`phil/epub`](https://github.com/parler-haut-interagir-librement/epub) | EPUB 3 books from purified HTML or UJO documents: navigation, accessibility metadata, fonts, media overlays and fixed layout. |
| [`phil/document-import`](https://github.com/parler-haut-interagir-librement/document-import) | DOCX, ODT, RTF, PDF text, Markdown and HTML turned into UJO (Universal JSON Output) documents, with a report of what was left out; UJO exported as DOCX and ODT. |
| [`phil/document-import-bundle`](https://github.com/parler-haut-interagir-librement/document-import-bundle) | Word, OpenDocument, RTF and PDF files imported into UJO documents in Symfony: scanned first, limits and style map configured, images kept in the media library. |
| [`phil/braille-export`](https://github.com/parler-haut-interagir-librement/braille-export) | Documents exported to braille: uncontracted French and English in PHP, contracted braille through a translator, braille page layout, and BRF, PEF and Unicode. |
| [`phil/braille-export-liblouis`](https://github.com/parler-haut-interagir-librement/braille-export-liblouis) | Contracted and uncontracted braille in every language liblouis has tables for, through its lou_translate program, as the translator of phil/braille-export. |
| [`phil/epub-bundle`](https://github.com/parler-haut-interagir-librement/epub-bundle) | Books built by sources registered by attribute, written now or by a Messenger message, with their fonts and images. |
| [`phil/latex-mathml`](https://github.com/parler-haut-interagir-librement/latex-mathml) | LaTeX formulas converted to MathML Core, any other command refused with its position, length, depth and expansion bounded. |
| [`phil/svg-blocks`](https://github.com/parler-haut-interagir-librement/svg-blocks) | The math, mermaid, chart and QR code blocks of UJO documents drawn once when saved, as signed SVG or MathML. |
| [`phil/number-words`](https://github.com/parler-haut-interagir-librement/number-words) | Numbers spelled out in words over ICU: cardinals, ordinals, gender and amounts of money, corrected for six languages. |
| [`phil/citations`](https://github.com/parler-haut-interagir-librement/citations) | References kept as CSL-JSON, BibTeX and RIS import, and author-date, notes and numeric styles in English and French. |
| [`phil/slides-bundle`](https://github.com/parler-haut-interagir-librement/slides-bundle) | Slides in Symfony from a UJO document or Markdown: speaker notes kept from the audience, fragments, a presenter view behind an optional protected route, and PDF export. |
| [`phil/profile-editorial`](https://github.com/parler-haut-interagir-librement/profile-editorial) | One require for the packages that publish editorial content: safe markup, citations, footnotes and sidenotes, content warnings and schema.org data. |
| [`phil/spreadsheet`](https://github.com/parler-haut-interagir-librement/spreadsheet) | Read and write CSV, XLSX and ODS in constant memory, with explicit cell types, formula injection guarded and untrusted files read within limits. |
| [`phil/email-templates-bundle`](https://github.com/parler-haut-interagir-librement/email-templates-bundle) | Let sites edit their emails safely: templates per site and locale, with versions, sandboxed Twig, email-safe components and a preview. |
| [`phil/email-preview`](https://github.com/parler-haut-interagir-librement/email-preview) | Catch what breaks an email before it is sent: a missing text part, no one-click unsubscribe, tracking pixels, leftover styles, too wide or long. |
| [`phil/svg-blocks-bundle`](https://github.com/parler-haut-interagir-librement/svg-blocks-bundle) | Math, Mermaid, chart and QR code blocks in Symfony: drawn once and signed, rendered in documents, with a live preview and diagrams drawn in the background. |
| [`phil/glossary-bundle`](https://github.com/parler-haut-interagir-librement/glossary-bundle) | Explain your jargon where readers meet it: a glossary per language whose terms link to their definitions in your Symfony texts, and spellings to correct. |
| [`phil/dictionary`](https://github.com/parler-haut-interagir-librement/dictionary) | A dictionary, a thesaurus and spelling suggestions behind ports, each answer with its source and licence. |
| [`phil/easy-read`](https://github.com/parler-haut-interagir-librement/easy-read) | Plain-language and easy-read versions of a content item, written for a named audience, checked by measurable rules, and validated by an editor and by its readers. |
| [`phil/easy-read-bundle`](https://github.com/parler-haut-interagir-librement/easy-read-bundle) | phil/easy-read in Symfony: versions kept in Doctrine, forms to write and review them, and the validated version shown beside its source in Twig. |
| [`phil/json-canvas`](https://github.com/parler-haut-interagir-librement/json-canvas) | Read and write JSON Canvas 1.0 files as Obsidian writes them: unknown fields kept, ids and edges checked. |
| [`phil/document-preview`](https://github.com/parler-haut-interagir-librement/document-preview) | Preview a PDF, DOCX or ODT in the page without downloading it: converted by Gotenberg, first pages as images, PDF.js on demand. |
| [`phil/mind-map`](https://github.com/parler-haut-interagir-librement/mind-map) | Mind maps as trees of topics with ids to lease: OPML, Markdown, Freeplane and UJO outlines, and JSON Canvas. |
| [`phil/collab-whiteboard`](https://github.com/parler-haut-interagir-librement/collab-whiteboard) | Draw, write and link cards on a board shared in real time: JSON Canvas files, roles, Mercure updates, laser pointer, presenter's view, SVG and PNG exports. |

### Forms and protection

| Package | Description |
|---|---|
| [`phil/spam-protection`](https://github.com/parler-haut-interagir-librement/spam-protection) | Spot spam in a form submission without a captcha, in plain PHP. |
| [`phil/spam-protection-bundle`](https://github.com/parler-haut-interagir-librement/spam-protection-bundle) | Keep spam out of your Symfony forms without a captcha, a third party or an identifier. |
| [`phil/bot-detection-bundle`](https://github.com/parler-haut-interagir-librement/bot-detection-bundle) | Tell a robot from a human in the browser, and let only that one word out. |
| [`phil/contact-form-bundle`](https://github.com/parler-haut-interagir-librement/contact-form-bundle) | A "write to us" page for Symfony, protected from spam without a captcha. |
| [`phil/passwords`](https://github.com/parler-haut-interagir-librement/passwords) | Tell people how guessable their password is, refuse the ones already leaked, and give them good ones. |
| [`phil/upload-scan`](https://github.com/parler-haut-interagir-librement/upload-scan) | Every uploaded file through an antivirus before anyone else can open it. |
| [`phil/zip-reader`](https://github.com/parler-haut-interagir-librement/zip-reader) | Read a ZIP archive somebody else made: size, number and compression ratio bounded, unsafe paths refused, checksums verified, nothing extracted to disk. |
| [`phil/forms-autosave-bundle`](https://github.com/parler-haut-interagir-librement/forms-autosave-bundle) | A form's input kept while it is filled, restored after a reload, and forgotten once it is sent. |
| [`phil/form-logic`](https://github.com/parler-haut-interagir-librement/form-logic) | Typed conditional logic for forms, evaluated alike in PHP and in a Stimulus controller with the server as judge, as a strict JsonLogic subset. |
| [`phil/field-layout`](https://github.com/parler-haut-interagir-librement/field-layout) | Lay out edit forms in tabs and quarter-width rows, with per-placement texts and show or lock conditions the server enforces on every submit. |
| [`phil/field-layout-bundle`](https://github.com/parler-haut-interagir-librement/field-layout-bundle) | Lay out Symfony edit forms in tabs and rows from YAML, JSON or attributes, with fields shown, locked and judged on the server by the same conditions. |
| [`phil/forms-bundle`](https://github.com/parler-haut-interagir-librement/forms-bundle) | Forms defined in the database: a page for each, protected against spam, questions asked under conditions, entries kept no longer than needed, sent by email or to a signed webhook. |
| [`phil/custom-fields`](https://github.com/parler-haut-interagir-librement/custom-fields) | Let administrators add fields to records without code: typed values, kits per category, internal, permission-gated or secret fields, and safe formulas. |
| [`phil/custom-fields-bundle`](https://github.com/parler-haut-interagir-librement/custom-fields-bundle) | Give custom fields a Symfony edit form and Twig display that show each value only to people allowed to see it, with schemas from JSON files or your store. |
| [`phil/upload-scan-bundle`](https://github.com/parler-haut-interagir-librement/upload-scan-bundle) | Uploads through the antivirus in Symfony: a constraint, a quarantine outside the web root, an admin page, rescans on a worker and a health check. |
| [`phil/profile-secure-input`](https://github.com/parler-haut-interagir-librement/profile-secure-input) | One require for the packages that guard what users send: addresses, outgoing fetches, request rates, form spam and uploaded files. |

### Money, phone numbers and dates

| Package | Description |
|---|---|
| [`phil/money`](https://github.com/parler-haut-interagir-librement/money) | Amounts of money as exact integers in a known currency, with no float anywhere. |
| [`phil/money-bundle`](https://github.com/parler-haut-interagir-librement/money-bundle) | Money amounts in Symfony forms, validation, Twig templates and Doctrine entities, without floats. |
| [`phil/pricing`](https://github.com/parler-haut-interagir-librement/pricing) | Price from cost without float errors: margin and markup, prices from a target margin, cascading discounts, blended margin and .99 price endings. |
| [`phil/phone`](https://github.com/parler-haut-interagir-librement/phone) | Phone numbers read as people type them, checked against their country's plan, and formatted. |
| [`phil/phone-bundle`](https://github.com/parler-haut-interagir-librement/phone-bundle) | A phone number field, a validation constraint, a column type and Twig filters for Symfony. |
| [`phil/recurrence`](https://github.com/parler-haut-interagir-librement/recurrence) | Repeating dates from an RFC 5545 rule: read it, check it, write it, list its occurrences. |
| [`phil/recurrence-bundle`](https://github.com/parler-haut-interagir-librement/recurrence-bundle) | A form for repeating events, a column to store the rule, and the rule in words. |
| [`phil/tax`](https://github.com/parler-haut-interagir-librement/tax) | Several taxes on one sale, each computed on the same base and itemised to the cent. |
| [`phil/opening-hours`](https://github.com/parler-haut-interagir-librement/opening-hours) | A place's opening hours, and whether it is open right now. |
| [`phil/opening-hours-bundle`](https://github.com/parler-haut-interagir-librement/opening-hours-bundle) | An opening hours form, a JSON column and localised hours in Twig, for Symfony. |
| [`phil/almanac`](https://github.com/parler-haut-interagir-librement/almanac) | Dates that are computed: Easter, equinoxes, phases of the Moon, eclipses, sunrise and sunset, and the rules of holidays. |
| [`phil/almanac-bundle`](https://github.com/parler-haut-interagir-librement/almanac-bundle) | Computed dates in Doctrine, forms and Twig, with the places whose sun and sky they follow. |
| [`phil/calendar-sync`](https://github.com/parler-haut-interagir-librement/calendar-sync) | Busy times read from iCalendar feeds, CalDAV, Google Calendar and Microsoft Graph, and a site's events written to them. |
| [`phil/measurement`](https://github.com/parler-haut-interagir-librement/measurement) | Store, convert and display units of measure exactly, temperatures included, with CLDR formats and the units each sales channel uses. |
| [`phil/measurement-bundle`](https://github.com/parler-haut-interagir-librement/measurement-bundle) | Units of measure in Symfony: form types, validation constraints, a Doctrine column and Twig formatting, on top of phil/measurement. |
| [`phil/currency-display`](https://github.com/parler-haut-interagir-librement/currency-display) | Show a price in the visitor's currency as an indication: exact rates from the Bank of Canada or the ECB, cached daily, the store's currency always charged. |
| [`phil/natural-dates`](https://github.com/parler-haut-interagir-librement/natural-dates) | Read dates typed in words in French and English, like 'next Thursday 7 pm': explicit reference and timezone, vague dates kept as periods, confirmed first. |
| [`phil/timezone-display`](https://github.com/parler-haut-interagir-librement/timezone-display) | Show each visitor a time in their own time zone: the venue's time beside theirs for an in-person event, the browser's zone offered and saved only if accepted. |
| [`phil/timezone-display-bundle`](https://github.com/parler-haut-interagir-librement/timezone-display-bundle) | Show each visitor a time in their own zone in Symfony: Twig functions for <time>, the browser's zone offered by a form, the account's zone kept in Doctrine. |

### Links, addresses and places

| Package | Description |
|---|---|
| [`phil/url`](https://github.com/parler-haut-interagir-librement/url) | Web addresses as normalised values, with their kind detected: Facebook, YouTube, Mastodon, a website. |
| [`phil/url-bundle`](https://github.com/parler-haut-interagir-librement/url-bundle) | Link fields that detect their kind, a validation constraint, a column type and Twig filters. |
| [`phil/instant-messenger`](https://github.com/parler-haut-interagir-librement/instant-messenger) | Messaging handles read, shown and linked per service: WhatsApp, Telegram, Signal, Matrix and more. |
| [`phil/instant-messenger-bundle`](https://github.com/parler-haut-interagir-librement/instant-messenger-bundle) | A messaging handle field with its service, a validation constraint and Twig filters for Symfony. |
| [`phil/address`](https://github.com/parler-haut-interagir-librement/address) | Postal addresses checked and written the way each country writes them. |
| [`phil/address-bundle`](https://github.com/parler-haut-interagir-librement/address-bundle) | An address form for Symfony whose fields follow the country the person picks. |
| [`phil/geo`](https://github.com/parler-haut-interagir-librement/geo) | Coordinates, distances and bounding boxes as PHP values, and geocoding through the provider you pick. |
| [`phil/map-bundle`](https://github.com/parler-haut-interagir-librement/map-bundle) | Maps on Symfony UX Map and Leaflet that no tile server tracks: proxied or self-hosted PMTiles tiles, places as markers, privacy-grid areas, booth floor plans. |
| [`phil/geo-bundle`](https://github.com/parler-haut-interagir-librement/geo-bundle) | Stored coordinates, distances in Twig, configured geocoders and nearest-first lists for Symfony applications. |
| [`phil/contact`](https://github.com/parler-haut-interagir-librement/contact) | Contact cards: names ordered by their culture, emails, phone lines and handles, written as vCard, JSContact and JSON-LD. |
| [`phil/contact-bundle`](https://github.com/parler-haut-interagir-librement/contact-bundle) | A contact card form, a JSON column, vCard and JSContact downloads, and person names in Twig, for Symfony. |
| [`phil/contact-sync`](https://github.com/parler-haut-interagir-librement/contact-sync) | Keep contact cards in step with a CardDAV address book (Nextcloud, iCloud, Fastmail): only changes are read; a card changed on both sides is kept twice. |
| [`phil/short-link-bundle`](https://github.com/parler-haut-interagir-librement/short-link-bundle) | Short links on your own domains, with QR codes, dates and visit limits, and visits counted without any visitor data. |

### Site and navigation

| Package | Description |
|---|---|
| [`phil/menu-builder-ui`](https://github.com/parler-haut-interagir-librement/menu-builder-ui) | An editor for the menus of phil/menu-bundle: entries moved with a mouse, a finger or the keyboard, leading only to the pages your application offers. |
| [`phil/menu-bundle`](https://github.com/parler-haut-interagir-librement/menu-bundle) | Navigation menus and breadcrumbs for Symfony, with the visitor's current page marked. |
| [`phil/redirects-bundle`](https://github.com/parler-haut-interagir-librement/redirects-bundle) | Redirects for Symfony, managed from an administration and resolved only when nothing else answered. |
| [`phil/sitemap`](https://github.com/parler-haut-interagir-librement/sitemap) | Sitemap XML for search engines, built from checked pages and cut to the protocol's limits. |
| [`phil/sitemap-bundle`](https://github.com/parler-haut-interagir-librement/sitemap-bundle) | `/sitemap.xml` for a Symfony site, from route options, URL providers and an event. |
| [`phil/indexnow`](https://github.com/parler-haut-interagir-librement/indexnow) | Tells search engines through IndexNow which pages went online, changed or went offline: canonical, indexable addresses only, batched and sent once. |
| [`phil/indexnow-bundle`](https://github.com/parler-haut-interagir-librement/indexnow-bundle) | Tell search engines at once when a page goes online or offline, in Symfony: IndexNow key file served, addresses sent after the response. |
| [`phil/feed-bundle`](https://github.com/parler-haut-interagir-librement/feed-bundle) | Serve Atom, RSS and JSON Feed for news, contents or events from one list, linked from pages, cached over HTTP and announced to WebSub hubs. |
| [`phil/link-checker`](https://github.com/parler-haut-interagir-librement/link-checker) | Find the dead links in a site's content before readers do: each address checked once, paced per host, anchors verified, private networks refused. |
| [`phil/seo-check`](https://github.com/parler-haut-interagir-librement/seo-check) | Find what keeps a page out of search results when it is published: title, description, language, canonical, indexing, hreflang, links and images. |
| [`phil/structured-data`](https://github.com/parler-haut-interagir-librement/structured-data) | The schema.org graph of a page as values: nodes from every part of a site, merged by `@id`, checked, and printed as one JSON-LD script element. |
| [`phil/well-known-bundle`](https://github.com/parler-haut-interagir-librement/well-known-bundle) | The `/.well-known/` addresses of a Symfony site, each turned on in its configuration. |
| [`phil/http-cache-tags-bundle`](https://github.com/parler-haut-interagir-librement/http-cache-tags-bundle) | Cache whole pages in Varnish or a CDN, and purge exactly the ones an edit changes. |
| [`phil/structured-data-bundle`](https://github.com/parler-haut-interagir-librement/structured-data-bundle) | The schema.org graph of each page in Symfony, printed as one JSON-LD script element, never for a page kept out of search engines. |
| [`phil/open-data`](https://github.com/parler-haut-interagir-librement/open-data) | A site's open data in dated versions never rewritten: CSV with its Data Package, a DCAT catalogue, a schema.org Dataset, and personal aggregates published only while their anonymization holds. |
| [`phil/social-cards`](https://github.com/parler-haut-interagir-librement/social-cards) | Open Graph, X and fediverse tags, share cards drawn from a template, and the tags of linked pages read and checked. |
| [`phil/social-cards-bundle`](https://github.com/parler-haut-interagir-librement/social-cards-bundle) | Share tags on each page, share cards drawn by a worker, and safe previews of the links members paste. |
| [`phil/embed-bundle`](https://github.com/parler-haut-interagir-librement/embed-bundle) | Features other sites embed: a token signed for one origin, frame-ancestors for that origin alone, and a plain link without JavaScript. |
| [`phil/pwa-bundle`](https://github.com/parler-haut-interagir-librement/pwa-bundle) | An installable site that reads offline, without Workbox: a manifest, a service worker, an offline page and a second screen. |
| [`phil/announcement-bar`](https://github.com/parler-haut-interagir-librement/announcement-bar) | Show visitors one dated, targeted site announcement at a time, closed until it changes: levels, paths, roles, languages and cache expiry. |
| [`phil/webmention-bundle`](https://github.com/parler-haut-interagir-librement/webmention-bundle) | Send and receive Webmentions in Symfony, beside ActivityPub: sources verified through phil/safe-http, replies and likes read from microformats2, and moderation. |
| [`phil/activitypub-bundle`](https://github.com/parler-haut-interagir-librement/activitypub-bundle) | Full Fediverse federation: an actor per member (opt-in), group, section or tag, WebFinger, signed outbox, followers, remote replies, inbound moderation and share button, aiming at Lemmy and Mbin compatibility. |
| [`phil/search-console`](https://github.com/parler-haut-interagir-librement/search-console) | Read Google Search Console for any site: clicks and positions by query, page, country or day, provisional days marked, sitemaps, and an address's index status. |
| [`phil/search-console-bundle`](https://github.com/parler-haut-interagir-librement/search-console-bundle) | Copy Google Search Console figures into your database each day with Symfony: credentials per property, Scheduler runs, provisional days replaced, dashboard widgets. |
| [`phil/landing-pages`](https://github.com/parler-haut-interagir-librement/landing-pages) | Landing pages for a campaign or a launch, composed from ready-made sections in the site's theme: schedule and expiry, noindex, forms, no added JavaScript. |

### Community and events

| Package | Description |
|---|---|
| [`phil/poll`](https://github.com/parler-haut-interagir-librement/poll) | A voting engine: ballots checked against the rules of their poll, and counted into standings. |
| [`phil/reservation`](https://github.com/parler-haut-interagir-librement/reservation) | The core of bookings: a resource, its slots, its rules, its conflicts and its reminders. |
| [`phil/availability`](https://github.com/parler-haut-interagir-librement/availability) | Absences with forwarding to another resource, date exceptions and holidays imported from an ICS URL. |
| [`phil/equipment-rental`](https://github.com/parler-haut-interagir-librement/equipment-rental) | Equipment rental on reservation resources, reading stockroom inventory to rent what is in stock. |
| [`phil/booking-bundle`](https://github.com/parler-haut-interagir-librement/booking-bundle) | Appointments on phil/reservation-bundle: lengths, cancellation policies, no-show fees and room plans. |
| [`phil/calendar-bundle`](https://github.com/parler-haut-interagir-librement/calendar-bundle) | Events with recurrence, venues and hosts in Symfony: occurrences expanded within a budget, month to poster views in a Live component, iCalendar, private feeds. |
| [`phil/carpool-bundle`](https://github.com/parler-haut-interagir-librement/carpool-bundle) | Participants get to an event together: rides there and back with a ceiling on cost sharing, seats the driver gives, a waiting list, no addresses shown. |
| [`phil/classifieds-bundle`](https://github.com/parler-haut-interagir-librement/classifieds-bundle) | Classified ads between members: sell, give or swap, with categories, photos, responses the author accepts, moderation, and no payment taken by the site. |
| [`phil/convention-bundle`](https://github.com/parler-haut-interagir-librement/convention-bundle) | A convention programme on the calendar bundle: rooms and tables, sessions with seats per table, sign-ups and waiting lists, paid seats, imports, frab export. |
| [`phil/reservation-bundle`](https://github.com/parler-haut-interagir-librement/reservation-bundle) | Bookable resources in Symfony: reservations held, booked, moved and cancelled without double booking, free slots, expiring holds and reminders via Messenger. |
| [`phil/availability-bundle`](https://github.com/parler-haut-interagir-librement/availability-bundle) | Absences, special hours and holidays of what people book in Symfony: new bookings refused with a public message, those already made listed. |
| [`phil/equipment-rental-bundle`](https://github.com/parler-haut-interagir-librement/equipment-rental-bundle) | Equipment rental in Symfony: rentals and stock locked together in your database, counter pages for handovers and returns, deposits and late fees. |
| [`phil/lodging-bundle`](https://github.com/parler-haut-interagir-librement/lodging-bundle) | Event lodging in Symfony: rooms and beds as reservation resources, mutual roommates, room blocks released on date, a reduced rooming list, stays purged after. |
| [`phil/checkin`](https://github.com/parler-haut-interagir-librement/checkin) | The check-in of an event or a venue: a code read at a door, decided at once, recorded once, online or offline. |
| [`phil/wallet-passes`](https://github.com/parler-haut-interagir-librement/wallet-passes) | Make, sign and update passes for Apple Wallet and Google Wallet: tickets, coupons, cards, their save links and the update service. |
| [`phil/listings`](https://github.com/parler-haut-interagir-librement/listings) | The core of listings: a classified ad, a job offer, a search for partners — written, moderated, answered and expired by the same rules. |
| [`phil/open-badges`](https://github.com/parler-haut-interagir-librement/open-badges) | Open Badges 3.0 that anyone can verify: issued, signed, baked into the image, revoked, endorsed and gathered in a learner record. |
| [`phil/directory-bundle`](https://github.com/parler-haut-interagir-librement/directory-bundle) | A directory of listings with their history, editors and relations, each found as its author decides. |
| [`phil/checkin-bundle`](https://github.com/parler-haut-interagir-librement/checkin-bundle) | The check-in desk in Symfony: scan, manifest and synchronisation endpoints, and a desk that keeps checking in offline. |
| [`phil/qr-attendance`](https://github.com/parler-haut-interagir-librement/qr-attendance) | Take attendance by QR code with no list on the devices: Ed25519-signed tickets checked offline, and a rotating code shown in the room that attendees scan. |
| [`phil/comments-bundle`](https://github.com/parler-haut-interagir-librement/comments-bundle) | Comments on a whole page or on a passage of a text, with anchors that follow edits and suggested replacements. |
| [`phil/community-notes`](https://github.com/parler-haut-interagir-librement/community-notes) | Community notes written by qualified members and published by an explainable cross-agreement rule. |
| [`phil/poll-bundle`](https://github.com/parler-haut-interagir-librement/poll-bundle) | Polls and ballots in Symfony: anonymous ballots changed by receipt, and the single transferable vote by Meek's method with its rounds. |
| [`phil/elections-bundle`](https://github.com/parler-haut-interagir-librement/elections-bundle) | Moderator elections on phil/poll-bundle: nominations, questionnaire, a primary when many stand, single transferable vote checked by scrutineers, a journal. |
| [`phil/survey-bundle`](https://github.com/parler-haut-interagir-librement/survey-bundle) | Run surveys that adapt to each answer: conditional sections, ranking and matrix questions, cross quotas, anonymous by default, results shown above a threshold. |
| [`phil/scheduling-poll-bundle`](https://github.com/parler-haut-interagir-librement/scheduling-poll-bundle) | Find a date everyone can make: proposed dates answered yes, if need be or no by personal link, no account needed; best date chosen, iCalendar mailed to all. |
| [`phil/stockroom`](https://github.com/parler-haut-interagir-librement/stockroom) | A props stockroom: nested containers, items counted or tracked one by one, a journal of every movement, and load lists checked at the return. |
| [`phil/notifications-bundle`](https://github.com/parler-haut-interagir-librement/notifications-bundle) | Notifications on Symfony Notifier, delivered to the channels each recipient chose: a notification centre with toasts, email and its digest, Web Push, Slack or Discord. |
| [`phil/follow-bundle`](https://github.com/parler-haut-interagir-librement/follow-bundle) | Hear of new activity on what you follow: content, threads, listings or members, at your own level, through notifications; requests and mutual ties. |
| [`phil/conversation-bundle`](https://github.com/parler-haut-interagir-librement/conversation-bundle) | Private messages in Symfony, sealed at rest: direct and group conversations, who may write to whom, blocks, read and unread, optional notifications and Mercure. |
| [`phil/helpdesk-bundle`](https://github.com/parler-haut-interagir-librement/helpdesk-bundle) | A help desk in Symfony where each request is a private conversation: queues worked by role, statuses moved by Symfony Workflow, assignees and canned replies. |
| [`phil/mentions-bundle`](https://github.com/parler-haut-interagir-librement/mentions-bundle) | @mentions of members in plain text, Markdown and UJO documents, with only the newly mentioned members who may see the content notified, and an autocomplete. |
| [`phil/onboarding-bundle`](https://github.com/parler-haut-interagir-librement/onboarding-bundle) | The welcome of a new member: flows of ordered steps, each person's progress, and an accessible checklist and guided tour. |
| [`phil/open-badges-bundle`](https://github.com/parler-haut-interagir-librement/open-badges-bundle) | Open Badges in Symfony: the issuer and its key from the configuration, its profile, keys and status lists served, and a verification page for tokens, documents and baked images. |
| [`phil/certificates-bundle`](https://github.com/parler-haut-interagir-librement/certificates-bundle) | Certificates of completion on Open Badges: courses and pass criteria, a PDF certificate with a verification QR code and the signed credential, a public register and revocation. |
| [`phil/stockroom-bundle`](https://github.com/parler-haut-interagir-librement/stockroom-bundle) | The props stockroom in Symfony: containers, items, journal and load lists in Doctrine DBAL tables, moves in a transaction that locks the items. |
| [`phil/moderation-bundle`](https://github.com/parler-haut-interagir-librement/moderation-bundle) | One report queue for posts, comments, reactions, listings, messages and profiles: roles, decision history, a statement of reasons to authors and a public journal without names. |
| [`phil/watched-words`](https://github.com/parler-haut-interagir-librement/watched-words) | Keep slurs, spam and banned phrases out of posts: watched words that block, hold, flag, censor, replace, link or tag, seeing through leetspeak. |
| [`phil/newsletter-bundle`](https://github.com/parler-haut-interagir-librement/newsletter-bundle) | A site's newsletter: lists, double opt-in, campaigns in Markdown, sending at the pace of sender profiles, one-click unsubscription, a preference centre and bounces read back. |
| [`phil/newsletter-archive-bundle`](https://github.com/parler-haut-interagir-librement/newsletter-archive-bundle) | Put sent newsletters on the web without leaking subscribers: published issues by list and tag, revocable share links, web versions with no personal data. |
| [`phil/reactions-bundle`](https://github.com/parler-haut-interagir-librement/reactions-bundle) | Reactions to any content: Unicode emojis and the site's own, an accessible picker, a Live Component that also works as a plain form, and counters as each site sets. |
| [`phil/reviews-bundle`](https://github.com/parler-haut-interagir-librement/reviews-bundle) | Reviews and ratings you can trust for products, games or places: one per member, criteria scores, helpfulness votes, public replies, withdrawal by stated rules. |
| [`phil/ranking`](https://github.com/parler-haut-interagir-librement/ranking) | Sort threads, ideas and questions fairly, with explainable keys a database can store: Hot, Active, Scaled, Controversial, Top by period, Best, New Comments. |
| [`phil/avatar`](https://github.com/parler-haut-interagir-librement/avatar) | Avatars for members without a photo: SVG drawn from an opaque seed, never an email, as initials with WCAG AA contrast, shapes or pixel grids, deterministic. |
| [`phil/habits`](https://github.com/parler-haut-interagir-librement/habits) | Habit tracking that does not punish: schedules in the member's time zone, check-ins done, skipped or partial, forgiving streaks, a strength score, DBAL storage. |
| [`phil/secret-santa`](https://github.com/parler-haut-interagir-librement/secret-santa) | Run a fair gift exchange: draws that keep households and last year's pairs apart, in a single loop, verifiable by seed, mended when someone drops out. |
| [`phil/secret-santa-bundle`](https://github.com/parler-haut-interagir-librement/secret-santa-bundle) | Secret Santa in Symfony: gift exchanges sealed at rest, addresses shown to the giver alone, and an organizer who never sees the pairs. |
| [`phil/assignment`](https://github.com/parler-haut-interagir-librement/assignment) | Places people by ranked preferences (game tables, workshops, rooms, roles): ranked rounds or a min-cost optimum, seeded, reproducible, each placement explained. |
| [`phil/proposal-review`](https://github.com/parler-haut-interagir-librement/proposal-review) | Jury review for calls for papers and contests: dated phases, weighted criteria, blind review with conflicts, batch decisions, pairwise votes, DBAL storage. |
| [`phil/peer-review`](https://github.com/parler-haut-interagir-librement/peer-review) | Fair peer assessment for courses: dated phases, a seeded balanced allocation, calibration on pre-graded examples, a double grade for the work and the reviews. |
| [`phil/event-weather`](https://github.com/parler-haut-interagir-librement/event-weather) | The weather forecast of an outdoor event's place and time: Environment Canada with its alerts in Canada, MET Norway elsewhere, each provider credited. |
| [`phil/library-bundle`](https://github.com/parler-haut-interagir-librement/library-bundle) | Loans of a game or book library in Symfony: a catalogue searched without JavaScript, copies lent, reserved, renewed and returned, overdue notices by Messenger. |
| [`phil/shifts`](https://github.com/parler-haut-interagir-librement/shifts) | Volunteer shifts without double bookings: fixed, task or duration shifts, sign-up, assignment or allocation by interest, a reserve and a swap board. |
| [`phil/audience-segments`](https://github.com/parler-haut-interagir-librement/audience-segments) | Pick who receives a message by readable JSON rules on tickets, purchases, support and tags, with frozen recipient lists and global exclusions, no profiling. |
| [`phil/benefit-deliverables`](https://github.com/parler-haut-interagir-librement/benefit-deliverables) | Track the benefits each member is owed per period as a checklist, with short-lived shipping exports, for subscriptions, memberships and donations. |
| [`phil/external-entitlements`](https://github.com/parler-haut-interagir-librement/external-entitlements) | Dated entitlements from supporter platforms, kept locally and reread from the platform; a supporter who cancels keeps the paid period. Patreon, Ko-fi, GitHub Sponsors and Open Collective adapters. |
| [`phil/code-of-conduct`](https://github.com/parler-haut-interagir-librement/code-of-conduct) | Publish a versioned code of conduct, record who accepted which version, and route encrypted reports to responsible people not named in them. |
| [`phil/participant-safety-info`](https://github.com/parler-haut-interagir-librement/participant-safety-info) | Keep a participant's emergency contacts, allergies and needs for an event encrypted, readable only by its responsible people, each reading logged. |
| [`phil/shifts-bundle`](https://github.com/parler-haut-interagir-librement/shifts-bundle) | Volunteer shifts in Symfony: rosters and a swap board stored with Doctrine, volunteer and coordinator pages, a shift form, Twig components, Messenger. |
| [`phil/speakers-bundle`](https://github.com/parler-haut-interagir-librement/speakers-bundle) | Speakers of your events in Symfony, without an account: one profile for every event, availability, a personal space, slides, feedback and messages. |
| [`phil/waitlist-bundle`](https://github.com/parler-haut-interagir-librement/waitlist-bundle) | Full sessions, workshops and events lose the places freed by cancellations: a waiting list offers them in turn, with a deadline, and passes lapsed offers on. |
| [`phil/virtual-queue`](https://github.com/parler-haut-interagir-librement/virtual-queue) | Let visitors queue for a booth or an activity from their phone: calls by turn or boarding group, a return window, and waits estimated on the real pace. |
| [`phil/workshops-bundle`](https://github.com/parler-haut-interagir-librement/workshops-bundle) | Workshop sessions in Symfony: seats taken without overbooking, duplicate sign-ups ignored, waiting lists that offer freed seats in turn. |
| [`phil/trust-levels`](https://github.com/parler-haut-interagir-librement/trust-levels) | Open rights to members as they earn trust, with no score shown: levels kept with grace, set by hand, gating groups, hiding and moderated pseudonyms. |
| [`phil/trust-levels-bundle`](https://github.com/parler-haut-interagir-librement/trust-levels-bundle) | Let members earn rights as they show trust, in Symfony: a ladder from configuration, levels kept in Doctrine, scheduled evaluations, trusted members who hide. |
| [`phil/reputation`](https://github.com/parler-haut-interagir-librement/reputation) | Recognize members who help others without karma games: points only from peers, a daily cap, exact withdrawal, serial votes annulled and no downvotes. |
| [`phil/reputation-bundle`](https://github.com/parler-haut-interagir-librement/reputation-bundle) | Let members recognize each other's help in Symfony: a Doctrine ledger, a private history page, corrections with a reason, and serial votes for moderators. |
| [`phil/spaces`](https://github.com/parler-haut-interagir-librement/spaces) | Let groups, organizations and courses each turn modules on and off: one registry of what modules bring, with settings, tabs and roles per space. |
| [`phil/spaces-bundle`](https://github.com/parler-haut-interagir-librement/spaces-bundle) | Pages where each group, organization or course of your Symfony site turns its own modules on, sets them and chooses who may use them. |
| [`phil/groups-bundle`](https://github.com/parler-haut-interagir-librement/groups-bundle) | Give clubs and teams a home of their own: groups with visibility and join rules, roles, recurring meetings, attendance for organizers, modules per group. |
| [`phil/ownership-transfer`](https://github.com/parler-haut-interagir-librement/ownership-transfer) | Hand a page, a course or a group to another member: an offer they accept or decline, a role the former owner keeps, transfers forced by an administrator, a history. |
| [`phil/ownership-transfer-bundle`](https://github.com/parler-haut-interagir-librement/ownership-transfer-bundle) | Hand pages, courses and groups to other members in Symfony: offers behind a fresh sign-in, pages to accept or decline, transfers in Doctrine, offers expired on schedule. |
| [`phil/user-blocks`](https://github.com/parler-haut-interagir-librement/user-blocks) | Keep unwanted members, groups, domains and words out of a member's way: mute, ignore or block, expiring keyword filters, one check every feature reads. |
| [`phil/user-blocks-bundle`](https://github.com/parler-haut-interagir-librement/user-blocks-bundle) | Keep unwanted members, groups, domains and words out of a member's way in Symfony: mutes, blocks and keyword filters, erased with the account. |
| [`phil/profiles-bundle`](https://github.com/parler-haut-interagir-librement/profiles-bundle) | Let members choose who sees each part of their profile: public, members or only me, declared fields, an opt-in directory, links verified by rel="me". |
| [`phil/qa-bundle`](https://github.com/parler-haut-interagir-librement/qa-bundle) | Let members answer each other's questions: votes without downvotes, one accepted answer, duplicates closed to a canonical question, Hot sort, reputation. |
| [`phil/suggested-edits`](https://github.com/parler-haut-interagir-librement/suggested-edits) | Let members propose an edit to a message or a page that a reviewer accepts whole or change by change, even after the content moved on. |
| [`phil/forum-bundle`](https://github.com/parler-haut-interagir-librement/forum-bundle) | Run community forums where threads stay findable: nested sections, link or text threads, Hot sort, slow mode, timers, newcomer limits, merges and splits. |
| [`phil/wiki-bundle`](https://github.com/parler-haut-interagir-librement/wiki-bundle) | Let a community write together: pages with full revisions compared word by word, [[ ]] links, backlinks, categories, a free tree, block locks. |
| [`phil/ideas-bundle`](https://github.com/parler-haut-interagir-librement/ideas-bundle) | Collect a community's ideas and say what becomes of each: supports with a budget, public statuses with a reason, merged duplicates, Hot sort, polls. |
| [`phil/roadmap-bundle`](https://github.com/parler-haut-interagir-librement/roadmap-bundle) | A public roadmap in now, next and later columns, ordered by the supports of linked ideas; items shipped with their release notes. |
| [`phil/bookmarks-bundle`](https://github.com/parler-haut-interagir-librement/bookmarks-bundle) | Let members save what they want to come back to, in Symfony: private bookmarks on any content, lists shared by secret link, notes, dated reminders. |
| [`phil/verification-marks`](https://github.com/parler-haut-interagir-librement/verification-marks) | Marks that tell readers what is known of an account: a site linking back, a proven domain, a trusted verifier's statement, an organization's member, or a robot. |
| [`phil/verification-marks-bundle`](https://github.com/parler-haut-interagir-librement/verification-marks-bundle) | Verification marks in Symfony: sites and domains proven through safe HTTP and DNS, kept in Doctrine, with proof pages, grant and revoke, and scheduled rechecks. |
| [`phil/user-lists`](https://github.com/parler-haut-interagir-librement/user-lists) | Lists of members kept by a member: private by default or shared, the sources of a feed, the recipients of an invitation, never told to the members listed. |
| [`phil/user-lists-bundle`](https://github.com/parler-haut-interagir-librement/user-lists-bundle) | phil/user-lists in Symfony: members' lists kept in your database through Doctrine DBAL, bounds held under lock, blocked members kept off, erased with the account. |
| [`phil/live-chat`](https://github.com/parler-haut-interagir-librement/live-chat) | Live chat between a site's visitors and its staff, on phil/conversation-bundle: a queue, agents who take and pass on chats, opening hours, and transcripts on request. |
| [`phil/matchmaking-bundle`](https://github.com/parler-haut-interagir-librement/matchmaking-bundle) | Find partners through listings: criteria, place, introductions by mutual consent, guardian consent for minors, contacts swapped by signed QR code. |
| [`phil/chat-community`](https://github.com/parler-haut-interagir-librement/chat-community) | Links a community to a chat service, Discord first: linked roles, mapped server roles, one-way mirrored events, announcements that ping no one by default. |
| [`phil/assessment`](https://github.com/parler-haut-interagir-librement/assessment) | Run quizzes and exams: question types, interactive or deferred feedback, certainty-based marking, a versioned question bank and per-person accommodations. |
| [`phil/assessment-bundle`](https://github.com/parler-haut-interagir-librement/assessment-bundle) | Quizzes and exams in Symfony: quiz screens, stored attempts and question bank administration, on top of phil/assessment. |
| [`phil/digital-signage`](https://github.com/parler-haut-interagir-librement/digital-signage) | Event screens as full-screen web pages: now and next by room from a frab schedule, shifts on duty and to fill, announcements, live by Mercure, offline. |
| [`phil/expense-split`](https://github.com/parler-haut-interagir-librement/expense-split) | A group's shared expenses: splits to the cent, frozen exchange rates, disputes and a settlement plan. |
| [`phil/meal-planning`](https://github.com/parler-haut-interagir-librement/meal-planning) | Plan an event's meals: menus by course, allergens and diets asked only as needed, portions, shopping list, plate labels, all intake purged after the event. |
| [`phil/live-stream-bundle`](https://github.com/parler-haut-interagir-librement/live-stream-bundle) | Live streams in Symfony: announced, embedded behind a facade that loads nothing until asked, archived with gaps and captions, similar questions grouped. |
| [`phil/press-accreditation`](https://github.com/parler-haut-interagir-librement/press-accreditation) | Accredit media at an event: requests with published work, reasoned decisions with an audit trail, one appeal, a reduced view for the door, purged after. |
| [`phil/press-kit-bundle`](https://github.com/parler-haut-interagir-librement/press-kit-bundle) | A press kit for a Symfony application: fact sheet, logos, photos, biographies and press releases under embargo, on one page and in one ZIP archive. |

### Print and products

| Package | Description |
|---|---|
| [`phil/fonts`](https://github.com/parler-haut-interagir-librement/fonts) | What a font file says about itself — its names, its weight, its embedding licence — and the `@font-face` rule to serve it. |
| [`phil/print-preflight`](https://github.com/parler-haut-interagir-librement/print-preflight) | What a printer would refuse, before the file reaches it. |
| [`phil/print-compositor`](https://github.com/parler-haut-interagir-librement/print-compositor) | The mockups a shop shows and the print files a printer receives, drawn from the same layers. |
| [`phil/commerce-product-template`](https://github.com/parler-haut-interagir-librement/commerce-product-template) | One template and one design give every product of a catalogue: each SKU, its price, its channels and its artworks. |
| [`phil/paged-media`](https://github.com/parler-haut-interagir-librement/paged-media) | PDF documents behind one API: a native writer with no dependency, form fields, printed templates, and a Gotenberg client. |
| [`phil/paged-media-bundle`](https://github.com/parler-haut-interagir-librement/paged-media-bundle) | The native PDF writer and Gotenberg behind one service, document templates by attribute, and asynchronous rendering by Messenger. |
| [`phil/paged-media-weasyprint`](https://github.com/parler-haut-interagir-librement/paged-media-weasyprint) | HTML and CSS laid out as a PDF by WeasyPrint, with no access to the network and files from one directory only. |
| [`phil/pdf-watermark`](https://github.com/parler-haut-interagir-librement/pdf-watermark) | Mark each sold PDF with its buyer's name and order, in plain PHP: one discreet line per page, silent to screen readers, kept in the metadata. |
| [`phil/fonts-bundle`](https://github.com/parler-haut-interagir-librement/fonts-bundle) | A directory of font files read into a catalogue, @font-face CSS, and a licence register checked by a command. |
| [`phil/print-preflight-bundle`](https://github.com/parler-haut-interagir-librement/print-preflight-bundle) | Printer profiles from the configuration, checks added by attribute, and documents checked before they are printed. |
| [`phil/commerce-bundle`](https://github.com/parler-haut-interagir-librement/commerce-bundle) | The core of commerce in Symfony: orders and adjustments, channels, taxes per line, payments with verified notifications, gapless receipts and credit notes with their PDF invoice. |
| [`phil/commerce-catalog-bundle`](https://github.com/parler-haut-interagir-librement/commerce-catalog-bundle) | Products, variants and price books for a Symfony shop on phil/commerce-bundle: families, composites, translated names, categories, pay what you want. |
| [`phil/commerce-storefront-bundle`](https://github.com/parler-haut-interagir-librement/commerce-storefront-bundle) | Sell from a Symfony shop without writing its pages: product list and filters, product page, cart, checkout with or without an account, customer orders. |
| [`phil/shoppable-images`](https://github.com/parler-haut-interagir-librement/shoppable-images) | Images where each object links to its product page. |
| [`phil/commerce-product-template-bundle`](https://github.com/parler-haut-interagir-librement/commerce-product-template-bundle) | Every product of a design on a template generated into the Symfony catalogue, with its mockups, its print files and the production orders for the printer. |
| [`phil/commerce-promotions-bundle`](https://github.com/parler-haut-interagir-librement/commerce-promotions-bundle) | Promotions for a Symfony shop on phil/commerce-bundle: a share or amount off, N for X, bundle prices, free shipping, codes in batches, uses per customer. |
| [`phil/coupons-bundle`](https://github.com/parler-haut-interagir-librement/coupons-bundle) | Promo codes in Symfony for donations, tickets and memberships sold off the catalogue: limits per code, batches, links that apply a code, uses counted on order. |
| [`phil/commerce-logistics-bundle`](https://github.com/parler-haut-interagir-librement/commerce-logistics-bundle) | Stock, shipments and delivery for a Symfony shop on phil/commerce-bundle: every movement journaled, reservations, carriers' rates and labels, convention stock. |
| [`phil/commerce-consignment-bundle`](https://github.com/parler-haut-interagir-librement/commerce-consignment-bundle) | Sell consigned goods beside your own on one SKU: who owns each unit, which leaves first, the margin or commission of each sale, statements and payouts. |
| [`phil/inventory-alerts`](https://github.com/parler-haut-interagir-librement/inventory-alerts) | Know when to reorder and whom to tell: reorder points, safety stock, min/max and EOQ, low-stock alerts per location, opt-in back-in-stock and price-drop alerts. |
| [`phil/commerce-pos-bundle`](https://github.com/parler-haut-interagir-librement/commerce-pos-bundle) | A shop register in Symfony on phil/commerce-bundle: tills, cash sessions and end-of-day reports, connected terminals, layaways, and sales rung up offline. |
| [`phil/commerce-stripe-bundle`](https://github.com/parler-haut-interagir-librement/commerce-stripe-bundle) | Take card payments online and on Stripe Terminal readers, with verified webhooks: the Stripe adapter of phil/commerce-bundle and phil/commerce-pos-bundle. |
| [`phil/commerce-paypal-bundle`](https://github.com/parler-haut-interagir-librement/commerce-paypal-bundle) | Take PayPal payments online, captured at once or later, refunded, with webhooks PayPal verifies: the PayPal adapter of phil/commerce-bundle. |
| [`phil/commerce-payment-plans-bundle`](https://github.com/parler-haut-interagir-librement/commerce-payment-plans-bundle) | Instalment payments for the commerce core: minimum amount, deadline, grace period to fix a declined payment, and nothing ships until the last payment. |
| [`phil/commerce-stored-value-bundle`](https://github.com/parler-haut-interagir-librement/commerce-stored-value-bundle) | Gift cards and store credit for a Symfony shop on phil/commerce-bundle: sold, issued, loaded and spent as payments, with a printed card. |
| [`phil/fraud-signals`](https://github.com/parler-haut-interagir-librement/fraud-signals) | Fraud signals for an order or a sign-up: country mismatches, card attempts, velocity by keyed digest, listed IPs and email domains, an explained accept, review or hold, and an observe option. |
| [`phil/fraud-signals-bundle`](https://github.com/parler-haut-interagir-librement/fraud-signals-bundle) | Fraud signals of phil/fraud-signals in Symfony: the signals and the policy from configuration, counters in a cache pool shared by the workers, and a command that downloads the IP and email domain lists. |
| [`phil/commerce-returns-bundle`](https://github.com/parler-haut-interagir-librement/commerce-returns-bundle) | Returns for a Symfony shop on phil/commerce-bundle: requests authorized, received, inspected, items restocked, refunds, store credit, exchanges, credit notes. |
| [`phil/commerce-reports-bundle`](https://github.com/parler-haut-interagir-librement/commerce-reports-bundle) | Know what sells and what sits on the shelf: gross and net sales by product, category, channel, location and cashier, sell-through and dead stock reports. |
| [`phil/commerce-subscription-bundle`](https://github.com/parler-haut-interagir-librement/commerce-subscription-bundle) | Subscriptions in Symfony on phil/commerce-bundle: tiers, billing periods, trials, renewal and dunning, proration, gifts, seats, the features each tier unlocks. |
| [`phil/membership-bundle`](https://github.com/parler-haut-interagir-librement/membership-bundle) | Paid memberships through the commerce: levels, computed statuses, seniority, family members, counted uses, quotas, member cards and renewal reminders. |
| [`phil/donations-bundle`](https://github.com/parler-haut-interagir-librement/donations-bundle) | One-time or monthly donations through the commerce core, to funds with goals: balance or annual budget, a starting amount, milestones reused by crowdfunding. |
| [`phil/preorders-bundle`](https://github.com/parler-haut-interagir-librement/preorders-bundle) | Take pre-orders for what comes out later: a deposit now, the balance charged at release, orders editable until the lock, digital items delivered at once. |
| [`phil/commerce-wholesale-bundle`](https://github.com/parler-haut-interagir-librement/commerce-wholesale-bundle) | Wholesale for a Symfony shop on phil/commerce-bundle: customer groups with their prices and minimums, quantity rules per SKU, sales on credit with net terms. |
| [`phil/commerce-quick-order-bundle`](https://github.com/parler-haut-interagir-librement/commerce-quick-order-bundle) | Let regular buyers order in seconds: paste or scan SKUs, GTINs or ISBNs, preview every line before the cart, keep shopping lists, buy a past order again. |
| [`phil/commerce-syndication-bundle`](https://github.com/parler-haut-interagir-librement/commerce-syndication-bundle) | A supplier's catalogue sold by other shops, in Symfony: signed prices and stock fed to resellers, orders forwarded and shipped, returns credited, one ledger. |
| [`phil/product-feeds`](https://github.com/parler-haut-interagir-librement/product-feeds) | Product feeds for comparison sites and marketplaces, written in constant memory as RSS with product data or as TSV, and swapped into place whole. |
| [`phil/licensing-bundle`](https://github.com/parler-haut-interagir-librement/licensing-bundle) | The licenses of works and products: what each requires, attribution pages in HTML, UJO or JSON-LD, and a compliance check before export or print. |
| [`phil/digital-downloads`](https://github.com/parler-haut-interagir-librement/digital-downloads) | Sell files and deliver them: one download page per buyer without an account, short-lived signed links, rights fixed at purchase, PDF stamped. |
| [`phil/digital-downloads-bundle`](https://github.com/parler-haut-interagir-librement/digital-downloads-bundle) | phil/digital-downloads in Symfony: stores, download page, free products against a confirmed address, routes, emails, and phil/commerce-bundle purchases. |
| [`phil/receipt-email`](https://github.com/parler-haut-interagir-librement/receipt-email) | Email each payment its numbered receipt and each gift its official tax receipt: amounts as issued, a plain-text part, the PDF on request, no tracking. |
| [`phil/local-pickup`](https://github.com/parler-haut-interagir-librement/local-pickup) | Let customers collect orders at a store or convention booth: slots with capacity, ready notices, one-time counter codes with QR, hold periods and expiry. |
| [`phil/product-bundles`](https://github.com/parler-haut-interagir-librement/product-bundles) | Sell products as one bundle: fixed or discounted price, stock set by the scarcest part, cost composed from its parts, whole returns, bundles shared by sellers. |
| [`phil/milestones`](https://github.com/parler-haut-interagir-librement/milestones) | Unlock a goal's milestones as its counter grows (amount, people, day, entered value), and make an item only on enough orders before a deadline. |
| [`phil/milestones-bundle`](https://github.com/parler-haut-interagir-librement/milestones-bundle) | Show supporters how close a goal is and unlock its milestones exactly once, counted from your Symfony events: Doctrine under a lock, Messenger, Twig bar. |
| [`phil/abandoned-cart-bundle`](https://github.com/parler-haut-interagir-librement/abandoned-cart-bundle) | One reminder of a cart left behind, sent only with the customer's express consent: consent kept as proof, the order read again before sending, a short-lived link back to the cart and an unsubscribe link. |
| [`phil/invoicing-bundle`](https://github.com/parler-haut-interagir-librement/invoicing-bundle) | Invoices outside the cart: numbered without gaps, due dates and early payment discounts, partial payments, voids and reminders. |
| [`phil/accounting-export-bundle`](https://github.com/parler-haut-interagir-librement/accounting-export-bundle) | The store's sales and payments as accounting entries: one balanced entry per processor payout, written as CSV, Beancount or Ledger. |
| [`phil/contracts-bundle`](https://github.com/parler-haut-interagir-librement/contracts-bundle) | Contracts for Symfony: versioned templates, signers in order or all at once, signatures bound to the document's SHA-256, reminders, expiry, renewal and a certificate of completion. |
| [`phil/expenses-bundle`](https://github.com/parler-haut-interagir-librement/expenses-bundle) | Expense claims for Symfony: a policy shown to every requester, private receipts, mileage and recoverable taxes, approved by someone else, paid, and published as public amounts. |
| [`phil/trade-in-bundle`](https://github.com/parler-haut-interagir-librement/trade-in-bundle) | Buy used items back against store credit or cash: a buylist priced per condition, quotes checked at inspection, and a purchase register. |
| [`phil/qr-menu`](https://github.com/parler-haut-interagir-librement/qr-menu) | Menus read from a QR code: allergens, sold-out items, accessible HTML, schema.org JSON-LD and printed cards. |

### Content and search

| Package | Description |
|---|---|
| [`phil/content-bundle`](https://github.com/parler-haut-interagir-librement/content-bundle) | Content by language, stage and version: drafts published through a workflow, bodies published as UJO, routes that keep old slugs, and an administration. |
| [`phil/locale-dimensions`](https://github.com/parler-haut-interagir-librement/locale-dimensions) | Languages, versions and the fallback chains between languages, as plain value objects. |
| [`phil/locale-bundle`](https://github.com/parler-haut-interagir-librement/locale-bundle) | The language of each request: ordered sources, the closest served locale by CLDR, and a switcher that keeps the page. |
| [`phil/publishing`](https://github.com/parler-haut-interagir-librement/publishing) | The events a page sends when it goes online or offline, for the listeners that follow it. |
| [`phil/content-archive`](https://github.com/parler-haut-interagir-librement/content-archive) | A portable archive of contents: their exact documents, Markdown a person can edit, media, and a preview before import. |
| [`phil/content-expiry`](https://github.com/parler-haut-interagir-librement/content-expiry) | Content that shows its age, asks to be verified, stays under embargo or expires on a date, language by language, in Symfony. |
| [`phil/content-transfer`](https://github.com/parler-haut-interagir-librement/content-transfer) | Move content between sites with its media and links: a checked package, a preview before import, links rewritten, updates instead of copies when sent again. |
| [`phil/content-transfer-bundle`](https://github.com/parler-haut-interagir-librement/content-transfer-bundle) | Move content between Symfony sites: packages pulled safely from another site's API, kept in Doctrine until imported, an identity map that updates, not copies. |
| [`phil/content-templates`](https://github.com/parler-haut-interagir-librement/content-templates) | Start new content from a template, or answer from a canned reply: fields with prompts, safe date and author variables, optional paragraphs, repeated rows, never code. |
| [`phil/content-templates-bundle`](https://github.com/parler-haut-interagir-librement/content-templates-bundle) | Content templates and canned replies for Symfony: kept in Doctrine DBAL, picked side by side with a preview of each, filled by the library's closed syntax. |
| [`phil/scheduled-transitions-bundle`](https://github.com/parler-haut-interagir-librement/scheduled-transitions-bundle) | Publish or unpublish at a date: workflow transitions planned and run by the Symfony Scheduler. |
| [`phil/doctrine-behaviours`](https://github.com/parler-haut-interagir-librement/doctrine-behaviours) | Doctrine behaviours: timestamps, authors, soft delete, trees, slugs, positions and translations. |
| [`phil/doctrine-behaviours-bundle`](https://github.com/parler-haut-interagir-librement/doctrine-behaviours-bundle) | Doctrine behaviours in Symfony: listeners switched on by configuration, blame and owner from the signed-in user, trees, positions, translations, versions and their guarded restore. |
| [`phil/search-bundle`](https://github.com/parler-haut-interagir-librement/search-bundle) | Search with facets on the database, Meilisearch or Loupe, synonyms per language, and filters that work without JavaScript. |
| [`phil/search-loupe`](https://github.com/parler-haut-interagir-librement/search-loupe) | The Loupe adapter of `phil/search-bundle`: search indexes in SQLite files, with no server to run. |
| [`phil/search-query`](https://github.com/parler-haut-interagir-librement/search-query) | Read what people type in a search box: words, phrases, exclusions and the filters you declare, with every mistake located. |
| [`phil/search-synonyms`](https://github.com/parler-haut-interagir-librement/search-synonyms) | Synonym rules per language, checked for overlaps, read and written in the Solr and JSON formats. |
| [`phil/translation-memory`](https://github.com/parler-haut-interagir-librement/translation-memory) | Translation by segments: a translation memory, a glossary, quality checks, and XLIFF, TMX and TBX exchange. |
| [`phil/translation-bundle`](https://github.com/parler-haut-interagir-librement/translation-bundle) | Translation by segments in Symfony: a translation screen, a memory and glossaries in Doctrine, reviews and XLIFF exchange. |
| [`phil/translation-ui`](https://github.com/parler-haut-interagir-librement/translation-ui) | Pages to translate a site's contents and messages: languages side by side, a review queue, a report before publishing, plural previews, and links from the site's own pages. |
| [`phil/media-bundle`](https://github.com/parler-haut-interagir-librement/media-bundle) | A media library for Symfony: images around their focal point in WebP or AVIF, purified SVG, responsive components and a file explorer. |
| [`phil/audio`](https://github.com/parler-haut-interagir-librement/audio) | Audio behind a port: transcoding with ffmpeg, metadata, waveform peaks computed on the server, excerpts, the creator's listening policy, and chapters and transcripts in timed text. |
| [`phil/audio-bundle`](https://github.com/parler-haut-interagir-librement/audio-bundle) | Audio in Symfony: renditions and waveforms made by Messenger jobs, uploads through the media library, and an accessible player component. |
| [`phil/podcast-bundle`](https://github.com/parler-haut-interagir-librement/podcast-bundle) | A podcast on your site: episodes, iTunes and Podcasting 2.0 feeds, chapters, transcripts, private feeds for subscribers, and downloads counted without an IP. |
| [`phil/video-bundle`](https://github.com/parler-haut-interagir-librement/video-bundle) | Videos in Symfony: hosted files or HLS in the browser's video element, YouTube and Vimeo behind a facade without tracking, captions, chapters and transcripts, progress counted only with consent. |
| [`phil/transcription`](https://github.com/parler-haut-interagir-librement/transcription) | Transcription of recordings behind one port: a whisper.cpp server run by the site, cloud adapters refused without the consent of the people heard, and a review before publication. |
| [`phil/editorial-calendar`](https://github.com/parler-haut-interagir-librement/editorial-calendar) | Plans publications ahead: items by content, language and author through their workflow, all-or-nothing batches, calendar views, conflicts and gaps, iCalendar. |
| [`phil/editorial-calendar-bundle`](https://github.com/parler-haut-interagir-librement/editorial-calendar-bundle) | An editorial calendar for Symfony: ideas to published pages by day, week or month, batches that go out whole or not at all, and private iCalendar feeds. |
| [`phil/live-preview-bundle`](https://github.com/parler-haut-interagir-librement/live-preview-bundle) | Live preview in Symfony: the page beside its form, updated as you type, at the size of a phone or in its own window, with nothing saved. |
| [`phil/faq-bundle`](https://github.com/parler-haut-interagir-librement/faq-bundle) | Frequently asked questions by section, searchable without JavaScript, with stable anchors, anonymous votes and FAQPage structured data. |
| [`phil/content-access`](https://github.com/parler-haut-interagir-librement/content-access) | Decide who reads a content: public, members, tiers by rules, early access then public, drip and rolling access, institutions; reserved parts never sent. |
| [`phil/content-access-bundle`](https://github.com/parler-haut-interagir-librement/content-access-bundle) | Show each person only the content they may see in Symfony: voters, Twig checks, per-request cached grants, and a 404 with the right cache headers. |
| [`phil/page-protection`](https://github.com/parler-haut-interagir-librement/page-protection) | Keep vandals off a page: protect editing, moving, deleting or creating, each at its own level, with a reason, an end, a journal and a cascade to included pages. |
| [`phil/related-content`](https://github.com/parler-haut-interagir-librement/related-content) | Show related pages and products without profiling readers: weighted shared terms, manual pins and accessories, bought-together counts by pair, never by person. |
| [`phil/reading-progress`](https://github.com/parler-haut-interagir-librement/reading-progress) | Resume a long text where the reader stopped, even after it is edited, and keep the furthest percent read, with one event at the start and one at completion. |
| [`phil/series-bundle`](https://github.com/parler-haut-interagir-librement/series-bundle) | Publish articles, tutorials or lessons as a series: ordered entries and seasons, previous and next, reader progress, entries opened by date, in turn or by drip. |
| [`phil/curated-lists`](https://github.com/parler-haut-interagir-librement/curated-lists) | Hand-picked, annotated lists of any content: private, closed or open to contributions, ranked or not, one item in many lists, exported as Markdown or OPML. |
| [`phil/curated-lists-bundle`](https://github.com/parler-haut-interagir-librement/curated-lists-bundle) | phil/curated-lists in Symfony: curated lists and their entries kept in your database through Doctrine DBAL, contributions opened by trust level, erased with the account. |
| [`phil/timeline-bundle`](https://github.com/parler-haut-interagir-librement/timeline-bundle) | Tell a story in dates: timelines of eras and parallel threads, dates as loose as "c. 1820" or "18XX", lists readable without script, a chronicle by place. |
| [`phil/gallery-bundle`](https://github.com/parler-haut-interagir-librement/gallery-bundle) | Photo galleries on the media library: albums, smart albums, event albums, share links, moderated contributions. |

### Privacy, security and accessibility

| Package | Description |
|---|---|
| [`phil/accessibility-check`](https://github.com/parler-haut-interagir-librement/accessibility-check) | Check HTML or a UJO document for accessibility before it is published: contrast, headings, languages, images. |
| [`phil/accessibility-statement`](https://github.com/parler-haut-interagir-librement/accessibility-statement) | An accessibility statement written from the report of a check, in English and in French. |
| [`phil/accessibility-info`](https://github.com/parler-haut-interagir-librement/accessibility-info) | Publish what a venue or event offers for accessibility: measured entrances, toilets, supports, emergency exits, contacts and disruptions, per CAN-ASC-5.2.1. |
| [`phil/creation-disclosure`](https://github.com/parler-haut-interagir-librement/creation-disclosure) | Say how a work was made, generative AI included, in the Digital Source Type vocabulary of the IPTC. |
| [`phil/credits`](https://github.com/parler-haut-interagir-librement/credits) | The credits page of a work: contributors, MARC roles, order, works used and rights, as accessible HTML, EPUB, PDF and schema.org metadata. |
| [`phil/indexing-consent`](https://github.com/parler-haut-interagir-librement/indexing-consent) | Whether a member's page may be indexed: listed, unlisted or private, read by the sitemap and the structured data. |
| [`phil/ip-anonymizer`](https://github.com/parler-haut-interagir-librement/ip-anonymizer) | IP addresses truncated, hashed under a key, or forgotten with their salt, before anything keeps them. |
| [`phil/analytics-bundle`](https://github.com/parler-haut-interagir-librement/analytics-bundle) | Analytics without a visitor identifier: counters per day, small numbers suppressed, reports and alerts. |
| [`phil/broken-flow-alerts`](https://github.com/parler-haut-interagir-librement/broken-flow-alerts) | An alert when a sign-up or a purchase stops completing, measured against the usual rhythm of the week. |
| [`phil/identity-client-bundle`](https://github.com/parler-haut-interagir-librement/identity-client-bundle) | A Symfony client of an OpenID Connect provider: back-channel logout, step-up authentication and serialized refreshes. |
| [`phil/identity-provider-bundle`](https://github.com/parler-haut-interagir-librement/identity-provider-bundle) | An open identity provider, one module per method: verified accounts, breach-checked passwords, passkeys, TOTP, sign-in links, step-up, and OpenID Connect with PKCE and rotating keys. |
| [`phil/identity-provider-google-bundle`](https://github.com/parler-haut-interagir-librement/identity-provider-google-bundle) | Let people sign in with Google and link it to their account safely: Google sign-in for phil/identity-provider-bundle, with Cross-Account Protection events. |
| [`phil/identity-provider-apple-bundle`](https://github.com/parler-haut-interagir-librement/identity-provider-apple-bundle) | Let people sign in with Apple, private relay included, and link it to their account safely; their sessions end when they revoke access or delete their Apple ID. |
| [`phil/identity-provider-microsoft-bundle`](https://github.com/parler-haut-interagir-librement/identity-provider-microsoft-bundle) | Let people sign in with Microsoft and link it to their account safely: Microsoft sign-in for phil/identity-provider-bundle. |
| [`phil/identity-provider-discord-bundle`](https://github.com/parler-haut-interagir-librement/identity-provider-discord-bundle) | Let people sign in with Discord and link it to their account safely: Discord sign-in for phil/identity-provider-bundle. |
| [`phil/identity-provider-facebook-bundle`](https://github.com/parler-haut-interagir-librement/identity-provider-facebook-bundle) | Let people sign in with Facebook and link it to their account safely: Facebook sign-in for phil/identity-provider-bundle. |
| [`phil/identity-provider-x-bundle`](https://github.com/parler-haut-interagir-librement/identity-provider-x-bundle) | Let people sign in with X and link it to their account safely: X sign-in for phil/identity-provider-bundle. |
| [`phil/saml-sp`](https://github.com/parler-haut-interagir-librement/saml-sp) | Let people sign in with their organisation's account: a SAML 2.0 service provider for PHP that verifies signed assertions and maps them to users. |
| [`phil/saml-sp-bundle`](https://github.com/parler-haut-interagir-librement/saml-sp-bundle) | Let people sign in with their organisation's account in Symfony: SAML 2.0 sign-on, one identity provider per organisation, accounts created on first login. |
| [`phil/email-address`](https://github.com/parler-haut-interagir-librement/email-address) | Email addresses a mail server can deliver to, with suggestions for slips such as gmial.com. |
| [`phil/email-address-bundle`](https://github.com/parler-haut-interagir-librement/email-address-bundle) | Catches mistyped, disposable and undeliverable email addresses in forms, and turns bounces and complaints into suspend, unsubscribe or review decisions. |
| [`phil/mail-auth-check`](https://github.com/parler-haut-interagir-librement/mail-auth-check) | Know before you send whether receivers will trust your mail: SPF with its ten-lookup limit, DKIM and DMARC checked against a sender profile. |
| [`phil/rate-limit`](https://github.com/parler-haut-interagir-librement/rate-limit) | A build-time guard that refuses, in production, a rate limit counted separately on each server. |
| [`phil/rate-limit-bundle`](https://github.com/parler-haut-interagir-librement/rate-limit-bundle) | Rate limits declared on controllers, routes and forms, answered with 429 and the RateLimit headers. |
| [`phil/usage-meter`](https://github.com/parler-haut-interagir-librement/usage-meter) | Quotas that refuse an action before it exceeds its limit: counters per subject over calendar months, billing periods or rolling windows. |
| [`phil/usage-meter-bundle`](https://github.com/parler-haut-interagir-librement/usage-meter-bundle) | Quotas in Symfony: meters declared in configuration, counters in the database, limits from providers or subscriptions, rate limiters on a meter. |
| [`phil/safe-http`](https://github.com/parler-haut-interagir-librement/safe-http) | Read addresses given by members or other sites without reaching your own network: redirects checked one by one. |
| [`phil/idempotency`](https://github.com/parler-haut-interagir-librement/idempotency) | Run an operation once per idempotency key, replay its answer, and handle each Messenger message once. |
| [`phil/browser-security-bundle`](https://github.com/parler-haut-interagir-librement/browser-security-bundle) | Content Security Policy with nonces, HSTS, signed cookies and the other protections a browser enforces, page by page. |
| [`phil/cors-bundle`](https://github.com/parler-haut-interagir-librement/cors-bundle) | Let browsers call your API from the origins you allow: per-path CORS rules for Symfony, preflight answered early, no wildcard with credentials. |
| [`phil/legal-notices`](https://github.com/parler-haut-interagir-librement/legal-notices) | The legal notice and the privacy policy as versioned documents, filled from the identity of the publisher. |
| [`phil/legal-notices-bundle`](https://github.com/parler-haut-interagir-librement/legal-notices-bundle) | The legal notice and the privacy policy of a site at their own addresses, in each language, every version kept and linked from the footer. |
| [`phil/terms-bundle`](https://github.com/parler-haut-interagir-librement/terms-bundle) | Versioned terms of use: versions published once, an append-only record of acceptances, a gate for a new material version, reminders and public pages with their changes. |
| [`phil/accessibility-statement-bundle`](https://github.com/parler-haut-interagir-librement/accessibility-statement-bundle) | The accessibility statement of an application: versioned, published at /accessibility in English and French with the wording of WCAG, EN 301 549 or the Accessible Canada Act. |
| [`phil/resource-permissions`](https://github.com/parler-haut-interagir-librement/resource-permissions) | Permissions per resource on one subject-relation-object model: declared relations, rights inherited through a tree, bounded checks and listings. |
| [`phil/access-bundle`](https://github.com/parler-haut-interagir-librement/access-bundle) | Per-item visibility, sharing levels that expire on their own, access groups and a logged "view as this member", decided by Symfony voters. |
| [`phil/organizations-bundle`](https://github.com/parler-haut-interagir-librement/organizations-bundle) | Organizations in Symfony: members identified by an opaque subject, roles and teams, units in a tree whose roles hold below them, invitations limited in time and uses, joining by a verified email domain, and acting on behalf of an organization with the real author recorded. |
| [`phil/access-codes`](https://github.com/parler-haut-interagir-librement/access-codes) | Single-use codes in named batches, given once and stored as keyed hashes, redeemed atomically with attempts bounded by a rate limiter. |
| [`phil/access-links`](https://github.com/parler-haut-interagir-librement/access-links) | Invitations by personal link: a token stored as a keyed hash, an answer editable until closure, and reminders to non-respondents only. |
| [`phil/share-links`](https://github.com/parler-haut-interagir-librement/share-links) | Named, revocable links to a resource or its subtree, before or after it goes live: keyed tokens in the path, optional password, expiry by default, visits counted without keeping addresses, and an alert past a threshold. |
| [`phil/share-links-bundle`](https://github.com/parler-haut-interagir-librement/share-links-bundle) | Wires phil/share-links into Symfony: its stores in Doctrine DBAL, the routes a link opens with its password form and the headers of a shared page, the page that manages the links of a resource, and the alert of a link as an event. |
| [`phil/invitations`](https://github.com/parler-haut-interagir-librement/invitations) | Let members invite new people without spam: personal invitations to one address or shared links with uses, quotas per inviter, grants applied on acceptance. |
| [`phil/privacy-bundle`](https://github.com/parler-haut-interagir-librement/privacy-bundle) | Privacy law in code: personal fields declared, logs redacted, export and erasure, retention purges, cookie consent refused by default, requests by verified link and anonymized database copies. |
| [`phil/audit-bundle`](https://github.com/parler-haut-interagir-librement/audit-bundle) | An append-only audit trail: hash-chained rows indexed by actor, action and record, salted commitments on personal fields, and external anchors. |
| [`phil/audit-viewer-bundle`](https://github.com/parler-haut-interagir-librement/audit-viewer-bundle) | The audit trail read in EasyAdmin: filters, the history of a record, the state of each hash chain and an audited CSV export. |
| [`phil/user-secrets-bundle`](https://github.com/parler-haut-interagir-librement/user-secrets-bundle) | The API keys and OAuth tokens people entrust to a site: sealed by envelope encryption with rotating keys, refreshed under a lock, revocable and erased with the account. |
| [`phil/secrets-rotation`](https://github.com/parler-haut-interagir-librement/secrets-rotation) | Rotates an application's secrets in four replayable steps over ordered key rings: the current key signs, the others verify until retired or compromised. |
| [`phil/secrets-rotation-bundle`](https://github.com/parler-haut-interagir-librement/secrets-rotation-bundle) | Wires phil/secrets-rotation into Symfony: the inventory of secrets in configuration, key rings kept in files, a daily advance on the Scheduler, commands that rotate and compromise, and KeyRings for the bundles that sign. |
| [`phil/api-keys-bundle`](https://github.com/parler-haut-interagir-librement/api-keys-bundle) | Access tokens for a public API: hashed and shown once, scoped, expiring, revocable and rotated, checked by Symfony Security. |
| [`phil/guardian-consent`](https://github.com/parler-haut-interagir-librement/guardian-consent) | Parental consent for members under the age of consent: age brackets per jurisdiction, consent per feature by signed email link, dated proofs and withdrawal. |
| [`phil/guardian-consent-bundle`](https://github.com/parler-haut-interagir-librement/guardian-consent-bundle) | phil/guardian-consent in Symfony: minors, requests and dated proofs in Doctrine, the confirmation emailed by Mailer, pages for the member and the parent, erased with the account. |
| [`phil/delegated-accounts`](https://github.com/parler-haut-interagir-librement/delegated-accounts) | Dated delegations between accounts, a parent for a minor or a colleague at the desk: exact rights checked when acting, and delegations that end during a shift. |
| [`phil/delegated-accounts-bundle`](https://github.com/parler-haut-interagir-librement/delegated-accounts-bundle) | Let someone act for another without sharing a password, in Symfony: who may act for whom, the account each session acts for, a purge command. |
| [`phil/age-gate`](https://github.com/parler-haut-interagir-librement/age-gate) | Ask a visitor for an age bracket, never a date of birth, and open content by its minimum age, after ISO/IEC 27566-1. |
| [`phil/age-gate-bundle`](https://github.com/parler-haut-interagir-librement/age-gate-bundle) | Open content by its minimum age in Symfony: a neutral form that asks for an age bracket, the answer kept in the session for the visit, a voter for is_granted(). |
| [`phil/webauthn-step-up`](https://github.com/parler-haut-interagir-librement/webauthn-step-up) | Passkey confirmation before a sensitive action for standalone sites, on Symfony 8.2's sudo mode. |
| [`phil/webauthn`](https://github.com/parler-haut-interagir-librement/webauthn) | Passkey verification without a WebAuthn framework: ES256, RS256 and EdDSA keys, bounded CBOR, client and authenticator data, signatures and counters. |
| [`phil/webauthn-fixtures`](https://github.com/parler-haut-interagir-librement/webauthn-fixtures) | Software authenticators and CBOR writers for testing passkey code: ES256, RS256 and EdDSA keys, registrations, sign-ins and tampered answers. |
| [`phil/account-lifecycle`](https://github.com/parler-haut-interagir-librement/account-lifecycle) | Warn inactive accounts, then delete them after a fair notice: two years and sixty days by default, reminders, a one-click keep-alive link, exemptions. |
| [`phil/heatmaps`](https://github.com/parler-haut-interagir-librement/heatmaps) | Click and scroll heatmaps of declared pages, counted per page view without any identifier and shown only above a small-number threshold. |

### PHIL UX

| Package | Description |
|---|---|
| [`phil/ux-css`](https://github.com/parler-haut-interagir-librement/ux-css) | phil-ux, a mostly classless CSS framework on `--phil-*` tokens, light and dark, whose themes are checked for contrast. |
| [`phil/theme-builder`](https://github.com/parler-haut-interagir-librement/theme-builder) | PHIL UX themes from one or two brand colours: a generated palette checked for contrast, design token files (DTCG, shadcn/ui) and a live preview. |
| [`phil/ux-kit-bundle`](https://github.com/parler-haut-interagir-librement/ux-kit-bundle) | The PHIL UX kit for the Symfony UX Toolkit: recipes styled with phil-ux, with Stimulus controllers of their own, copied by `ux:install`. |
| [`phil/ux-bundle`](https://github.com/parler-haut-interagir-librement/ux-bundle) | The PHIL UX form theme on every form of a Symfony application, and the stylesheet of `phil/ux-css` in AssetMapper. |
| [`phil/ux-easyadmin-bundle`](https://github.com/parler-haut-interagir-librement/ux-easyadmin-bundle) | The EasyAdmin back-office in the colours, corners and fonts of the phil-ux tokens, light and dark. |

### Integrations

| Package | Description |
|---|---|
| [`phil/standard-webhooks`](https://github.com/parler-haut-interagir-librement/standard-webhooks) | Sign and verify webhooks that any Standard Webhooks library can send or check. |
| [`phil/standard-webhooks-bundle`](https://github.com/parler-haut-interagir-librement/standard-webhooks-bundle) | Verified webhook deliveries as controller arguments, and signed webhooks sent from Symfony. |
| [`phil/circuit-breaker`](https://github.com/parler-haut-interagir-librement/circuit-breaker) | One circuit breaker per third party: calls stop at once when it keeps failing, and resume when it recovers. |
| [`phil/circuit-breaker-bundle`](https://github.com/parler-haut-interagir-librement/circuit-breaker-bundle) | Circuits declared in configuration, their states shared by the workers, and HTTP clients behind their circuits. |
| [`phil/bounce-parser`](https://github.com/parler-haut-interagir-librement/bounce-parser) | Know what every message on your bounce mailbox says, and what to do about the address it names. |
| [`phil/api-contract`](https://github.com/parler-haut-interagir-librement/api-contract) | Both sides of an HTTP API contract: problem details, deprecation signals, and an OpenAPI document checked against levels of rules. |
| [`phil/api-contract-bundle`](https://github.com/parler-haut-interagir-librement/api-contract-bundle) | Problem details, idempotent and deprecated controllers, and the OpenAPI document checked in CI, for Symfony. |
| [`phil/ai-bundle`](https://github.com/parler-haut-interagir-librement/ai-bundle) | Language-model tasks on Symfony AI, with quotas, budgets and people's own keys, and a cost journal that never stores a prompt or an answer. |
| [`phil/mcp-bundle`](https://github.com/parler-haut-interagir-librement/mcp-bundle) | A site's MCP server on symfony/mcp-bundle: module tools, off by default, API key scopes, rate limits, writes approved by a person, lethal trifecta refused. |
| [`phil/automations`](https://github.com/parler-haut-interagir-librement/automations) | A no-code automation builder for site events: JSON definitions, delays, filters and branches, retries and compensation, run by Messenger. |
| [`phil/lti`](https://github.com/parler-haut-interagir-librement/lti) | LTI 1.3 on both sides, tool and platform: the OpenID Connect launch, Deep Linking 2.0, typed roles and claims, and the grade and roster services of LTI Advantage. |
| [`phil/lti-bundle`](https://github.com/parler-haut-interagir-librement/lti-bundle) | LTI 1.3 in Symfony: the routes of the launch, Deep Linking and the key set, an authenticator for verified launches, stores on Doctrine DBAL and scores sent through Messenger. |
| [`phil/elearning-packages`](https://github.com/parler-haut-interagir-librement/elearning-packages) | SCORM 1.2, SCORM 2004 and cmi5 packages read safely, without a learning platform: the archive checked before any file is read, the manifest read into values. |
| [`phil/courses-bundle`](https://github.com/parler-haut-interagir-librement/courses-bundle) | Online courses in Symfony: modules and activities, enrollments, progress and completion, release by date, SCORM and cmi5 packages imported, cmi5 launches checked, a local or remote xAPI store. |
| [`phil/competencies`](https://github.com/parler-haut-interagir-librement/competencies) | Know what each person masters: competency frameworks with stable IDs, ratings on scales, plans by role, Open Badges alignment, CASE and CSV import. |
| [`phil/spaced-repetition`](https://github.com/parler-haut-interagir-librement/spaced-repetition) | Schedule reviews so learners remember more while studying less: the FSRS-6 algorithm, learning steps, a review queue and review logs to replay. |
| [`phil/story-graph`](https://github.com/parler-haut-interagir-librement/story-graph) | Write branching lessons and gamebooks as checked graphs: choices gated by rules, variables, once-only and fallback choices, readings to store, Twee 3. |
| [`phil/mentoring-bundle`](https://github.com/parler-haut-interagir-librement/mentoring-bundle) | Mentoring in Symfony: mentors suggested by declared criteria, accepted by both people, followed by goals, meetings and private or shared notes. |
| [`phil/virtual-classroom`](https://github.com/parler-haut-interagir-librement/virtual-classroom) | Live online classes behind one port: BigBlueButton and Jitsi rooms, signed join links per role, attendance with arrival and departure times, recordings. |
| [`phil/virtual-classroom-bundle`](https://github.com/parler-haut-interagir-librement/virtual-classroom-bundle) | Live classes in Symfony on BigBlueButton or Jitsi: join links by role, attendance and recordings from signed webhooks, attendance counted as course completion. |
| [`phil/mime-reader`](https://github.com/parler-haut-interagir-librement/mime-reader) | Raw emails read as hostile input: header fields, nested MIME parts and report fields within limits, bodies decoded on demand into UTF-8. |
| [`phil/inbound-mail-bundle`](https://github.com/parler-haut-interagir-librement/inbound-mail-bundle) | Turn the email people send into content: from a mail server, IMAP, Postmark, Mailgun or SES, checked by DMARC, scanned, replies threaded, delivered or held. |
| [`phil/calendar-import`](https://github.com/parler-haut-interagir-librement/calendar-import) | Keep a calendar in step with external iCalendar feeds: read by URL on a schedule, changes found, the last good state kept when a feed fails, editor edits kept. |
| [`phil/feed-import`](https://github.com/parler-haut-interagir-librement/feed-import) | Follow other sites' RSS and Atom feeds: each new entry a draft with its source and canonical link, its HTML purified, reads spaced out, WebSub hubs found. |
| [`phil/sms-bundle`](https://github.com/parler-haut-interagir-librement/sms-bundle) | Send and receive SMS on symfony/notifier: segments counted before sending, STOP, START and HELP read on reception, consent withdrawn at once and kept as proof, provider reports read from webhooks. |

### Operations

| Package | Description |
|---|---|
| [`phil/feature-flags-bundle`](https://github.com/parler-haut-interagir-librement/feature-flags-bundle) | Turn a feature off without a deploy, run an A/B test, and force a failing third party's circuit open. |
| [`phil/console-bundle`](https://github.com/parler-haut-interagir-librement/console-bundle) | Safer Symfony console commands. |
| [`phil/migration`](https://github.com/parler-haut-interagir-librement/migration) | Release notes and news that Doctrine migrations send to chat once a run is over. |
| [`phil/migration-bundle`](https://github.com/parler-haut-interagir-librement/migration-bundle) | Each run of `doctrine:migrations:migrate` announced once on your chat channels. |
| [`phil/release-notes`](https://github.com/parler-haut-interagir-librement/release-notes) | Release notes announced by Doctrine migrations, kept for a "What's new" panel: new, improved or fixed, an unread badge per member, and the changelog. |
| [`phil/backup`](https://github.com/parler-haut-interagir-librement/backup) | Back a database and its media files up, encrypted and rotated, restore them behind a guard, and prove that they restore. |
| [`phil/backup-bundle`](https://github.com/parler-haut-interagir-librement/backup-bundle) | Back a Symfony application's database and media files up from its configuration, restore them behind a guard, and test that they restore. |
| [`phil/monitoring-bundle`](https://github.com/parler-haut-interagir-librement/monitoring-bundle) | The surveillance of a Symfony site: its health, a maintenance mode, the heartbeats of its scheduled tasks and its Messenger queues. |
| [`phil/reporting-bundle`](https://github.com/parler-haut-interagir-librement/reporting-bundle) | Dashboards and reports for Symfony applications: figures contributed by any bundle, charts drawn without a script, reports exported, scheduled and delivered. |
| [`phil/route-access-check`](https://github.com/parler-haut-interagir-librement/route-access-check) | Every route has an access rule, or says why it is public: checked in continuous integration, before it ships. |
| [`phil/route-access-check-bundle`](https://github.com/parler-haut-interagir-librement/route-access-check-bundle) | `bin/console phil:route-access:check`: every route of the application has an access rule, or the CI step fails. |
| [`phil/data-table-export`](https://github.com/parler-haut-interagir-librement/data-table-export) | Tables exported as CSV guarded against formula injection, or as XLSX written in blocks, the same bytes for the same sheet. |
| [`phil/import-wizard`](https://github.com/parler-haut-interagir-librement/import-wizard) | Import CSV files without surprises: a dry run previews each row as create, update or refuse, mappings replay, and rejected rows come back to fix. |
| [`phil/duplicate-detector`](https://github.com/parler-haut-interagir-librement/duplicate-detector) | Finds the records that describe the same person, place or event, weighs each field in bits to explain why, and plans their merge for a person to approve. |
| [`phil/admin-notes`](https://github.com/parler-haut-interagir-librement/admin-notes) | Internal notes on any record, kept apart from what the person sees: staff or personal, pinned on top, each read and change dispatched for an audit log. |
| [`phil/incident-mode`](https://github.com/parler-haut-interagir-librement/incident-mode) | An incident mode: presets that suspend sign-ups, invitations or messages for a required duration, lifted automatically. |
| [`phil/incident-mode-bundle`](https://github.com/parler-haut-interagir-librement/incident-mode-bundle) | The incident mode in Symfony: sign-ups, invitations or forms paused during an attack, an honest public notice, lifting on a schedule, a log and an administration page. |
| [`phil/status-page-bundle`](https://github.com/parler-haut-interagir-librement/status-page-bundle) | A service status page served as HTML, JSON and Atom without any script, and a static snapshot pushed off the monitored infrastructure. |
| [`phil/error-tracking`](https://github.com/parler-haut-interagir-librement/error-tracking) | Error tracking kept at home: events grouped by a stable fingerprint, scrubbed of personal data and secrets before anything is written. |
| [`phil/error-tracking-bundle`](https://github.com/parler-haut-interagir-librement/error-tracking-bundle) | phil/error-tracking in Symfony: requests, workers, commands and browsers captured, groups kept with a purge, pages by role and chat alerts for new groups and regressions. |
| [`phil/data-table-bundle`](https://github.com/parler-haut-interagir-librement/data-table-bundle) | Data tables as a Live Component: sorting, filters, pagination, row and bulk actions, inline editing, and the same state in the address without JavaScript. |
| [`phil/sites-console-bundle`](https://github.com/parler-haut-interagir-librement/sites-console-bundle) | Operate many Symfony sites from one console: versions and health pulled by signed requests, alerts, settings pushed once, batched updates that stop on failure. |
| [`phil/tasks-bundle`](https://github.com/parler-haut-interagir-librement/tasks-bundle) | Run a team's work on kanban boards in Symfony: work-in-progress limits, shared tasks done when every assignee is, checklists, repeats, links to anything. |
| [`phil/bench`](https://github.com/parler-haut-interagir-librement/bench) | Know how fast your PHP code really is: benchmarks declared with native attributes, one process per measurement, warm-up, peak memory, unstable runs redone. |

Every package is at `0.x`: its API may still change between minor versions, as its CHANGELOG records. More packages
join the showcase by small daily groups.

## Installing a package

Require the package you need; a bundle brings its library along:

```sh
composer require phil/money-bundle
```

A profile installs a family of packages in one require: `phil/profile-secure-input` for what users send,
`phil/profile-editorial` for editorial content.

Each package's README and `doc/` say what it requires, how to configure it and what it leaves to the application.

The requirements of OWASP ASVS 5.0 the packages meet, and those an application built on them still keeps, are gathered
in [ASVS 5.0: what the application keeps](ASVS.md); the threats each package that reads untrusted input answers are in
the [threat model](THREAT_MODEL.md).

## Layout

- `packages/<name>/`: one package per folder, installable on its own, with its `composer.json`, README in English and
  in French, CHANGELOG, licence, documentation in `doc/` (French mirror in `doc/fr/`) and tests.
- The root ties them together through a Composer path repository and holds the shared quality tooling, which comes
  from [`phil/dev-tools`](https://github.com/parler-haut-interagir-librement/dev-tools).

## Contributing

Issues and pull requests go to **this repository**, never to the split repositories, which are overwritten at each
split. Read the [contribution guide](CONTRIBUTING.md) and the [code of conduct](CODE_OF_CONDUCT.md). Report a
vulnerability privately, as the [security policy](SECURITY.md) explains, never in a public issue.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE). Each package carries its own licence file.
