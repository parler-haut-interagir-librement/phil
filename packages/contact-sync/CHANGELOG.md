# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/contact-sync` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `VCardReader::read()` takes the country of the numbers written without their country code, `read($vcard, 'CA')`. A
  number that is not in the plan of that country is kept as written, as before.

### Fixed

- `VCardReader` reads the second family name and the generation of RFC 9554, which `VCard` of `phil/contact` writes:
  such a name was refused, and lost its parts on the way back.
- A card written back keeps the group of its lines, `item1.EMAIL`: without it, the label a person gave to an email
  address or a phone number, `item1.X-ABLabel`, no longer named anything. `VCardReading::$groups` holds them: store it
  beside `kept`. A card already written back without its groups is not repaired by itself.
- A weak entity tag, `W/"…"`, is no longer sent in `If-Match`, which it can never satisfy: `save()` and `delete()` throw
  `WeakEntityTag` before any request, instead of a conflict without end. `RemoteCard::hasStrongEtag()` tells such a card,
  which is read but not written.

## 0.1.4-alpha - 2026-12-29

### Fixed

- A card of an organisation, `KIND:org`, was read as a person named after it, and written back to the server as
  `KIND:individual`. `FN`, else `ORG`, is now its `organization`; an `ORG` that differs from `FN`, and an `N`, are kept
  as written, with a notice. A card already imported as a person is not repaired by itself: read it again from the server.

## 0.1.3-alpha - 2026-12-26

### Security

- A pull gathered twenty pages of changes and every card a server answered with, asked for or not, without a bound over
  the whole: a hostile server could fill the memory. `CardDavClient` gains `maxCards`, 50 000 by default, and `maxBytes`,
  64 MiB by default. A page past them is left to the next pull, `complete` being false; a first page past them, or cards
  past them, throw `CardDavError`. A book whose cards hold more, large photos for example, needs a higher `maxBytes`
  (audit P-48).
- The document type of a CardDAV answer written in UTF-16 or UTF-32 is refused too: it escaped the check, which looks
  for `<!DOCTYPE` in the bytes, and an entity of 100 KB named 5,000 times gave 500 MB of text.

### Fixed

- A passing failure of one card in a CardDAV answer (a `503` in a `207`) was read as a removal by `pull()`, and as
  nothing by `changes()`, with the new token in both cases: the application deleted a contact that still existed, or
  missed its change for good. A removal is now a `404` or a `410` of the card. For any other failure `pull()`,
  `changes()`, `cards()` and `save()`, when it reads the other version of a conflict, throw `CardDavError` with the
  status of the card, and the token of before stays good. `pull()` also throws when the answer says nothing of a card it
  asked for. A call that used to succeed on such an answer now throws an exception it already documents.
- `changes()` reads a `410` as a removal, as it reads a `404`, and every path of a response that groups several.
- A card asked for as `%40` and answered as `@` is no longer both read and counted as removed.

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
