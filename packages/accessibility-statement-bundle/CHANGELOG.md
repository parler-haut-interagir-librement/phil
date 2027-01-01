# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/accessibility-statement-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

### Changed

- The development requirements accept `phil/legal-notices-bundle` 0.3, the minor version its main branch opens, as well
  as 0.2.

### Security

- Requires `phil/accessibility-check` 0.1.4-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/accessibility-statement` 0.1.6-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.3.0-alpha - 2026-12-22

### Changed

- The administration follows the new `Alert` of `phil/ux-kit-bundle`: a refusal is in `danger`, and neither it nor the
  notice of a publication, both rendered with the page, takes a live role.

### Removed

- The Shadcn kit of the Symfony UX Toolkit is no longer supported: the templates are drawn by `phil/ux-kit-bundle`
  alone, and the development requirements drop `symfony/ux-toolkit` and `twig/html-extra`.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- Requires `symfony/ux-twig-component` 3.9.1: the security release of Symfony UX of 2026-12-16 pairs it with the patched
  `symfony/ux-live-component`, which requires it, and earlier versions are no longer accepted.
  `symfony/ux-twig-component` has no advisory of its own; the advisories of `symfony/ux-live-component` it goes with:
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`.
- Refuses `symfony/security-core` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- Requires `phil/accessibility-check` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/accessibility-statement` 0.1.5-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.2.1-alpha - 2026-12-16

### Changed

- The development requirements take `phil/legal-notices-bundle` 0.2, the minor version published on 2026-12-11, and no
  earlier one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/accessibility-statement` 0.1.4-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.2.0-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), for its hardening of the requests the
  components answer; earlier versions are no longer accepted.

### Added

- The wording `sgqri-008`, for the public bodies of Québec: the commitment the Québec standard on web accessibility
  asks of them, and SGQRI 008 3.0, which requires WCAG 2.1 AA and some success criteria of WCAG 2.2.
- The page shows when the version was last reviewed, from `reviewed_at`, apart from its publication; a date YAML reads
  as a timestamp is read as the moment it is, as for `published_at`.
- Each wording but `wcag` links to the standard it names (`hreflang` of its page); `wcag` names the statement's
  standard, and links to it, when the statement has one. The templates get it as `framework`. The link follows the
  locale of the request: the French page links to the French page of CAN/ASC-EN 301 549 (`hreflang="fr"`).
- `phil:accessibility-statement:review <version> [--at=…]` and `Application\StatementReviewer`, with the `doctrine`
  source: a version kept in the table receives the date of its review after its publication, now or at the moment the
  review was done, kept in UTC. Only `reviewed_at` of its document is rewritten; a review before the publication,
  before the review already recorded or still to come is refused, and so is a version the table does not keep
  (`StatementNotStored::notKept()`) or a statement of the configuration (`ReviewRefused::readOnly()`), which is
  reviewed by writing `reviewed_at` there. A store of the application's own takes reviews by implementing
  `Domain\Contract\ReviewableStatements`.

### Changed

- The wordings `en-301-549` and `aca` name the standard by its edition and the target WCAG that edition requires, then
  the target the statement claims, which may be stronger: EN 301 549 V3.2.1, the edition cited in the Official Journal
  of the EU, unless the statement names V4.1.1; CAN/ASC-EN 301 549:2024, which requires WCAG 2.1 AA. A statement `aca`
  aimed at WCAG 2.2 no longer says that the Canadian standard applies WCAG 2.2.
- A statement that does not go with the wording — a target weaker than the standard of the wording requires, or a
  standard the wording does not speak of — fails the container build when it comes from the configuration, and the
  administration page refuses to publish it (`PublicationRefused::inconsistent()`). A configuration `aca` or
  `en-301-549` aimed at WCAG 2.0, or at level A, now fails: aim it at WCAG 2.1 AA or more, or choose `wcag`.
- The draft of the administration page leaves out the review of the version it copies: the next version is not
  reviewed yet.

## 0.1.4-alpha - 2026-12-08

### Security

- Requires `phil/accessibility-statement` 0.1.2-alpha, which checks the email of a feedback contact with
  `phil/email-address`; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-02

### Fixed

- Each plural of the catalogue `phil_accessibility_statement+intl-icu` (`content.occurrences`, `feedback.response_days`,
  `preparation.pages`) names the category `one` beside its exact `=1`, as the plural rules of English and French ask for
  whole numbers and as a translation tool looks for; the text of `=1` stays, and `one` takes the singular.

## 0.1.2-alpha - 2026-12-01

### Changed

- Suggests `ext-intl`, with which the translator formats the ICU messages of the labels that follow a count.

### Fixed

- The labels that follow a count (`content.occurrences`, `feedback.response_days`, `preparation.pages`) are ICU messages
  of the catalogue `phil_accessibility_statement+intl-icu`, given `{count}`: a count of 0 no longer makes the translator
  throw an `InvalidArgumentException`, which answered 500, and French puts 0 and a fraction in the singular, as its
  plural rules ask. A number is printed in the format of the locale (`1,000,000`, `1 000 000`). An application that
  overrides one of these keys moves it to its own `phil_accessibility_statement+intl-icu` catalogue, in ICU
  MessageFormat.

### Security

- Requires `phil/accessibility-statement` 0.1.1-alpha, which no longer accepts the vulnerable versions of its own
  dependencies; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-25

### Changed

- Requires the latest minor of each dependency (`twig/twig` 3.31, `symfony/ux-twig-component` 3.8,
  `symfony/translation-contracts` 3.8), and of each development requirement (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4, `symfony/service-contracts` 3.8, …). The publication dates are read through the type
  provider of the connection, as DBAL 4.6 asks, instead of the static `Type::getType()`.
- The development requirements take `twig/html-extra` 3.31.1 or later, which fixes the advisories of its sandbox
  published on 2026-11-24.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.0-alpha - 2026-11-15

### Added

- `PhilAccessibilityStatementBundle` and its configuration `phil_accessibility_statement`: the source of the versions,
  the connection, the clock, the default locale, the wording, the layout, the cache age, the feedback route, the
  feedback form of `phil/forms-bundle`, the subdirectory of the recipes of the kit, the administration page, the
  statement read and checked when the container is built — unquoted YAML dates read back as moments —, and the audit.
- `Domain\Contract\StatementRepository` — `latest()`, `find()`, `publications()`, `writable()`, `add()` — and
  `StatementNotStored`; `Infrastructure\Config\ConfiguredStatements`, the statement of the configuration, read only,
  none published while the configuration holds none;
  `Infrastructure\Doctrine\DbalStatements`, the versions in the table `phil_accessibility_statement`, inserted once,
  listed by number and moment without reading the documents, the configuration a version while the table holds none of
  its number, a newest row that no longer reads leaving no version in force and a warning with its number in the
  log, the moment of each publication written and read back in UTC; `StatementTables` and
  `StatementSchemaListener`, the table added to the schema of the ORM.
- `Infrastructure\Http\StatementController` and `config/routes.php`: the version in force at `/accessibility` and
  `/accessibilite`, each version at `/accessibility/v{n}` and `/accessibilite/v{n}`, 404 when there is none,
  `Cache-Control` from `cache_max_age`.
- Templates `layout.html.twig`, `statement.html.twig`, `_versions.html.twig` and the wordings `wcag`, `en-301-549`
  and `aca`, drawn with the recipes `Card`, `Badge`, `Table` and `Button` of the PHIL UX kit or the Shadcn kit
  installed by the Symfony UX Toolkit, passing only the props both kits share and writing no word of their own, named
  by `KitComponents` after the subdirectory of the Toolkit (`KitSubdirectoryPass`) or `kit_subdirectory`: the
  commitment,
  the status and the recommendation of the W3C, the content not accessible by reason with occurrences, alternatives
  and dates of fix, the alternatives, the feedback channels with the route of a form, the enforcement procedure, the
  preparation and the versions in a table; a button to the form of `feedback_form` or to `feedback_route`;
  translations in English and French, the titles of the success criteria included,
  the French ones those of the W3C Authorized Translation read from `phil/accessibility-statement`.
- `Infrastructure\Twig\StatementExtension`: `phil_accessibility_statement_link()`, a footer link translated and
  escaped with plain attributes only, `phil_accessibility_statement_path()`, `phil_accessibility_kit()` and the filter
  `phil_accessibility_text`.
- `Infrastructure\LegalNotices\StatementFooterLink`: the statement among the legal links of `phil/legal-notices-bundle`.
- `Infrastructure\Audit\ReportDirectory`: the latest audit as a directory of JSON reports of
  `phil/accessibility-check`, dated by the newest, at most 1 000 reports of 5 MiB checked before they are read;
  `audit.source` for an `AuditSource` of the application.
- `Application\StatementRegenerator` and `NothingToRegenerate`: the next version from the version in force and the
  latest audit, shown or published.
- `Application\StatementPublisher` and `PublicationRefused`: the draft of the next version — from the latest audit,
  or the version in force renumbered and dated now, in UTC — and its publication from a document, refused unless it
  reads and carries the next number.
- `Infrastructure\Http\StatementAdminController`, `config/admin_routes.php` and `admin.html.twig`: the
  administration page, behind the role `admin.role` and a CSRF token, drawn with the recipes `Alert`, `Field`,
  `Textarea`, `Button`, `Table` and `Badge`; the versions, the draft, the reason of a refusal; with the `config`
  source, the next version to write there.
- `Infrastructure\Console\RegenerateCommand`, `phil:accessibility-statement:generate`: publishes the next version, or
  shows it with `--dry-run` and with the `config` source, as a summary or as JSON.
- The Flex recipe in `recipe/0.1`: the bundle registered, `config/packages/phil_accessibility_statement.yaml` with the
  first version commented out, so that nothing is published until the application writes it, and
  `config/routes/phil_accessibility_statement.yaml` with the page.
