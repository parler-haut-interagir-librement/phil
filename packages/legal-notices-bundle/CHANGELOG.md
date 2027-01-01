# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/legal-notices-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

Keep one writing per locale in the configuration, `fr_CA` or `fr-CA`: with both for the same text, the container no longer
builds. If your application overrides `document.html.twig` or `history.html.twig`, take up the `lang` of each text and
the link that replaces the sections of today under an old policy.

### Added

- A version keeps the values it was published with: `values`, under a version of the configuration, written by the
  command `phil:legal-notices:freeze <document> <number>`. Run it before you change the publisher or a retention period;
  `phil:legal-notices:check` notes the old versions that show the values of today, its exit code unchanged.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.
- Requires `phil/legal-notices` 0.3, which refuses two writings of a locale.

### Fixed

- A body, a summary or a consent category given twice for a locale, as `fr-CA` and `fr_CA`, fails the container build,
  a body given as a text and as a file included; the last one replaced the other without a word.
- The pages are cached until the next version takes effect at most: the version replaced was shown for five minutes
  more, and the new one announced as still to come for an hour. The clock is read once per page.
- The history marks the version in force as the current one of the list, `aria-current="true"`, no longer as the page
  open.
- A text shown in another language than the page carries its `lang`, and `Content-Language` names both: an English body
  on a French page was read with a French voice. The summaries and the cookie categories fall back to `default_locale`,
  as the bodies do.
- A privacy policy replaced or withdrawn no longer shows the retention periods and the cookies of today under its text:
  it links to the version in force.
- The HTML of a body is kept in the system cache until the next `cache:clear`: it was converted and purified for every
  page shown, more than 50 ms for 50 KiB. Requires `symfony/cache-contracts`; refuses `symfony/cache` before 8.2.2,
  whose security releases fix the advisories on the earlier versions.

### Security

- Refuses `phil/terms-bundle` before 0.7.1-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.2.5-alpha - 2026-12-29

### Security

- Refuses `phil/terms-bundle` before 0.7.0-alpha when installed, where MySQL let a member through on another's
  acceptance; earlier versions are no longer accepted.

### Fixed

- Requires `phil/legal-notices` 0.2.2-alpha: a page asked for in `fr-CA` shows its retention periods, its labels and its
  consent categories in French, as one asked for in `fr_CA`.

## 0.2.4-alpha - 2026-12-26

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements take `phil/backup` 0.4, and no earlier version.

### Security

- Refuses `phil/backup-bundle` before 0.3.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.
- Refuses `phil/markup` before 0.6.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.2.3-alpha - 2026-12-22

### Changed

- The development requirements take `phil/markup` 0.5, `phil/sitemap` 0.2, `phil/sitemap-bundle` 0.2,
  `phil/structured-data` 0.2 and `phil/structured-data-bundle` 0.2, the minor versions published on 2026-12-18, and no
  earlier ones.

### Removed

- The Shadcn kit of the Symfony UX Toolkit is no longer supported: the pages are drawn by `phil/ux-kit-bundle` alone,
  and the development requirements drop `symfony/ux-toolkit`.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-18

### Changed

- The development requirements take `phil/backup` 0.3, the minor version published on 2026-12-16, and no earlier one.
- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- Requires `symfony/ux-twig-component` 3.9.1: the security release of Symfony UX of 2026-12-16 pairs it with the patched
  `symfony/ux-live-component`, which requires it, and earlier versions are no longer accepted.
  `symfony/ux-twig-component` has no advisory of its own; the advisories of `symfony/ux-live-component` it goes with:
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`.

## 0.2.1-alpha - 2026-12-16

### Changed

- The development requirements take `phil/markup` 0.4, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/backup-bundle` 0.2 and `phil/privacy-bundle` 0.6, the minor versions published
  on 2026-12-11, and no earlier ones.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/legal-notices` 0.2.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), for its hardening of the requests the
  components answer; earlier versions are no longer accepted.

### Changed

- Accepts `phil/legal-notices` 0.2.0-alpha, released the same day, as well as 0.1.1.
- Requires `phil/backup` 0.2.0-alpha, released beside this version; earlier versions are no longer accepted.

### Added

- The retention of the backups in the privacy policy, read from the rotation of phil/backup-bundle when the container
  is built: the line `backups` (`retention.backups.id`), listed after the periods of the schedule and named in a body by
  `${retention.backups}`, its period the longest rule of the rotation — `rotation: { daily: 7, weekly: 4, monthly: 12 }`
  states "12 months" —, "kept with no set end" without a rotation. On by default when phil/backup-bundle is registered
  (`retention.backups.enabled`); `retention.backups.interval` (`P1D`) says how often a backup is taken, and
  `retention.backups.labels` what the backups keep. A rotation whose period cannot be written fails the build. See
  [phil/backup-bundle](doc/integrations.md#philbackup-bundle). Requires `phil/legal-notices` 0.2.0-alpha, for
  `BackupRotation` and `ChainedRetentionDurations`.

## 0.1.3-alpha - 2026-12-08

### Security

- Requires `phil/legal-notices` 0.1.1-alpha, which checks the contact email of a site with `phil/email-address`; earlier
  versions are no longer accepted.

### Fixed

- The pages show the date a version takes effect as the day of the configuration, a UTC day: Twig drew it in the
  default time zone of PHP, where a version in force since January 1 read "since December 31" west of Greenwich.

## 0.1.2-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- `TwigExtraExtensionPass`, given the service and the class of the bundle's extension, takes the place of
  `IntlExtensionPass` and keeps one extension of twig/intl-extra and one of twig/string-extra in Twig.

### Fixed

- The footer links keep the capitals their labels are written with: the `u.title` filter of `twig/string-extra`, now
  required, makes the first letter a capital where `capitalize` lowered the others, `WCAG statement` rather than
  `Wcag statement`. The bundle registers that extension, removed when the application registers its own.

## 0.1.1-alpha - 2026-11-25

### Changed

- The development requirements accept `phil/markup` 0.3 and `phil/privacy-bundle` 0.3, the minor versions of their main
  branches and no earlier one, so that the package installs on its own beside those packages.
- Requires the latest minor of each dependency (`twig/twig` 3.31, `symfony/ux-twig-component` 3.8,
  `symfony/translation-contracts` 3.8, `twig/intl-extra` 3.31), and of each development requirement
  (`symfony/ux-toolkit` 3.8, `twig/extra-bundle` 3.31, `twig/html-extra` 3.31).
- The development requirements take `twig/html-extra` 3.31.1 or later, which fixes the advisories of its sandbox
  published on 2026-11-24.

### Fixed

- An application with TwigExtraBundle and its intl part enabled no longer fails with "Unable to register extension
  IntlExtension as it is already registered": the bundle registers its extension of twig/intl-extra, and the compiler
  pass `IntlExtensionPass` removes it when another Twig extension of that class is registered, before TwigBundle adds
  the extensions to Twig. The check of `twig_extra` among the extensions, which never saw it while the bundle loaded,
  is gone.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.0-alpha - 2026-11-15

### Added

- `PhilLegalNoticesBundle` and its configuration `phil_legal_notices`: the identity of the site, the versions of the
  legal notice and the privacy policy with their bodies inline or in files, a source of the application instead, the
  retention periods, the consent categories, the renderer, the pages, the footer and the sitemap section.
- The checks of the container build: the identity, every version, the consent categories, the files of the bodies,
  and the fields each published or withdrawn document requires.
- `ConfigDocumentSource`, the versions of the configuration, built once.
- `MarkupBody`, the bodies rendered and purified by phil/markup; the plain text renderer without it.
- `ScheduleRetentionDurations`, the retention periods of the schedule of phil/privacy-bundle, with their labels by
  locale; `ConfiguredConsentCategories`, the consent categories of the configuration.
- `DocumentController` and the routes of `config/routes.php`: `/legal` and `/privacy`, their `/history` and each
  version at `/v{number}`, cached, with their `Content-Language`; the templates in English and French, every word and
  mark of punctuation from the `phil_legal_notices` translation domain, the retention periods and the consent
  categories under the privacy policy, their cookies as a list in the language of the page by the `format_list` filter
  of twig/intl-extra, whose extension the bundle registers when TwigExtraBundle does not.
- The pages drawn by the recipes `badge` and `table` of the PHIL UX kit, or of the Shadcn kit of the Toolkit on
  Tailwind, installed by the Symfony UX Toolkit and listed in `PhilLegalNoticesBundle::RECIPES`; `KitComponents`,
  `KitSubdirectoryPass` and the option `pages.kit_subdirectory`, which name them after the components subdirectory of
  the Toolkit.
- `FooterLinks` and the Twig functions `phil_legal_notices_links()` and `phil_legal_notices_kit()`, declared by
  attributes on the runtime `LegalNoticesExtension`, with the policies of phil/terms-bundle and the links
  of the services tagged `phil_legal_notices.footer_link`, through `FooterLinkProvider`; the template `_links.html.twig`.
- `phil:legal-notices:check`, what the public documents lack; `phil:legal-notices:announce`, a `DocumentPublished` for
  each version published in the last days.
- `LegalUrlProvider`, the pages of the documents in force for phil/sitemap-bundle.
- `LegalPagesStructuredData`, the pages of the documents as `WebPage` nodes for phil/structured-data-bundle.
- The Flex recipe in `recipe/0.1`: the bundle registered, the routes in English and French, a configuration whose
  legal notice and privacy policy are drafts, and their bodies in `legal/`, in English and French.
- The documentation in `doc/`, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
