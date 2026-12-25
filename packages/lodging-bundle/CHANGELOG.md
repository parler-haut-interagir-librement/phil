# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/lodging-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

## 0.1.0-alpha - 2026-12-16

### Added

- `PhilLodgingBundle` and its configuration `phil_lodging`: the store, the connection and the table prefix, the
  inventory of rooms, the needs asked and the roommates allowed, the delay and the schedule of the purge, the export
  and the erasure of the privacy requests; a wrong value stops the build of the container.
- `Lodging` as a public service: an event opened with its last day, stays registered under the intake policy and
  withdrawn, a bed given by hand or taken back, a plan for the guests without a bed, the rooming list and the
  coordinator's list, the rooms of a block released, the purge of the ended events.
- `StayDates`, nights as dates without an hour, 1 to 60, and `Stay`: needs from the closed list `LodgingNeed`, up to
  10 roommates and 20 preferred rooms, no free text; `IntakePolicy` refuses a need not asked or roommates past the
  limit.
- `Room`, `Bed` and `BedKind`: each bed a resource of `phil/reservation`, a double bed shared only by guests who asked
  each other; `BedBoard` gives every reason a bed is refused, in `BedUnavailable`.
- `LodgingPlanner`, on `phil/assignment`: guests who asked each other in the same room, rooms that meet the needs, the
  preferred first, lower beds for the guests who cannot climb, each guest left out with a reason; the same seed gives
  the same plan.
- `RoomBlock`: the rooms of a hotel block nobody sleeps in go back from its release date, and the plan leaves them out.
- `RoomingList`: a reduced list — room, bed, guest, nights — for hosts and the hotel, and a list with the needs each
  room must meet for the coordinator, never their reason nor who asked for whom.
- The purge of every stay and bed a set number of days after the event: the message `PurgeEndedEvents` and its
  handler, the schedule `phil_lodging` of symfony/scheduler, the command `phil:lodging:purge`.
- `DbalLodgingStore`, `LodgingTables` and `LodgingSchemaListener`: three Doctrine DBAL tables under a prefix, dates
  without an hour, identifiers compared byte by byte on MySQL and MariaDB, a save that survives a concurrent insert,
  rows the bundle did not write refused with `StoredLodgingUnreadable`; the tables added to the schema the ORM
  generates. `InMemoryLodgingStore` and `InMemoryRoomInventory` for tests.
- `LodgingPrivacy`, with phil/privacy-bundle and the Doctrine store: the module `lodging` exports a guest's stays and
  beds, never who asked for them, and its erasure, idempotent, deletes them in every event.
- The contract of a store, `tests/Contract/LodgingStoreTestCase.php`, run on memory, SQLite, MySQL 8.4 and
  PostgreSQL 17.
- The documentation in `doc/`: installation, configuration, stays, beds, privacy, extension points, testing and
  reference.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/packages/phil_lodging.yaml`, its inventory and
  needs commented.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
