# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/reservation-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

**When upgrading:** if the application registered an exporter or an eraser of its own under the module name
`reservations`, remove it: phil/privacy-bundle refuses two modules of one name.

### Security

- With `phil/privacy-bundle` 0.6.4 or later, the reservations of a holder are part of their access and erasure requests;
  they were missing from both, and an erasure reported done left the holder's identifier on each reservation. The
  erasure takes the holder off; the reservations stay, and keep their units. See [Personal
  data](doc/reservations.md#personal-data).
- Refuses `phil/booking-bundle` before 0.2.1-alpha when installed: it finds the appointments of a person by the holder
  of their reservations, and would no longer find those whose holder was erased first.

### Added

- The port `ResourceHours`: a service aliased to it gives the hours a resource really has — less its absences, its
  holidays —, and `Reservations` decides `check()`, `hold()`, `book()`, `reschedule()`, an expired hold and `slots()` by
  them, under the resource's lock for each request that takes units. Without one, nothing changes.
- `BookableResource::bookable()` takes the hours to decide by, in place of its own.
- The event `HolderErasing`, dispatched before the holder is taken off, for what the application keeps beside a
  reservation.
- The port `HolderReservations`, which reads every reservation of a holder.

### Changed

- The development requirements accept `phil/calendar-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.

## 0.2.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).
On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, a query of the application for the reservations of the holder `ann` no longer finds, exports or
  erases those of `Ann`: `holder` set no collation, so that it folded case and accents. `BinaryKeysListener` gives it
  `utf8mb4_bin`.
- Refuses `phil/calendar-bundle` before 0.5.0-alpha when installed, where MySQL let a member read and erase the calendar
  of another; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-22

### Changed

- The development requirements take `phil/calendar-bundle` 0.4, the minor version its main branch opens, and no earlier
  one.

### Fixed

- A hold and the reach of the reminders last the time set around a change of time, when the clock runs in a timezone
  that has one: it was an hour off.

## 0.1.1-alpha - 2026-12-16

### Changed

- The development requirements accept `phil/calendar-bundle` 0.2 and `phil/recurrence-bundle` 0.2, the minor versions of
  their main branches and no earlier one, so that the package installs on its own beside those bundles.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `symfony/polyfill-php86`
  1.43, `symfony/translation-contracts` 3.8), and of each development requirement (`doctrine/doctrine-bundle` 3.4,
  `doctrine/persistence` 4.2, `symfony/event-dispatcher-contracts` 3.8).
- The development requirements take `phil/calendar-bundle` 0.3, the minor version published on 2026-12-15, and no
  earlier one.

### Security

- Requires `symfony/form` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`.

## 0.1.0-alpha - 2026-11-20

### Added

- `BookableResource`, mapped to `phil_reservation_resource`: name, capacity, time zone, buffers that add up between
  neighbours, rules, weekly hours and days closed, reminders, hold time and activity, each value checked by
  `phil/reservation`'s own types; `bookable()` and `reminderSchedule()` give the library's objects. A room, a table or
  a person is one.
- `Reservation`, mapped to `phil_reservation`: span and creation in `datetime_utc_immutable` columns, read on the
  resource's clock, quantity, holder identifier — an e-mail address refused —, `ReservationStatus` (held, confirmed,
  cancelled, expired), hold expiry, last reminder sent and version; `InvalidReservation`.
- The `ResourceRepository` and `ReservationRepository` ports and their Doctrine adapters, sorting by PHP's
  `SortDirection` and comparing moments in UTC; `exclusively()` runs a request in a transaction that first updates the
  resource's row, and leaves the entity manager open on a refusal.
- `Reservations`: `check()`, `hold()`, `book()`, `confirm()` (an expired hold checked again, its notice counted from
  when it was made), `reschedule()`, `cancel()`, `slots()` and `expireHolds()`; `ReservationRefused` with its
  decision and `NotFound`; the events `ReservationHeld`, `ReservationConfirmed`, `ReservationRescheduled`,
  `ReservationCancelled` and `ReservationExpired`, carrying identifiers only, through a PSR-14 dispatcher.
- `Reminders` with the `ReminderSender` port, a reminder recorded before it is sent; `MessengerReminderSender` and
  the `SendReservationReminder` message.
- `ReservationType` over `ReservationDraft`, whose reasons become errors of the form, and `ViolationMessages`, with
  the messages of the `phil_reservation` domain in English and French.
- `phil:reservation:expire-holds` and `phil:reservation:send-reminders`.
- `ReservationItems`, the confirmed reservations in `phil/calendar-bundle`'s views, titled and tagged with their
  resource.
- The configuration `phil_reservation`: `batch` and `calendar`.
- The integration suite on MySQL 8.4 and PostgreSQL 17: mapping, queries, version, cascade, buffers of neighbours, and
  requests in separate processes racing for the last unit.
- The Flex recipe in `recipe/0.1`: the bundle registered, its defaults needing no configuration file.
- The documentation in `doc/`, one file per topic, indexed by the README, with the lock on each database, an optional
  PostgreSQL exclusion constraint, and the uses built on the bundle.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
