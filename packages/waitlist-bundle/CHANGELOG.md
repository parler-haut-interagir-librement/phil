# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/waitlist-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

**When upgrading:** if the application registered an exporter or an eraser of its own under the module name `waitlist`,
remove it: phil/privacy-bundle refuses two modules of one name.

### Security

- With `phil/privacy-bundle` 0.6.4 or later, a participant's entries are part of their access and erasure requests; they
  were missing from both, and an erasure reported done left their identifier in the table and their place in line. The
  erasure takes the participant out of the lists, whose places are offered to the next, and deletes their entries. See
  [Personal data](doc/waitlists.md#personal-data).

### Added

- The port `ParticipantEntries`, which reads and deletes every entry of a participant.

### Changed

- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.

## 0.3.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.2](doc/installation.md#upgrading-from-02).
On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, `ann` is no longer given the entry of `Ann`, nor the list of the subject `S-1` for `s-1`: the
  participants and the subjects set no collation, so that they folded case. `BinaryKeysListener` gives them
  `utf8mb4_bin`.
- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

### Changed

- `doctrine/dbal` moves from the development requirements to the requirements: the listener of the keys reads its
  platforms. The ORM already installs it.
- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.

## 0.2.2-alpha - 2026-12-26

### Changed

- The development requirements take `phil/notifications-bundle` 0.8, the minor version released with it, and no earlier
  one.

### Security

- Refuses `phil/notifications-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

## 0.2.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/notifications-bundle` 0.7, the minor version published on 2026-12-16, and no
  earlier one.

### Fixed

- An offer lasts the time set around a change of time, when the clock runs in a timezone that has one: it was an hour
  off.

## 0.2.0-alpha - 2026-12-15

### Added

- `Waitlists::extend()` holds an offer until a later deadline, under the list's lock: the entry keeps its places, and
  the offer lapses only at the new deadline, never at the old one. An entry without an offer is refused with
  `RefusalReason::NoOffer`, an offer whose deadline has come with `RefusalReason::OfferExpired`, a deadline that is not
  later with `InvalidWaitlist`. The `OfferExtended` event follows, and the `notifications.extended` option names its
  notification type, null by default; each extension is its own notification.

### Changed

- The development requirements accept `phil/notifications-bundle` 0.5, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.

## 0.1.0-alpha - 2026-11-27

### Added

- `Waitlist` and `Entry`, mapped in Doctrine by attributes on their own, their moments in UTC; one list per subject, a
  kind and an identifier; every value bounded, a participant an identifier and never an e-mail address.
- `Waitlists`: opens a subject's list; joins under the list's lock, joining twice giving back the same entry; gives an
  entry's position with `Standing` and a list's places with `ListCount`; lists the entries by rank.
- Places released by the application and offered to the next entries, each holding its offer until a deadline from
  the list's offer window; places that fit nobody held until someone fits, or reclaimed.
- Offers accepted before their deadline, declined, given back by an entry that leaves, or lapsed by
  `Waitlists::lapseExpired()` and the `phil:waitlist:lapse` command, list by list; the places given back go to the
  next entries at once.
- The `OfferPolicy` port, `FirstInLine` by default and `FirstThatFits`; the policy's pick is checked.
- The draw mode: nothing offered before the draw, then the entries ranked by the SHA-256 of a published seed and their
  identifier, those who join afterwards behind them.
- The refusals, `WaitlistRefused` with its `RefusalReason`, and `NotFound`.
- The events `EntryJoined`, `PlaceOffered`, `OfferAccepted`, `OfferDeclined`, `OfferLapsed`, `EntryLeft` and
  `WaitlistDrawn`, with identifiers only.
- The notifications of the participants through phil/notifications-bundle, an optional integration: a type per event,
  sent only when declared to that bundle.
- The options `offer_window`, `max_places`, `policy`, `batch` and `notifications`, and the Flex recipe.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
