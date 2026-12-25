# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ddd` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- `Identifier::fromString()` parses an accepted string once instead of twice, and takes half the time: a row read from a
  native UUID column, a route placeholder or an identifier of a request body costs that much less. What it accepts, what
  it refuses and its messages stay the same; a refusal takes about 1 µs more.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.1.0-alpha - 2026-12-18

The core of `phil/ddd-bundle` 0.4, without Symfony, so that a library which models a domain can require it.

### Added

- `Identifier`, the base of UUIDv7 aggregate identifiers the caller generates, in `Phil\Ddd\Identifier`.
- `DomainError` and `InvalidValue`, in `Phil\Ddd\Exception`, and `DomainEvent`, in `Phil\Ddd\Event`.
- `Command`, `Query`, `CommandBus` and `QueryBus`, in `Phil\Ddd\Bus`: the messages and the ports of the two buses.
- `#[SharedContract]` and `#[IntegrationEvent]`, in `Phil\Ddd\Attribute`, and the PHPStan extension `extension.neon`,
  declared for `phpstan/extension-installer`, with `IntegrationEventRule` and `SharedContractRule` in
  `Phil\Ddd\PHPStan`: an integration event is `final readonly`, flat, with an `eventId` and an `occurredAt`; a shared
  contract is an interface.
