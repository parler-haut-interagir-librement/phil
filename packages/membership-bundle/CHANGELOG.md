# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/membership-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.

### Fixed

- `Memberships::recordUse()` refuses a use or a beneficiary named by more than 255 characters, before anything is
  counted. The database refused the row, or MySQL cut it outside its strict mode.

## 0.2.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).
On PostgreSQL, there is nothing to run.

### Changed

- `doctrine/dbal` moves from the development requirements to the requirements: the listener of the keys reads its
  platforms. The ORM already installs it.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

### Security

- On MySQL and MariaDB, `ann` is no longer in good standing with the membership of `Ann`, whose export no longer gives
  it, and a renewal or a cancellation for the order `a-1` no longer reaches the memberships of the order `A-1`: these
  columns set no collation, so that they folded case and accents. `BinaryKeysListener` gives them `utf8mb4_bin`.
- The memberships of a member or of a source are never found under an identifier that differs by final spaces only,
  which `utf8mb4_bin` ignores: attaching the second of two such members to a membership throws the
  `UniqueConstraintViolationException` of Doctrine.
- Requires `phil/commerce-subscription-bundle` 0.6, and no longer accepts the versions before it, where, on MySQL and
  MariaDB, the subscription of `Ann` was found for `ann`. Run its migration on MySQL and MariaDB.

### Fixed

- `phil:membership:remind-renewals` keeps who was reminded. Nothing wrote it, so that the same members were told again at
  every run, and those past `reminders.batch` never were. When a listener fails, the members told before it are kept, and
  the one it failed on is told by the next run.
- The command says "1 renewal reminder dispatched."
- `Memberships::releaseUse()` called twice for the same use before the application flushes gives it back once: the uses
  counted against the level's `uses` went one too low.

## 0.1.1-alpha - 2026-12-26

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Security

- Requires `phil/commerce-subscription-bundle` 0.5.0-alpha, its latest security release; earlier versions, which moved a
  gift of several periods to a higher tier for the price of one, are no longer accepted.

## 0.1.0-alpha - 2026-12-18

### Added

- Levels configured under `phil_membership.levels`: an anniversary, fixed or lifetime term, a grace period, a count of
  uses, parallel use, transfer, attached members, quotas, the products they open and the subscription offers that pay
  them; a wrong level fails when the container is built.
- Memberships: granted, renewed, extended from their source, cancelled; statuses computed from dates (pending, new,
  current, grace, expired, cancelled); the day the member first joined and the start of their unbroken run kept across
  renewals and sources.
- Several sources per member, side by side: the end of a subscription cancels the membership it paid only.
- Dues paid by phil/commerce-subscription-bundle: each paid period of an offer a level names grants or extends the
  membership; the end of the subscription cancels it.
- Attached members, and the organizations of phil/commerce-subscription-bundle read from them when `organizations` is
  set.
- Uses recorded and released, refused past the level's count, beyond the holder and attached members, or over the time
  of another use.
- Quotas with the level and membership they come from, and the products a level opens.
- The roster and the count of members in good standing at a date.
- Member cards: a random code, and the JSON address its QR code opens, route `phil_membership_card`.
- Renewal reminders, once per end, by the event `MembershipExpiring` and the command `phil:membership:remind-renewals`.
- Events `MembershipGranted`, `MembershipExtended`, `MembershipCancelled` and `MembershipExpiring`.
- Storage on the Doctrine ORM, mapped on the domain models; the memberships in an access request of phil/privacy-bundle.
- The fuzz target `membership-card-code`.
- The package skeleton, its documentation in `doc/`, and `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`,
  each with its French twin beside it.

### Changed

- Requires `phil/commerce-subscription-bundle` 0.4, the minor version released with it, and no earlier one.
