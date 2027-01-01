# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/convention-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

**When upgrading**: run the migration that `doctrine:migrations:diff` writes, which adds the table
`phil_convention_refunds`. See [From 0.2 to 0.3](UPGRADE.md#from-02-to-03).

### Fixed

- The same refund received twice withdrew another seat of the order, still paid: phil/commerce-bundle announces a refund
  again when it finishes one that was interrupted. The identifier of each refund handled is now kept, with its seats, in
  one transaction.

### Added

- `Programme::refund()`: withdraws, once per refund, the seats of an order it paid back. `SessionRefunds` calls it.
- `PublishedSessions`, the port that tells where the sessions are published of one that is cancelled. `Programme` takes
  it as its last argument, optional.

### Changed

- Accepts `phil/calendar-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- **Break.** `ProgrammeStore` gains `recordRefund()`, which a store of your own implements.
- `Programme::cancelSession()` keeps the event of a published session in the calendar, marked cancelled: the feeds give
  the same `UID` with `STATUS:CANCELLED` and a higher `SEQUENCE`, where the event stayed as if the session still ran.
  Call `ProgrammeCalendar::unpublish()` first to remove the event instead. See
  [The calendar](doc/programme.md#the-calendar).
- The development requirements accept `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as
  0.8.

## 0.2.1-alpha - 2026-12-29

### Security

- Refuses `phil/commerce-bundle` before 0.8: on MySQL and MariaDB, those versions took two orders whose numbers differ by
  case for one. Run its migration on MySQL and MariaDB.
- Requires `phil/calendar-bundle` 0.5.0-alpha: earlier versions, where MySQL let a member read and erase the calendar of
  another, are no longer accepted.

## 0.2.0-alpha - 2026-12-26

### Changed

- The development requirements accept `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Security

- **Break.** The sign-ups always run under locks: `lock_factory: null` is refused, and the container does not build
  without the service `lock.factory`, which was left out without a word. Two people could take the last seat, or one
  person two seats at the same time. Configure `framework.lock` with a store every server shares.

### Fixed

- A listener that throws no longer keeps the other events of the same change from being dispatched: when a paid session
  was cancelled, one failure hid the `PaidSeatReleased` of every seat after it, and the refunds owed with them.
  `Programme` dispatches every event, then throws the first failure.

## 0.1.1-alpha - 2026-12-22

### Security

- Requires `phil/calendar-bundle` 0.4.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-18

### Added

- `Programme`: rooms and their tables, at a venue of `phil/calendar-bundle` or none; slots; sessions in a slot and a
  room, at 1 to 500 tables of `minSeats` to `maxSeats` players, with a BCP 47 language; rooms and slots removed once
  no session uses them; sessions cancelled with their sign-ups.
- Sign-ups to play or to run a table: a player seated at the table asked for or at the one with the fewest players,
  else on the waiting list; a game master at the table asked for or the first without one; `withdraw()` gives the seat
  freed to the first waiting who can take it; `seats()` and `programmeOf()`.
- Conflicts found by `phil/reservation`: a room's tables booked by the sessions of overlapping slots, a person who
  holds one seat at a time; `ProgrammeConflict` and its `ConflictReason` name the sessions clashed with.
- `ProgrammeCalendar`: a session published as an event of `phil/calendar-bundle` — the times of its slot, its room and
  venue, its seats as the capacity, the configured tags —, updated, or unpublished; `draftOf()`.
- `Domain\Contract\ProgrammeStore`, with `DbalProgrammeStore` on four tables (`ProgrammeTables`, added to the schema
  the ORM generates by `ProgrammeSchemaListener`) and `InMemoryProgrammeStore`; every change in one transaction.
- Locks of `symfony/lock`, a requirement, given a `LockFactory`: scheduling under the room's then the slot's,
  removing a room under the room's, removing a slot under the slot's, a sign-up under the session's then the
  person's, a withdrawal under the session's then that of whoever it seats, a cancellation under the session's; held
  until the transaction is committed, so that two sign-ups at once never both take the last seat, and no session is
  scheduled in a slot removed at the same time.
- Paid sessions: a session's `Fee`, a player's seat signed up through the order that paid it, `paidBy()`; with
  `phil/commerce-bundle` registered, `SessionSellables` (type `convention_session`, nothing sold once the tables are
  full), `SessionPurchases` at `OrderPurchased` and `SessionRefunds` at `OrderRefunded`.
- Events told to a PSR-14 dispatcher once the change is committed: `PaidSeatReleased` when a paid seat is withdrawn or
  its session cancelled, `GameMasterWithdrew` when a game master leaves a table, which stays open.
- `ProgrammeImport`: a programme from another platform merged without overwriting — rooms and slots matched or added,
  sessions known by their source, an `ImportReport` of what was created, unchanged, changed, missing, refused or
  skipped; `TabletopEventsReader` for the API of Tabletop.Events, with a fuzz target.
- `FrabExport`: the programme as a frab schedule, `schedule.xml` or its JSON form of the C3VOC schema; game masters
  named only through the application's `PublicNames`.
- The configuration `store`, `connection`, `clock`, `lock_factory`, `public_names`, `commerce` (`tax_category`) and
  `calendar` (`enabled`, `tags`).
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- The development requirements take `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.
