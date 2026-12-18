# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ddd` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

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
