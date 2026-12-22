# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/address-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.5-alpha.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.4-alpha - 2026-12-18

### Security

- Refuses `symfony/routing` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.

## 0.2.3-alpha - 2026-12-16

### Security

- Requires `symfony/form`, `symfony/http-foundation` and `symfony/validator` 8.2.2: the security releases of Symfony of
  2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`; `symfony/http-foundation` `CVE-2026-149603` (high),
  `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`; `symfony/validator` `CVE-2026-151738` (high).

## 0.2.2-alpha - 2026-12-08

### Security

- Requires `phil/address` 0.1.1-alpha, whose `DataImporter` no longer deletes the files a symbolic link points to;
  earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-02

### Changed

- `symfony/translation` is required, no longer suggested: its `LocaleSwitcher`, whose locale the address filters follow
  when given none, is always there to give the page its locale back after a sub-request. PHP's default locale serves
  only an application that turns the translator off.

### Fixed

- The `address`, `address_lines` and `address_label` filters and the `country_name` function without a locale write
  in the current locale of Symfony's `LocaleSwitcher`, and in PHP's default locale only without one: a sub-request in
  another language, which leaves PHP's default locale behind, no longer changes the language of the rest of the page.

## 0.2.0-alpha - 2026-12-01

### Added

- A property typed `Address` maps to `phil_address`, so that its `#[ORM\Column]` names no type: the bundle adds its
  class to the shared typed field mapper `phil.doctrine.typed_field_mapper`, chained after the application's, once the
  type is registered. A column that names its `type` keeps it.

### Changed

- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- Requires the latest minor of each dependency (`symfony/translation-contracts` 3.8), and of each development
  requirement (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).

## 0.1.0-alpha - 2026-11-11

### Added

- `CountryFields` and `KnownCountries`.
- `ValidAddress` and its validator.
- `AddressColumnType`.
- `PhilAddressBundle`, extension alias `phil_address`, with the keys `default_country` and `format_url`.
- `AddressType` and `AddressTransformer`: the form keeps only the fields the submitted country writes, so changing
  the country of an address being edited drops the hidden fields of the other country, and a violation on a field
  the form does not show goes to the form. The format URL the form gives the controller asks for the recipient's
  fields with `with_recipient`.
- `AddressFormatController` and `config/routes.php`: the format endpoint takes its language from the `locale` query
  parameter that the form writes in the URL, and is public only then; without it, the answer follows the request's
  language and is private, so a shared cache never serves one language's labels to a person reading another.
- `AddressExtension`, with the Twig function `address_schema`: schema.org data for JSON-LD. The `twig/twig`
  suggestion names the filters and functions; the bundle has no form theme.
- The Stimulus controller `address`, in `assets/`, which applies only the answer for the country still chosen, and
  dispatches `failed` when the request fails.
- The labels and messages in English and French, in `translations/`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
