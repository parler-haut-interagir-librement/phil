# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/contact-sync` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.2-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `phil/contact` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-11

### Added

- `CardDavClient`, a CardDAV client on Symfony's HTTP client contracts: `changes()` reads what changed in a book since
  a `SyncToken` (RFC 6578), truncated answers included; `cards()` reads cards by their paths, 50 at a time;
  `pull()` does both, page after page up to `maxPages`; `InvalidSyncToken` when the server forgot the token.
- Writing and deleting by entity tag: `save()` writes over the version the application knew (`If-Match`) or only a
  new card (`If-None-Match: *`), and gives `Saved`, its entity tag null when the server answered without one, or a
  `Conflict` with both versions for review; `delete()` gives `Deleted`, `AlreadyGone` or `Conflict`.
- `AddressBook` and `Credentials`: HTTPS addresses only, no redirect, every path the server answers with kept in the
  book, secrets never shown; a new card named after its `UID`.
- `VCardReader` and `VCardReading`: vCard 3.0 and 4.0 read into a `ContactCard` of `phil/contact` — `FN`, `N`,
  `ORG`, `TITLE`, `EMAIL`, `TEL` — every other line kept as written, a value's colons and a birthday without a year
  included, notices for what is read without being kept, and `toVCard()` to write the card back with its kept lines.
- Bounds: 16 MiB per answer read chunk by chunk, 10 and 60 seconds, 1 MiB and 5 000 lines per vCard; answers that
  declare a DTD are refused before they are parsed.
- The fuzz targets `contact-sync-vcard` and `contact-sync-answers`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
