# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/library-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

### Added

- A copy that changed hands while the desk's form was open is no longer taken back from its new member: the page says “The
  loan has changed. Check the copy.” and keeps what was typed. `Loans::giveBack()` takes the moment the return was begun
  as `$seenAt`, and refuses a later loan with the reason `changed`.

### Fixed

- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

## 0.3.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.2](doc/installation.md#upgrading-from-02).
On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, `ann` no longer reads the loans of `Ann`, their limits no longer count each other's loans, and
  forgetting one no longer forgets the other: the member of a loan set no collation, so that it folded case.
  `BinaryKeysListener` gives it `utf8mb4_bin`.

### Changed

- The desk and `Catalogue::copyByBarcode()` find the copy that carries exactly the barcode, then the one that carries it
  in capitals, the same on every database: MySQL and MariaDB folded the case and the accents, PostgreSQL and SQLite did
  not. `BinaryKeysListener` gives the barcode and the stockroom item of a copy `utf8mb4_bin`, and two barcodes may now
  differ by their case.
- A loan moves the stockroom item named exactly by the copy, else in capitals, and throws `UnknownStock` otherwise.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

## 0.2.0-alpha - 2026-12-22

### Changed

- **Break.** The page of a title reads the loans of all its copies in one query: it made one per copy.
  `Loans::holding()` and the port `LoanRepository` take several copies.
- A test holds the catalogue and the page of a title to their number of queries, so that no query is added for each
  row. The development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Fixed

- A reminder of a loan is sent as many minutes ahead as set around a change of time, when the clock runs in a timezone
  that has one: it was an hour off.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.7-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- Requires `symfony/ux-twig-component` 3.9.1: the security release of Symfony UX of 2026-12-16 pairs it with the patched
  `symfony/ux-live-component`, which requires it, and earlier versions are no longer accepted.
  `symfony/ux-twig-component` has no advisory of its own; the advisories of `symfony/ux-live-component` it goes with:
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`.

## 0.1.6-alpha - 2026-12-16

### Security

- Requires `symfony/form`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core`,
  `symfony/serializer` and `symfony/validator` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories
  on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and
  `CVE-2026-149616`; `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`; `symfony/serializer` `CVE-2026-149609` (high), `CVE-2026-149611` (high), `CVE-2026-149613` (high),
  `CVE-2026-149614` (high), `CVE-2026-151725` (high), `CVE-2026-149615` and `CVE-2026-149636`; `symfony/validator`
  `CVE-2026-151738` (high).

## 0.1.5-alpha - 2026-12-15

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

## 0.1.4-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.
- Refuses `easycorp/easyadmin-bundle` before 5.11 when it is installed, 5.11 escaping the formatted value of
  `ColorField` in its `title` attribute and bounding the page number of an index; the advisories fixed in 5.10.1 and
  5.10.2 (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay
  excluded.

## 0.1.3-alpha - 2026-12-08

### Changed

- The pages of a title take its identifier with `Requirement::UUID` of symfony/routing instead of their own
  expression: a title is now routed only under a UUID of version 1 or 3 to 8 with its RFC 9562 variant, in lowercase,
  as `Uuid::v7()` draws it; any other value of the same shape, the nil UUID among them, is a 404 of the router.

## 0.1.2-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.
- The catalogue reads `?page=` into `PageQuery` with `#[MapQueryString]` and `skip_invalid_attributes` instead of its
  own pattern: a value that is not a whole number still shows the first page, and a page above 1 000 now shows the 1
  000th instead of the first.

## 0.1.1-alpha - 2026-11-25

### Changed

- The development requirements accept `phil/privacy-bundle` 0.3, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, …), and of each development requirement (`doctrine/doctrine-bundle` 3.4,
  `easycorp/easyadmin-bundle` 5.10, `doctrine/persistence` 4.2).
- The development requirements take `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes
  GHSA-f7rw-7wx5-3c54: a link to a route, like the menu links of this bundle, passed its `routeParams` to the controller
  of that route as arguments.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.
- Conflicts with `easycorp/easyadmin-bundle` below 5.10.4, the release that fixes GHSA-f7rw-7wx5-3c54: an application
  cannot install this bundle next to a vulnerable EasyAdmin, which stays optional.

## 0.1.0-alpha - 2026-11-20

### Added

- `Title`, `Copy` and `Loan`, mapped to `phil_library_title`, `phil_library_copy` and `phil_library_loan`, moments in
  `datetime_utc_immutable` columns, each with a version; a copy's barcode unique, its condition (`CopyCondition`), its
  note and the `phil/stockroom` item it is; a loan's member a stable identifier, an e-mail address refused
  (`Member`), its states (`LoanStatus`), renewals, last reminder and notices; `InvalidLibraryData`.
- `Record`, the description of a title (`TitleKind`): name, ISBN checked by its check digit and kept as ISBN-13,
  creators, publisher, year, players, length of a play, youngest age, language and summary, each bounded.
- The `TitleRepository`, `CopyRepository` and `LoanRepository` ports and their Doctrine adapters: the ORM for one
  entity and the short lists, DBAL for the counts and the bulk changes of the history.
- `Catalogue`: titles added and described, copies added with unique barcodes, assessed and linked to a stockroom item.
- `Loans` on `phil/reservation`, each copy a resource of one unit: `lend()`, due at the end of its last day on the
  library's clock, `reserve()`, `checkOut()`, `renew()` from the due date, `giveBack()` with the copy's condition,
  `cancel()`, `lose()`, `isFree()`, `holding()`, `ofMember()` and `forgetHistory()`; the member's limit of open loans
  and the block of a copy overdue; each loan claiming its copy, so that two loans of one copy made at once are not both
  kept; `LoanRefused` with a stable reason and its parameters, `NotFound`; the events `CopyLent` and `CopyReturned`,
  with identifiers only; `LoanPolicy`.
- The `StockLink` port, `StockroomLink`, which moves a linked copy's `phil/stockroom` item out to the loan, back home
  or lost, the loan as its holder, and `NoStockLink`; with `phil/stockroom-bundle`, its stockroom taken by default and
  each movement run in its transactions, its item locked.
- The `LoanTransaction` port and `DbalLoanTransaction`: a loan that moves stock — lent, checked out, returned, lost —
  kept with its movement in one transaction when the stockroom's tables are on the library's connection.
- `TitleSearch` and `DbalTitleSearch`: words in the name or the creators, `%` and `_` taken literally, an ISBN in
  either form, a kind, a group of players, a length, an age, a language and the titles on the shelf now, paged, with
  the copies and those on the shelf counted (`SearchCriteria`, `SearchResult`, `TitleRow`).
- `Reminders` with the `ReminderSender` port: reminders before the due date, notices of a loan overdue every so many
  days up to a number, each sent once, no fine counted; `MessengerReminderSender` and the `SendLoanReminder` message,
  identifiers only.
- `phil:library:send-reminders` and `phil:library:forget-history`.
- `LoanHistoryPrivacy`, the `library` module of `phil/privacy-bundle`: a member's loans exported, and forgotten on
  erasure.
- The pages, drawn by the `Alert`, `Badge`, `Button`, `Card` and `Table` recipes of the PHIL UX kit: the catalogue
  searched by a form sent by GET and paged by links, without JavaScript; a title and where each copy is; the member's
  loans through the application's `MemberResolver`; the desk; the administration of titles and copies; the loans
  overdue; the staff pages behind a role, refused without security; `SearchType`, `LendType`, `ReturnType`,
  `TitleType` and `CopyType`; the texts in the `phil_library` domain and the messages of the constraints in
  `validators`, in English and French; `phil_library_kit()` and `phil_library_timezone()`.
- `LibraryAdmin`, the links of an EasyAdmin back office to the pages.
- The configuration `phil_library`: time zone, loans, reminders, history, batch, page size, member resolver,
  stockroom, roles, layout and kit subdirectory.
- The Flex recipe in `recipe/`, ready for the recipes repository.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
