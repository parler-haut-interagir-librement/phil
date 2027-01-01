# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/profiles-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.0-alpha.

### Security

- An erasure that fails halfway leaves the profile whole instead of keeping the former names alone: the next one removes
  everything and dispatches `ProfileErased`.

### Changed

- **Break.** The pronouns, the bio, the links and the fields of a new profile start at `only_me` instead of `members`,
  the default of `default_audience` too, and a change without an audience keeps the one the part has. The profiles
  already there do not change. See [Upgrading from 0.4](doc/installation.md#upgrading-from-04).

### Fixed

- A field emptied then filled again keeps the audience its member chose, instead of taking the default one. The emptied
  field stays in its table, without its value, and `export()` gives it.
- The directory finds a value whose accents are written as separate characters, and sorts names so written with the
  others. See [Upgrading from 0.4](doc/installation.md#upgrading-from-04) for the rows already kept.
- A name or a value that grows in lowercase or once composed no longer overflows its key, which PostgreSQL and MySQL
  refused.

## 0.4.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; it stops if two of them differ by final spaces only. See
[Upgrading from 0.3](doc/installation.md#upgrading-from-03). On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, `ann` no longer reads, changes, exports nor erases the profile, the fields and the former names
  of `Ann`: these columns set no collation, so that they folded case and accents. `BinaryKeysListener` gives them
  `utf8mb4_bin`.
- What is of a member is never read nor removed under an identifier that differs by final spaces only, which
  `utf8mb4_bin` ignores: creating the profile of the second of the two throws the `UniqueConstraintViolationException`
  of Doctrine.

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/profiles.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.

## 0.3.0-alpha - 2026-12-26

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.4.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- The `rel="me"` links of a page whose tree would take too much memory or time are not read, as `HtmlGuard` of
  `phil/safe-http` 0.6.0-alpha, now required, tells before the page is parsed: such a page does not link back. A page of
  9 KiB, 250 formatting elements left open before 1,700 paragraphs, took 180 MiB and killed the process that verified
  the links of a member, which no `catch` sees; nested elements or attributes held it for minutes.

### Added

- `ProfilesPrivacy`: with `phil/privacy-bundle` 0.6.4 or later, a member's profile, fields and former names are part of
  their access and erasure requests, which left them out until the application wrote its own exporter and eraser.
- `Profiles::export()` gives a member's profile, fields and former names, whatever their audience.

### Fixed

- `Profiles::erase()` removes the fields and the former names left without a profile by an erasure cut short: the next
  one stopped at the missing profile and kept them.

## 0.2.2-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.1-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.2.0-alpha - 2026-12-16

### Changed

- `ProfileRepositoryInterface::markVerified()`: marks verified the links of the profile as it is stored now, read and
  written in one atomic step, and returns it, or null when it is gone; a repository of the application implements it.
  `LinkVerifier` writes its marks through it, no longer through `save()`.
- Requires `doctrine/dbal` 4.6 directly, for the lock mode of that read; `doctrine/orm` already brought it.
- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- A link verification no longer brings back a link removed during its fetches. `LinkVerifier` read the profile again
  after the fetches, but Doctrine answered from its identity map, with the links as they were before, and the save
  wrote them back: a public link the member had just removed came back on their page. The Doctrine repository now
  reads the row again under a write lock, in the transaction that writes the marks.
- A redirection no longer lends its proof to the link given. `HttpLinkChecker` followed up to three redirections, then
  credited the address the member gave with the `rel="me"` links of the page it ended on, wherever that was, and
  resolved its relative links against the address given. A page served from another origin than the link's — host,
  port or scheme — now links back to nothing; only an upgrade from `http` to `https` on the same host is followed. Its
  relative links are resolved against the address it was served from.
- Requires `symfony/http-client` and `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-client`
  `CVE-2026-151740` (high), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`,
  `CVE-2026-149652`, `CVE-2026-151737`, `CVE-2026-151741` and `CVE-2026-149626`; `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`.

## 0.1.1-alpha - 2026-12-08

### Added

- The Twig templates `@PhilProfiles/profile.html.twig` and `directory.html.twig`, with a layout of their own and
  their English and French messages in the `phil_profiles` domain: only verified links are marked `rel="me"`, the owner
  sees who each field shows to, field labels come from the application's `phil_profiles_fields` domain, and the
  schema.org `Person` is encoded so that no member's text closes its script element.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-02

### Added

- A profile per member: the name they go by, pronouns in a part of their own, a plain-text bio and up to ten links,
  each part with its audience — `public`, `members` or `only_me` — and the page with its own; a part is shown when
  both admit the viewer.
- Fields the application declares in `fields`: a line, a text, a web address read by `phil/url` or a choice, each
  with its bound, whether the directory filters on it and the audience a value gets by default; fifty at most.
- `ProfilePages::view()`: the page as a viewer sees it — a visitor, a member, its owner or a moderator, who opens any
  page but never reads a part kept to its owner.
- A profile kept from a viewer beyond its audience through `ProfileAccessInterface`: by the blocks of
  `phil/user-blocks` with `user_blocks`, or by the application's own rule.
- `ProfilePages::directory()`: the profiles their members list, by name, filtered on up to five filterable fields
  compared without case, only through values the viewer sees.
- `ProfilePages::personJsonLd()`: the schema.org `Person` of a public page, with its public bio and its public links
  found to link back.
- Link verification by `rel="me"` with `LinkVerifier`, enabled by `link_verification`: the linked page is fetched
  through Symfony's HTTP client kept off private networks, read up to 512 KiB, its HTML parsed as a browser does; a
  link no longer linking back loses its mark. The reader of `rel="me"` links has a fuzz target.
- The names a member went by, kept on each rename up to `name_history` and read by a moderator only.
- `Profiles::erase()`: the profile, its fields and its history of names removed.
- Doctrine and memory stores, with the Doctrine attribute mapping added to the ORM: `phil_profiles_profile`,
  `phil_profiles_field` and `phil_profiles_name_change`.
- PSR-14 events with identifiers only: `ProfileCreated`, `ProfileUpdated`, `DisplayNameChanged`, `ProfileErased`.
- A benchmark of the page with fifty fields, a page of the directory among 2,000 profiles, and the reading of a page
  of 512 KiB.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
