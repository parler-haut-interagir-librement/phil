# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/settings-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.4-alpha.

### Changed

- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.

## 0.4.3-alpha - 2026-12-29

### Changed

- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.

### Security

- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

## 0.4.2-alpha - 2026-12-26

### Changed

- The development requirements take `phil/notifications-bundle` 0.8, the minor version released with it, and no earlier
  one.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Refuses `phil/notifications-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

## 0.4.1-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.4.0-alpha - 2026-12-18

### Security

- A setting that would hold a secret is refused when the container is built, with the advice to keep it in Symfony's
  secrets vault (`secrets:set`) and read it as `%env()%`: one declared `sensitive: true`, or a text whose key names a
  password, a token, a key, credentials or a DSN. The settings table keeps its values readable, in its backups and
  exports too. A text so named that holds no secret is declared `sensitive: false`.

### Added

- `Settings::source()` and the `ValueSource` enum say where a value comes from: stored, a visitor's cookie, or the
  default.
- The preview says where each value comes from, now and once saved: a setting brought back to its default shows the
  default taking over. The template receives `current_source` and `proposed_source`, translated in English and French.

### Changed

- `SettingPreview` takes the sources of its two values, `currentSource` and `proposedSource`, as required arguments.

- The development requirements take `phil/notifications-bundle` 0.7, the minor version published on 2026-12-16, and no
  earlier one.

## 0.3.1-alpha - 2026-12-16

### Security

- Requires `symfony/form`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and
  `symfony/security-core` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`;
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`.

## 0.3.0-alpha - 2026-12-15

### Security

- Refuses `easycorp/easyadmin-bundle` before 5.11.2 when it is installed: the security release of 2026-12-15 fixes the
  advisories on the versions up to 5.11.1, among them custom actions and nested forms that bypass
  `setEntityPermission()` or the `EA_ACCESS_ENTITY` voters, search, filters and sorting that read restricted fields, and
  uploaded files saved under an executable or HTML extension. The 22 advisories of 2026-12-15, all fixed in 5.11.2:
  `GHSA-6f79-wg5c-74vr` and `GHSA-cvr9-v475-4f6g` (high); `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`,
  `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`, `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`,
  `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`, `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`,
  `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`, `GHSA-wp2c-2c4w-fhmv` and `GHSA-xhhj-2rrf-xx5c`
  (moderate); `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` and `GHSA-84qg-g3px-fp77` (low).

### Added

- The site's settings in an EasyAdmin back office: with EasyAdminBundle 5.11 or later registered, `SettingsController`
  grafts the page of the site's settings on every dashboard through `#[AdminRoute]` (`admin_settings_site` under a
  dashboard whose route is `admin`), with the same sections, roles, form and preview, rendered in
  `@PhilSettings/easyadmin/layout.html.twig`; the links between sections and the redirections stay on the dashboard.
  The bundle's own routes and the preferences work as before, without EasyAdmin.
- `SettingsAdmin::menuItem()`, the dashboard menu's link to the site's settings (`MenuItem::linkTo()` on the `site`
  action), `SettingsAdmin::siteRoute()` and `SettingsAdmin::dashboardRoute()`, the routes of a request.

### Changed

- `template` is the template of the pages outside an EasyAdmin dashboard; on a dashboard, the site's settings render
  in `SettingsAdmin::LAYOUT`.
- [The settings pages](doc/pages.md) describe the site's settings in an EasyAdmin back office.

## 0.2.3-alpha - 2026-12-08

### Changed

- The development requirements accept `phil/notifications-bundle` 0.5, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.
- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.

### Security

- `phil_document_attributes()`, whose output Twig does not escape, escapes each value it writes and refuses, with a
  `LogicException`, a name that is not `data-` and a name a declaration could give. Declarations already restrict both
  to lowercase letters, digits, `_` and `-`, so no page changes; the function no longer relies on them alone.

## 0.2.2-alpha - 2026-11-25

### Changed

- The development requirements accept `phil/notifications-bundle` 0.4, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.2.1-alpha - 2026-11-24

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- The development requirements accept `phil/notifications-bundle` 0.3 and `phil/privacy-bundle` 0.3, the minor versions
  of their main branches and no earlier one, so that the package installs on its own beside those bundles.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `twig/twig` 3.31, `symfony/service-contracts`
  3.8, `symfony/translation-contracts` 3.8), and of each development requirement (`doctrine/orm` 3.8,
  `doctrine/doctrine-bundle` 3.4).

## 0.2.0-alpha - 2026-11-18

The scopes, subjects, keys and versions of the two tables compare byte by byte on
MySQL and MariaDB. See [Upgrading from 0.1](doc/storage.md#upgrading-from-01).

### Changed

- `SettingTables::configure()` takes the platform of the connection as its second argument, and the schema listener
  gives it: on MySQL and MariaDB, `scope`, `subject` and `setting_key` of `phil_settings` and `version` of
  `phil_settings_migrations` take the `utf8mb4` character set and the `utf8mb4_bin` collation. PostgreSQL and SQLite
  keep their default, which compares bytes already.

### Fixed

- Under the default case-insensitive collation of MySQL and MariaDB, the users `Ann` and `ann` shared one row per key:
  each read and overwrote the other's settings.

## 0.1.0-alpha - 2026-11-14

### Added

- `Domain\Setting\SettingDefinition`: a setting's key, type (`SettingType`: boolean, integer, text, choice, choices),
  default, rules — bounds, length, pattern, up to 100 choices —, scope (`Scope`: user or site), section, translation
  keys, role, whether visitors keep it, its root attribute and its order; it checks a value, with a reason a form
  translates (`InvalidSettingValue`), and encodes and decodes it as JSON, a stored value it no longer accepts read as
  null. `SectionDefinition`, `Keys` and `Ordering`, which places declarations by `before` and `after`.
- `Domain\ValueObject\Subject`, a user by identifier or the site; `Domain\Contract\SettingRepository`; the exceptions
  `SettingsException`, `InvalidSetting` and `UnknownSetting`.
- `Application\SettingCatalog`, the declarations in their order, refusing a key twice, a section missing or a circle,
  with the settings of the root element kept apart.
- `Application\Settings`: typed reading with the default — the site's value, a user's, the current user's, or a
  visitor's —, previewing what a save would do (`SettingPreview`), saving only what differs from the default after
  checking every value, restoring defaults, forgetting a subject, one read per subject and request, each value decoded
  once, and a reset between requests; `Event\SettingsChanged`, made of identifiers.
- Migrations of the stored values: `Domain\Contract\SettingMigration` declared with `#[AsSettingMigration]` and its
  version, ordered by `before` and `after`; the steps `Step::rename()`, `convert()`, `defaultChanged()` and `remove()`;
  `Application\Migration\SettingMigrator`, which applies each pending migration once in one transaction with its
  version, or tries them on a dry run; the port `SettingMigrationStore`; the command `phil:settings:migrate` and its
  `--dry-run`; `SettingMigrationsPass`, which refuses a version malformed or given twice.
- `Application\BuiltInSettings`: the sections general, notifications, privacy and display; the display preferences
  — theme, motion, contrast, text size —, kept for visitors and written on the root element; the notification
  preferences — digest, email, Web Push, quiet hours.
- `Application\Visitor\PreferenceCookieFormat`, the bounded and lenient cookie of a visitor's preferences, with its fuzz
  target; `Application\DocumentAttributes`, the root element's attributes; the ports `CurrentUser` and
  `VisitorPreferences`.
- `Infrastructure\Doctrine\DbalSettingRepository` on the table `phil_settings`, one row per subject and key, and the
  table `phil_settings_migrations` of the versions applied, added to the ORM's schema by `SettingSchemaListener`;
  `Infrastructure\Memory\InMemorySettingRepository` for tests.
- `Infrastructure\Http\SettingsController`: the preferences and the site's settings, a section per page, shown by
  scope, visitor and role, previewed without saving, saved and redirected, refused in a `422`;
  `Http\PreferenceCookie`, strictly necessary, HTTP-only and `SameSite=Lax`; `Form\SettingsForm`, a classless form
  per section, its errors translated, its CSRF token stateless; the templates, the routes, and the texts in English
  and French.
- `Infrastructure\Twig\SettingsExtension`: `phil_setting()` and `phil_document_attributes()`; the Stimulus controller
  `document`, which applies a display preference as soon as it is chosen.
- `Infrastructure\Notifications\SettingsNotificationPreferences`, the notifications bundle's preferences, set as that
  bundle's when it is installed; `Infrastructure\Privacy\SettingsPrivacy`, the privacy bundle's export and erasure.
- `PhilSettingsBundle` and its configuration `phil_settings`; `#[AsSetting]` and `#[AsSettingSection]`, read by
  `DeclaredSettingsPass`, which builds the catalog when the container is built and refuses forms without their CSRF
  protection.
- The benchmarks of the root element's attributes and of the cookie; a functional suite with SecurityBundle, signing in
  by HTTP Basic, for the site's settings and their roles.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The Flex recipe in `recipe/0.1`: the bundle registered, `config/packages/phil_settings.yaml` with the role of the
  site's settings and `config/routes/phil_settings.yaml` with the preferences and the site's pages.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
