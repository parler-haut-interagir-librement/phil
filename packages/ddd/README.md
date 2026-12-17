# phil/ddd

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/ddd/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/ddd)

**The few types every bounded context shares, without a framework: identifiers, domain events, domain errors, and
command and query bus contracts.**

phil/ddd is the vocabulary the contexts of an application split along domain-driven design have in common. It gives
UUIDv7 aggregate identifiers that the caller generates, a domain event interface, domain errors, the `Command` and
`Query` messages with the `CommandBus` and `QueryBus` ports that carry them, and two attributes, `#[SharedContract]`
and `#[IntegrationEvent]`, that mark what a context shares with the others. A PHPStan extension holds them: an
integration event stays flat and `final readonly`, a shared contract is an interface. It provides no bus, no container
integration, no aggregate base class, no clock and no event sourcing.

It is for libraries that model a domain and for applications written as several contexts. A library cannot require a
Symfony bundle; it requires phil/ddd, and the application that installs it brings the buses. In a Symfony application,
[phil/ddd-bundle](https://github.com/parler-haut-interagir-librement/ddd-bundle) adds the Messenger adapters of the two
ports, the attributes that put a handler on its bus, the Doctrine type of identifiers and the `make:ddd:*` commands.

It is a plain PHP library on the Uid component of Symfony; PHPStan is needed only to load its rules.

## Status

| Part | State |
|---|---|
| `Identifier`, `DomainEvent`, `DomainError`, `InvalidValue` | Implemented and tested |
| `Command`, `Query`, `CommandBus`, `QueryBus` | Implemented |
| `#[SharedContract]`, `#[IntegrationEvent]` and their PHPStan rules (`extension.neon`) | Implemented and tested |

## Documentation

- [Installation](doc/installation.md): requirements, installing, and loading the PHPStan extension.
- [Usage](doc/usage.md): identifiers, domain errors, domain events, commands and queries, and what a context shares.
- [Reference](doc/reference.md): the public API, one line per type, and the identifiers of the PHPStan errors.
- [Extension points](doc/extension-points.md): what a project extends or implements, with its contract.
- [Testing](doc/testing.md): the suites of the library and how a project tests its own types.

## Quick start

```bash
composer require phil/ddd
```

```php
use Phil\Ddd\Bus\Command;
use Phil\Ddd\Bus\CommandBus;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Ddd\Identifier\Identifier;

final readonly class OrderId extends Identifier {}

final readonly class PlaceOrder implements Command
{
    public function __construct(public string $orderId) {}
}

$orderId = OrderId::generate();
$commandBus->dispatch(new PlaceOrder($orderId->toString())); // a CommandBus, from phil/ddd-bundle or your own

OrderId::fromString('not-a-uuid'); // InvalidValue, a DomainError
```

## Requirements

PHP 8.5 or later and `symfony/uid` 8.2 or later; `phpstan/phpstan` 2.3 or later only to load the rules.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
