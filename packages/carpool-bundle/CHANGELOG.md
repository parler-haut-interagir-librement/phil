# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/carpool-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.

## 0.2.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).
On PostgreSQL, there is nothing to run.

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/carpool.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.
- The erasure of a member's data also deletes a request that its driver declines while the erasure runs: it stayed, with
  the member's identifier, in a report that said it was deleted.

### Security

- On MySQL and MariaDB, the events `Fall` and `fall` are two: saving the second failed, and its rides, requests and
  waiting list were read from the first; these columns set no collation, so that they folded case and accents.
  `BinaryKeysListener` gives them `utf8mb4_bin`.
- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

### Changed

- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.

## 0.1.0-alpha - 2026-12-26

### Added

- `CarpoolEvents`: the events that have a carpool, and the purge of everything they hold some days after they end.
- `Rides`: a driver offers a ride to the event, from it, or both at once, changes it and cancels it; the team of the
  event removes one.
- `Seats`: a passenger asks for seats, in both directions at once when they want; the driver accepts, declines or takes
  the seats back, and may undo a refusal. A person has seats in one ride at most in each direction.
- `CostSharing`: a ride costs its kilometres at a configurable rate, divided among everyone in the car, the driver
  included; no seat asks for more.
- `WaitingList`: the members without a ride who chose to be on it; the team of the event proposes places, the person
  confirms, then the driver accepts. Being accepted takes them off the list. A driver reads how many people wait, never who.
- `CarpoolBoard`: what each reader sees — the neighbourhood for everyone, the meeting point for the passengers accepted
  only —, with a search by area and seats.
- `AreaLocator`: an area found by a geocoder of `phil/geo`, its coordinates kept to about a kilometre.
- The members who blocked each other kept apart with `phil/user-blocks-bundle`, links to write to a member with
  `phil/conversation-bundle`, notifications with `phil/notifications-bundle`.
- `CarpoolPrivacy`: export and erasure with `phil/privacy-bundle`.
- The purge by the command `phil:carpool:purge`, by the message `PurgeEndedEvents` or on the schedule `phil_carpool`.
- The Flex recipe `recipe/0.1`: the bundle registered, its configuration with the daily purge, its routes under `/carpool`.
- Pages that work without JavaScript, in English and French, and their routes in `config/routes.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
