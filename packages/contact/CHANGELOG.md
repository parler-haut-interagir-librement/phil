# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/contact` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.4-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.
- Accepts `phil/enums` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.3-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-08

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

### Security

- `InvalidContact::email()` no longer copies the input into its message, which may reach a log: an email address
  mistyped is most often the real one. The message says `The text is not an email address.`, and the new property
  `$input` keeps the first 100 characters of the input, for a form that shows it back to the person who typed it.
  The other refusals keep their message, and their `$input` is empty.
- `Email::of()` checks an address by `phil/email-address` instead of PHP's `FILTER_VALIDATE_EMAIL` on the ASCII form
  `idn_to_ascii()` gave, as in the other PHIL packages: the domain is checked by IDNA with the STD3 rules and the bidi
  and joiner checks, and a top-level label that is a single letter or only digits is refused. A quoted part before the
  @ is still accepted, as a card may carry one. Requires `phil/email-address` 0.1.
- Requires `phil/address` 0.1.1-alpha, whose `DataImporter` no longer deletes the files a symbolic link points to;
  earlier versions are no longer accepted.
- Requires `phil/instant-messenger` 0.1.2-alpha, which no longer copies a refused handle into its messages; earlier
  versions are no longer accepted.

## 0.1.1-alpha - 2026-12-01

### Fixed

- The capital of what `PersonName::sortKey()` keeps of a particle follows the rules of the name's language, through
  `symfony/string`, now required: `İbn Sina, Ali` for a Turkish name rather than `Ibn Sina, Ali`, `IJ` in Dutch.

### Security

- Requires `phil/instant-messenger` 0.1.1-alpha, which no longer accepts the vulnerable versions of its own
  dependencies; earlier versions are no longer accepted.
- Requires `phil/phone` 0.1.2-alpha, which no longer writes the number typed in the messages of its exceptions; earlier
  versions are no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-12

### Added

- `ContactCard`, `Email`, `PhoneLine`, `PhoneRole`; `VCard`, `SchemaOrg`, `ContactCardArray`; `ContactException`,
  `InvalidContact` and `UnreadableContact`. `Email::of()` keeps the whole local part when lowering the domain changes
  its length in bytes (`ada@İnfo.com`). `VCard` escapes a lone carriage return in a text value, so a value cannot
  start a new vCard property.
- `PersonName`, a person's name in its parts — given name, additional names, particle, family name, second family
  name, honorific, generation, credential, culture and order —, with `display()`, `formal()`, `sortKey()` and
  `sortFamily()`; `NameOrder`; `NameConvention` and `NameConventions`, the order and sort key of the names of each
  culture, tested on real names. `ContactCard`'s `structuredName`, which gives the card its name when it has none;
  `N` in `VCard`, with `LANGUAGE`, `SORT-AS` and the components of RFC 9554; the name's parts in `SchemaOrg`; the
  `structuredName` key in `ContactCardArray`, missing from cards stored without one.
- `JSContactCard`, `JSContactWriter`, `JSContactReader`, `JSContactNotice` and `UnreadableJSContact`: JSContact 1.0
  (RFC 9553) written and read, postal addresses as `phil/address` values, the properties the library does not map kept
  and written back, a notice for what is read but not kept; the reader strict and bounded in bytes, depth and entries,
  with a fuzz target.
- The documentation in `doc/`, one file per topic, indexed by the README; `doc/storage.md` says how to encrypt a stored
  card with `#[Encrypted]` and search it with `#[BlindIndexed]` of Symfony's KeyManagement component.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
