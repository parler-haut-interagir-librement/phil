# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/access-links` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

### Fixed

- A personal link carries its parameter once, even when the address of the page already had it.

## 0.3.0-alpha - 2026-12-26

### Added

- `Contract\ErasableInvitations`, implemented by both stores: the invitations of a recipient read or deleted, those
  answered by a record deleted, and the expired ones deleted a batch at a time, within the campaigns whose name starts
  with a prefix. `InvitationStore` keeps its methods, and the tables do not change.

### Fixed

- On MySQL and MariaDB, the same answer sent twice in the same second is recorded both times: the second one threw
  `InvitationClosed` although the answer was kept.

## 0.2.4-alpha - 2026-12-22

### Fixed

- A moment with a fraction of a second is rounded up to the next second around a change of time, when the clock runs in
  a timezone that has one: it was an hour off.

## 0.2.3-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.2.2-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- A link no longer opens up to a second before its `validFrom`: the DBAL store keeps whole seconds and cut the
  fraction off, so that a start at `10:00:00.5` opened at `10:00:00`. `invite()` now rounds a fractional `validFrom` up
  to its next second, and starts the default one at the second of now; `DbalInvitationStore` rounds the start of any
  invitation it is handed up as well. The closure and the expiry, rounded down, can only end early.

## 0.2.1-alpha - 2026-12-01

### Changed

- The development requirements ask for the latest minor of each dependency (`doctrine/dbal` 4.6).

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-11-18

Campaigns, recipients and the other identifiers of the DBAL store compare byte by
byte on MySQL and MariaDB. See [Upgrading from 0.1](doc/storage.md#upgrading-from-01).

### Changed

- On MySQL and MariaDB, `DbalInvitationStore::configureSchema()` gives `id`, `campaign` and `recipient` of the
  invitations and `hash` and `invitation_id` of the links the `utf8mb4` character set and the `utf8mb4_bin`
  collation, given the connection's platform. PostgreSQL and SQLite keep their default, which compares bytes already.

### Fixed

- A recipient was refused as already invited when a recipient of the same campaign differed from it only by case or
  accents, `Member-7` after `member-7`, under the default case-insensitive collation of MySQL and MariaDB; and
  `counts()` added up campaigns that differed only by case.

## 0.1.0-alpha - 2026-11-13

### Added

- `LinkToken`: tokens of 32 bytes from a `Random\Randomizer` in URL-safe Base64 without padding, and their strict
  reader.
- `TokenHasher`: the HMAC-SHA-256 of a token, `$hmac-sha256$v=1$` and 64 hexadecimal digits, under an ordered list of
  up to eight keys of 32 bytes or more: the first hashes, every key finds; `candidates()` and `matches()` with
  `hash_equals()`.
- `Invitation`: a recipient named by a stable identifier, never holding `@`, invited to a campaign, with its opening,
  closure and expiry, its answer of up to 4096 bytes, its first and last answer, its reminders and its revocation;
  `opensAt()` and `isEditableAt()`.
- `AccessLinks`: `invite()`, one invitation per recipient and campaign; `reissue()`, up to sixteen links per
  invitation; `open()` without side effect, giving an `InvitationAccess`; `respond()` until the closure; `revoke()`,
  `invitation()` and `counts()`, giving `CampaignCounts`; `dueReminders()` and `remind()`, which claims the reminder
  before issuing a fresh link to the application's `ReminderSender`.
- `IssuedLink`: the invitation, the token and the address, never serialized nor shown by `var_dump()`.
- `LinkFormat`: the invitation page's address with the token in a query parameter, on `phil/url`.
- `ReminderSchedule`: up to ten ISO 8601 delays after the invitation, none at the closure or after.
- `Contract\InvitationStore` and `Contract\ReminderSender`; `InMemoryInvitationStore`; `Dbal\DbalInvitationStore` on
  PostgreSQL, MySQL, MariaDB and SQLite: its schema, a recipient unique per campaign, links counted in one conditional
  `UPDATE`, answers and reminder claims in one conditional `UPDATE` each, tested on MySQL 8.4 and PostgreSQL 17.
- `Messenger\ReminderDispatcher`, `Messenger\SendInvitationReminder`, a message that carries the invitation's
  identifier only, and `Messenger\SendInvitationReminderHandler`.
- Exceptions under `AccessLinksException`: `InvalidConfiguration`, `InvalidToken`, `LinkNotUsable`,
  `InvitationClosed`, `AlreadyInvited`, `UnknownInvitation`.
- The fuzz target `link-token`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
