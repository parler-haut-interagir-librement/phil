# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/contact-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.4-alpha.

### Changed

- The development requirements take `phil/structured-data` 0.2, the minor version published on 2026-12-18, and no
  earlier one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.
- Requires `phil/instant-messenger-bundle` 0.1.5-alpha, its latest security release; earlier versions are no longer
  accepted.
- Requires `phil/phone-bundle` 0.2.2-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/url-bundle` 0.4.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.3-alpha - 2026-12-18

### Changed

- Accepts `phil/url-bundle` 0.3, the minor version its main branch opens, as well as 0.2.1.
- The development requirements accept `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/http-foundation` before 8.2.2 when installed: the package runs it when the application has it, and
  the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer
  accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high),
  `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and
  `CVE-2026-150267`.

## 0.2.2-alpha - 2026-12-16

### Changed

- The development requirements take `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/form` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`.
- Requires `phil/instant-messenger-bundle` 0.1.3-alpha, its latest security release; earlier versions are no longer
  accepted.
- Requires `phil/phone-bundle` 0.2.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/url-bundle` 0.2.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/contact` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-08

### Security

- Requires `phil/contact` 0.1.2-alpha, which no longer copies a refused email address into its messages, and checks it
  with `phil/email-address`; earlier versions are no longer accepted.
- Requires `phil/instant-messenger-bundle` 0.1.2-alpha, which no longer accepts the versions of `phil/instant-messenger`
  before its security fix; earlier versions are no longer accepted.

### Changed

- The development requirements take `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer
  accepted.

## 0.2.0-alpha - 2026-12-01

### Added

- A property typed `ContactCard` maps to `phil_contact`, so that its `#[ORM\Column]` names no type: the bundle adds its
  class to the shared typed field mapper `phil.doctrine.typed_field_mapper`, chained after the application's, once the
  type is registered. A column that names its `type` keeps it.

### Changed

- Requires `phil/url-bundle` 0.2, the minor version published on 2026-12-01, and no earlier one.

### Security

- Requires `phil/instant-messenger-bundle` 0.1.1-alpha, which no longer accepts the vulnerable versions of its own
  dependencies; earlier versions are no longer accepted.
- Requires `phil/contact` 0.1.1-alpha, which no longer accepts the vulnerable versions of its own dependencies; earlier
  versions are no longer accepted.
- Requires `phil/phone-bundle` 0.2, the minor version published on 2026-12-01: 0.1.1-alpha and earlier, whose
  `PhoneNumberTransformer` wrote the number typed in its messages until 0.1.2-alpha, are no longer accepted.
- Requires `phil/phone` 0.1.2-alpha, which no longer writes the number typed in the messages of its exceptions; earlier
  versions are no longer accepted.

## 0.1.1-alpha - 2026-11-25

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- The development requirements ask for the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

## 0.1.0-alpha - 2026-11-12

### Added

- `ContactCardType`, `EmailAddressType`, `PhoneLineType` and their transformers; the form theme
  `@PhilContact/form/theme.html.twig`, which gives the collection controller the index after the highest key, so an
  entry added after a failed submission never takes the key of a kept entry; the Stimulus controller `collection`.
- `PersonNameType` and `PersonNameTransformer`, a person name in its parts with the `autocomplete` tokens of its
  fields, and the `structured_name` and `culture` options of `ContactCardType`, the structured name giving the card the
  name it lacks.
- `ContactCardColumnType`, which keeps the structured name in the same column; `VCardResponse` and
  `JSContactResponse`, which turn a slash or a backslash in the file name into `_`; `ContactExtension`, whose
  `contact_json_ld` adds the card to the page's graph of phil/structured-data-bundle when that bundle is installed,
  and prints its own script element otherwise, and whose `person_name` writes a name displayed, formal or sorted.
- The `JSContactReader` service of phil/contact, its bounds and region under `phil_contact.jscontact`.
- The labels and messages in English and French, in `translations/`.
- `PhilContactBundle`, extension alias `phil_contact`, and its configuration.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
