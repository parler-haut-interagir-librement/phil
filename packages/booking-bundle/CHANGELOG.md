# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/booking-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Security

- Deletes the names, addresses and notes of a person's appointments when `phil/reservation-bundle`, from its 0.3.0-alpha,
  erases them as a holder. The two bundles run in no given order: erased first, the holder would have left appointments
  that no request finds by the identifier.

### Changed

- Requires `phil/reservation-bundle` 0.3, its latest security release; earlier versions are no longer accepted.
- The development requirements accept `phil/forms-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.
- The development requirements accept `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as
  0.8.

## 0.2.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; it stops if two of them differ by final spaces only. See
[Upgrading from 0.1](doc/installation.md#upgrading-from-01). On PostgreSQL, there is nothing to run.

### Changed

- The development requirements ask for `phil/commerce-bundle` 0.8, which tells apart, on MySQL and MariaDB, two orders
  whose numbers differ by case.

### Security

- On MySQL and MariaDB, `ann` no longer reads the packages of `Ann`, exporting or erasing one no longer takes the
  appointments of the other, nor those of `josé@example.org` for `jose@example.org`, and a package paid under the
  reference `pi_A` is sold even after `pi_a`: these columns set no collation, so that they folded case and accents.
  `BinaryKeysListener` gives them `utf8mb4_bin`.
- What is of a holder is never read nor removed under an identifier that differs by final spaces only, which
  `utf8mb4_bin` ignores; selling the second of two references that differ so throws the
  `UniqueConstraintViolationException` of Doctrine.
- Requires `phil/reservation-bundle` 0.2, and no longer accepts the versions before it, where, on MySQL and MariaDB, the
  reservations of `Ann` were found for the holder `ann`. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-stored-value-bundle` before 0.4: on MySQL and MariaDB, the store credit of `Ann` was spent by
  `ann`. Run its migration on MySQL and MariaDB.

## 0.1.0-alpha - 2026-12-26

### Added

- The booking page, `phil_booking.page`: the free starts week by week, the form, and the signed page of the appointment
  with its iCalendar file, its move and its cancellation with a reason, in English and French.
- The `<phil-booking>` element, which shows the page in the sites named by `embed_origins`.
- `Invitations`: private links with an expiry and a number of uses, and times proposed to one person.
- Deposits through the `AppointmentDeposits` port: the start is held until the deposit is paid.
- `SessionPackages`: sessions paid for in advance, on `phil/commerce-stored-value-bundle`.
- The questions of a type through `phil/forms-bundle`, the cancellations counted in `phil/analytics-bundle`, and the
  export and erasure of `phil/privacy-bundle`.
- The command `phil:booking:purge`, the events `AppointmentBooked` and `AppointmentCancelled`, and a limit of bookings
  per network.
- The `AwayPeriods` port: absences and holidays are neither listed nor booked.
- A start off the type's step is refused by `book()`, `hold()` and `reschedule()`.
- `AppointmentType` and `CancellationPolicy`: a type's resource, the lengths it offers, the step of the starts it
  lists (its length by default), its notice, its late and no-show fees and whether a booked appointment may be moved.
- `AppointmentTypes`: the types offered, read from `phil_booking.appointment_types`.
- `Appointments`: free starts, booking and holding for a length offered, moving before the notice, cancelling with
  the late fee past it, and no-shows with their fee, all through `Reservations` of `phil/reservation-bundle`.
- The `AppointmentCharges` port and `Charge`, with its idempotency key; a cancellation by the organiser and a hold are
  never charged.
- `RoomShortage` and `Shortage`: the rooms a plan of sessions needs, and the stretches when it has too few, with the
  sessions that meet them.
- `RoomOccupancy` and `RoomTime`: the time each room is taken, overlaps counted once, with each engagement's own
  length.
- `BookingException`, `InvalidDefinition` and `AppointmentRefused`.
- The configuration `charges` and `appointment_types`, with each type's `step`, and the services `Appointments` and
  `AppointmentTypes`.
- The fuzz target `booking-planning`.
- The Flex recipe `recipe/0.1`: the bundle registered, the booking page turned on without a type, its routes under
  `/booking`.
