# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/workshops-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

**When upgrading:** if the application registered an exporter or an eraser of its own under the module name `workshops`,
remove it: phil/privacy-bundle refuses two modules of one name.

### Security

- With `phil/privacy-bundle` 0.6.4 or later, a participant's registrations are part of their access and erasure
  requests; they were missing from both, and an erasure reported done left their identifier in the table. The erasure
  cancels the registrations to the sessions to come, whose seats are free again, and replaces the participant by a
  random pseudonym on the others. See [Personal data](doc/registrations.md#personal-data).

### Added

- The port `ParticipantRegistrations`, which reads every registration of a participant.

### Changed

- The development requirements take `phil/waitlist-bundle` 0.4, its latest security release, and no earlier one.
- Refuses `phil/waitlist-bundle` before 0.4, its latest security release, when installed.

## 0.2.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).
On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, `ann` who registers after `Ann` has a registration of their own, and no longer reads nor cancels
  the one of `Ann`: the column of the participants set no collation, so that it folded case and accents.
  `BinaryKeysListener` gives it `utf8mb4_bin`.
- A registration is never given to a participant who differs by final spaces only, which `utf8mb4_bin` ignores.
- Refuses `phil/waitlist-bundle` before 0.3.0-alpha when installed, where MySQL gave a participant the entry of another;
  earlier versions are no longer accepted.

### Changed

- The development requirements take `phil/waitlist-bundle` 0.3, the minor version its main branch opens, and no
  earlier one.

## 0.1.0-alpha - 2026-11-27

### Added

- `Workshop`, `WorkshopSession` and `Registration`, mapped in Doctrine on their own, their moments in UTC and given
  back on the session's clock; every value bounded, a participant an identifier and never an e-mail address.
- `Workshops`: creates workshops; schedules, moves, resizes and cancels sessions; registers and cancels under the
  session's lock; counts seats with `SeatCount`. Registering twice gives back the same registration; a registration
  takes only the free seats nobody claims, and the capacity never goes below the seats taken and offered.
- The `SeatClaims` port: the free seats a waiting list claims, offered or asked for by those waiting.
- The optional integration of `phil/waitlist-bundle`, in `Integration\Waitlist`: one waiting list per session,
  `SessionWaitlists` to join it and to accept its offers into confirmed registrations, `WaitlistSeatClaims`, and the
  listener that balances the list when seats free up or an entry leaves and closes it when the session is cancelled.
- The refusals, `RefusalReason`, and the statuses in English and French through `RefusalMessages`.
- The events `RegistrationConfirmed`, `RegistrationCancelled`, `SessionResized`, `SessionRescheduled` and
  `SessionCancelled`, with identifiers only.
- The options `max_seats` and `waitlist`, and the Flex recipe.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
