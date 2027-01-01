# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ownership-transfer-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Security

- An offer whose promised role is no longer allowed is refused, and the page says what to do. Requires
  `phil/ownership-transfer` 0.3.

## 0.2.0-alpha - 2026-12-26

### Added

- Accepting and forcing a transfer move the resource and record it in one transaction of `connection`, when the owner
  registry writes on it: see [Installation](doc/installation.md#the-owner-registry). A crash between the two writes left
  the resource moved and its offer still waiting.
- The field of the reason tells the administrator that the new owner reads it, and that it stays once a person's data is
  erased.

### Changed

- **Break.** Requires `phil/ownership-transfer` 0.2, whose forced transfer sends `OwnershipTransferred` before the event
  of the offer it ended.
- The notices of the pages are marked `data-slot="alert"`, without the class `isAlert`, which `phil/ux-css` 0.9 no longer
  has. They need `phil/ux-css` 0.8 or later: with an earlier one, they lose their look.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Fixed

- A forced transfer keeps the administrator and the reason when a listener of `TransferCancelled` fails.
- A reason of several lines is accepted: a browser sends CRLF, which was refused.
- The page of a resource shows its owner the form when the offer that waits is a former owner's: it showed a cancel
  button that answered 404.
- Expired offers no scheduled task ended yet no longer hide the valid ones on the page of the offers.

## 0.1.2-alpha - 2026-12-22

### Changed

- A test holds the page of the offers to its number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.1-alpha - 2026-12-18

### Changed

- The Flex recipe says to write the owner registry it names, without which the container does not build.

## 0.1.0-alpha - 2026-12-16

### Added

- `PhilOwnershipTransferBundle` and its configuration `phil_ownership_transfer`: the store and its connection, the
  owner registry, the policy or its administrators and kept roles, the lifetime of an offer, the member directory, the
  sudo mode, the pages and their layout, the schedule of the expiry, the privacy requests; a wrong value stops the
  build of the container, and so does an application without an owner registry.
- `OwnershipTransfers` of `phil/ownership-transfer` as a public service, on the configured store, the application's
  owner registry, the policy, the Symfony clock and the event dispatcher.
- `DbalOwnershipTransferStore`: the transfers in one Doctrine DBAL table, one pending offer per resource kept by a
  unique index even when two requests offer it at once (`TransferPending`), the insert in a savepoint, instants in UTC,
  identifiers compared byte by byte on MySQL and MariaDB, rows the bundle did not write refused with
  `StoredTransferUnreadable`.
- `OwnershipTransferTables` and `OwnershipTransferSchemaListener`: the table and its indexes described once and added to
  the schema the ORM generates for their connection.
- The pages, plain forms with a CSRF token: the member's offers, one offer to accept, decline or, for its author alone,
  cancel; the page of a resource for its owner, with the offer waiting, the offer form and the history; the form an
  administrator forces with, with a reason. The page of a resource, the offer and the forced transfer sit behind
  Symfony's sudo mode (`IS_AUTHENTICATED_RECENTLY` or `IS_AUTHENTICATED_VERY_RECENTLY`), whose refusal starts a
  re-authentication through the firewall; each refusal of the library comes back with its message and status.
- `MemberDirectoryInterface` and `TokenMemberDirectory`: the member signed in and the recipient an owner names.
- The templates in Twig and the messages in English and in French, in the domain `phil_ownership_transfer`.
- The expiry of the offers whose time ran out: the message `ExpireOffers`, carrying nothing, and its handler; the
  schedule `phil_ownership_transfer` of symfony/scheduler; the command `phil:ownership-transfer:expire`.
- `OwnershipTransferPrivacy`, with phil/privacy-bundle: the module `ownership_transfer` exports a member's transfers;
  its erasure, idempotent, cancels their offers and takes their name off the history.
- The Flex recipe `recipe/0.1`: the bundle registered, its configuration with the hourly expiry, its routes under
  `/transfers`.
- The functional suite: the table from the ORM's schema, an offer made and accepted through the forms, a forced
  transfer, a stale session sent to sign in again before an offer.
- The integration suite on MySQL 8.4 and PostgreSQL 17: instants, the unique index inside a transaction, identifiers
  apart by case and accent, the library's whole round.
- The documentation in `doc/`: installation, configuration, pages, storage, extension points, testing and reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
