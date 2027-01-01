# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/equipment-rental` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2027-01-01

### Added

- `Equipment`: items of the stockroom that replace one another, counted as a quantity or followed one by one, with its
  preparation, its turnaround, its pieces set aside, its deposit and its late fee. `Kit`: equipments rented together.
  `EquipmentCatalog` keeps each piece offered once, and changes an equipment under its lock.
- `RentalAvailability`: the pieces free for a span, the next span with the quantity asked for, the kits free, the
  occupations with the rental told apart from its preparation and its turnaround, a calendar day by day, and whether
  the pieces already out may stay longer: until another rental waits for them.
- `RentalDesk`: rentals of several equipments held, booked, confirmed, moved, extended and cancelled, all the equipments
  or none; holds that expire; old rentals forgotten.
- `Accessory`: equipments booked with a resource reserved elsewhere, required or chosen, which follow its reservation.
- `RentalCounter`: what to prepare and where to find it, the handover, the returns in part or whole, the state of each
  piece with a note and photos, the breakages kept in, the losses written off, the overdue rentals. Pieces still in
  their turnaround leave last, and only once someone accepts it: `turnaroundPending()` lists them, with when they are
  ready. A count sent twice is refused when it says what it had seen.
- `RentalDeposits` and the `DepositHolder` port: a deposit held, then charged for the late fee and the damages.
- `RentalShop`: the hours of the counter, the rules, the hold time and the days billed. `DayCount`: they
  are counted as days of the calendar, by default, or as periods of 24 hours started.
- The ports `Equipments`, `Kits`, `Accessories` and `Rentals`, with their adapters in memory, and eight events.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
