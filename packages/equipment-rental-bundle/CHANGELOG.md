# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/equipment-rental-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2027-01-01

### Added

- The equipment, the kits, the accessories and the rentals of `phil/equipment-rental` in nine tables, on the connection
  of `phil/stockroom-bundle`. A rental locks its equipment and its items, so that the last piece leaves once; a
  deadlock comes up as Doctrine's `RetryableException`, and the pages ask to try again.
- The pages of a counter: what to prepare, what is late, what to settle; a new rental with the next free time when the
  one asked for is taken; the handover, with a warning and a box to tick when a turnaround is not finished; the return,
  piece by piece, with a note, counted once when the form is sent twice; the deposit and the settlement; a calendar by
  equipment; the equipment and the kits. They are drawn with recipes of `phil/ux-kit-bundle`.
- The page of a person's own rentals, to read only.
- Deposits held by a payment provider, or written down by hand.
- The accessories of a room of `phil/reservation-bundle`, held, confirmed, moved and cancelled with it.
- The export and the erasure of `phil/privacy-bundle`, and the retention of the rentals.
- The commands `phil:equipment-rental:schema`, `phil:equipment-rental:expire-holds` and `phil:equipment-rental:forget`.
- The events `PhotosForgotten` and `AccessoriesMissing`.
- A Flex recipe, and the documentation in English and in French.
