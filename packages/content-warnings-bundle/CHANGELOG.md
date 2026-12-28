# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/content-warnings-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.4-alpha.

### Fixed

- Preferences saved by a visitor without a session apply to the same response, not only to the next request.

## 0.2.3-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-18

### Security

- Refuses `symfony/http-foundation` before 8.2.2 when installed: the package runs it when the application has it, and
  the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer
  accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high),
  `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and
  `CVE-2026-150267`.

## 0.2.1-alpha - 2026-12-16

### Security

- Requires `symfony/form` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`.

## 0.2.0-alpha - 2026-12-01

### Added

- A property typed `ContentWarnings` maps to `phil_content_warnings`, so that its `#[ORM\Column]` names no type: the
  bundle adds its class to the shared typed field mapper `phil.doctrine.typed_field_mapper`, chained after the
  application's, once the type is registered. A column that names its `type` keeps it.

### Changed

- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- Requires the latest minor of each dependency (`symfony/service-contracts` 3.8), and of each development requirement
  (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).

## 0.1.0-alpha - 2026-11-11

### Added

- `PhilContentWarningsBundle`, extension alias `phil_content_warnings`, with the keys `base_catalogue`,
  `catalogue_files`, `catalogue`, `default_display`, `fallback_locales` and `preferences_store`; the catalogue is
  built when the container is compiled, so a definition that breaks a rule stops the build.
- `CatalogueFactory`, `CatalogueLabels` and `WarningScreen`, which build the catalogue, label it in the current
  locale and decide for the current reader.
- `Contract\WarningPreferencesStore`, `SessionWarningPreferences`, which never starts a session to read and gives
  the defaults for preferences it cannot read back, `InMemoryWarningPreferences`, reset between requests, and
  `Exception\PreferencesNotSaved`.
- `ContentWarningsColumnType`, the column type `phil_content_warnings`.
- `ContentWarningsType` and `ContentWarningsTransformer`, which keep the severity and note of a warning kept and the
  warnings of themes the catalogue no longer has; the form theme `@PhilContentWarnings/form/theme.html.twig`, a
  fieldset per category; `WarningPreferencesType` and `WarningPreferencesTransformer`, which keep what the form does
  not list and the severity of a display kept.
- `ContentWarningsExtension`: `content_warnings_decision`, `content_warning_label`, `content_warning_description`,
  `content_warning_category`; the template `@PhilContentWarnings/fold.html.twig`.
- The Stimulus controller `reveal` and the stylesheet `assets/styles/content-warnings.css`, its fade-in only without
  `prefers-reduced-motion: reduce`.
- The labels and messages in English, French, Spanish, German, Italian and Portuguese, in `translations/`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
