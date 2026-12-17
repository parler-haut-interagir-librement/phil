# phil/ddd-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/ddd-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/ddd-bundle)

**The few types every bounded context shares: identifiers, domain events, errors, command and query buses.**

phil/ddd-bundle brings the DDD/CQRS core of [phil/ddd](https://github.com/parler-haut-interagir-librement/ddd) into a
Symfony application split into bounded contexts. phil/ddd, which the bundle requires, gives UUIDv7 aggregate
identifiers that the caller generates, a domain event interface, domain errors, the command and query bus ports, and
two attributes, `#[SharedContract]` and `#[IntegrationEvent]`, with the PHPStan rules that hold them. The bundle adds the
Messenger adapters of the two buses, the query bus optional and off by default, and two attributes,
`#[AsCommandHandler]` and `#[AsQueryHandler]`, that put a handler on the bus the configuration names. An optional Doctrine DBAL column type stores
identifiers in a native `uuid` column, or `BINARY(16)` where the platform has none; with DoctrineBundle, the bundle
registers one type per identifier class, and a column typed with an identifier class names no type. When the application has them,
a controller argument typed with an identifier class receives the route placeholder as that class, a 404 for any
other value, and the Serializer writes identifiers as their canonical string and builds them back. With MakerBundle, `make:ddd:*` commands write a new
context, identifier, command, query or domain event in that layout. The bundle does
not declare your Messenger buses, and it provides no aggregate base class, clock interface, event sourcing, business
value objects or public presentation of identifiers.

It is for developers who write a Symfony application as several contexts and want them to share a small, stable
vocabulary. The core stays deliberately tiny, because every addition is a dependency all contexts acquire at once,
and a breaking change costs every one of them a major version. Other phil/* bundles that need identifiers or domain
errors build on it, such as `phil/audit-bundle` and `phil/tenancy-bundle`. An application with a single context and
plain services has little use for it.

It is a Symfony bundle on phil/ddd, Messenger and the Uid component, with Doctrine DBAL as an option. The design is ports and
adapters: the domain and application layers see only `CommandBus` and `QueryBus`, and the Messenger classes sit
behind them in the infrastructure layer.

## Status

| Part | State |
|---|---|
| `Identifier`, `DomainEvent`, `DomainError`, `InvalidValue`, `Command`, `Query`, `CommandBus`, `QueryBus` | In phil/ddd |
| `#[AsCommandHandler]`, `#[AsQueryHandler]` | Implemented and tested |
| `MessengerCommandBus`, `MessengerQueryBus`, `PhilDddBundle` (configuration `phil_ddd`) | Implemented and tested |
| `IdentifierType` (DBAL, optional), one type per identifier class with DoctrineBundle | Implemented; unit-tested on five platforms, integration-tested on MySQL 8 and PostgreSQL |
| `IdentifierValueResolver` (controller arguments, optional), `IdentifierNormalizer` (Serializer, optional) | Implemented and tested |
| `make:ddd:context`, `make:ddd:identifier`, `make:ddd:command`, `make:ddd:query`, `make:ddd:event` (MakerBundle, optional) | Implemented and tested |
| `#[SharedContract]`, `#[IntegrationEvent]` and their PHPStan rules (`extension.neon`) | In phil/ddd |
| Dispatching domain events after the Doctrine flush, inside the transaction | Not started |
| Documented Messenger inbox configuration | Not started |

## Documentation

- [Installation](doc/installation.md): requirements, installing, registering the bundle, and the Messenger buses
  the application declares.
- [Configuration](doc/configuration.md): the `phil_ddd` keys with their defaults, the services and
  autoconfiguration rules the bundle registers, and the errors raised at build time.
- [Identifiers](doc/identifiers.md): `Identifier` and its UUIDv7 rules, why the caller generates it, and equality
  by class and value.
- [Domain events](doc/domain-events.md): the `DomainEvent` interface, its rules, and what is not implemented yet
  for dispatching events.
- [Domain errors](doc/errors.md): `DomainError` and `InvalidValue`, and how value objects validate themselves.
- [Command and query buses](doc/command-and-query-buses.md): commands, queries, handlers, why the attributes decide
  the bus, how failures come out, and messages on a transport.
- [Between contexts](doc/between-contexts.md): `#[SharedContract]` and `#[IntegrationEvent]`, the PHPStan rules
  of an integration event, the Deptrac layers that let only them cross, and the routing to the outbox.
- [Doctrine identifier type](doc/doctrine-identifier-type.md): `IdentifierType`, the column per platform, the
  conversions and their errors.
- [Identifiers in controllers and the Serializer](doc/identifiers-in-controllers-and-serializer.md): the controller
  argument resolver, its 404 and how an argument opts out; the normaliser, its string form and its errors.
- [Maker commands](doc/maker.md): the `make:ddd:*` commands, the layout and names they use — `Domain/Model`,
  `Domain/ValueObject`, `Domain/Repository` —, the Doctrine mapping in attributes on the models of the domain and the
  Deptrac and PHPArkitect rules that hold it, what each class holds, and an example session.
- [Out of scope](doc/out-of-scope.md): what the bundle deliberately leaves out, and what is not started yet.
- [Extension points](doc/extension-points.md): every class and interface the application extends or implements,
  with its contract and an example.
- [Testing](doc/testing.md): the bundle's unit and integration suites, their environment variables, and how an
  application tests its handlers and wiring.
- [Reference](doc/reference.md): the public API by layer, one line per type.
- [Upgrade](UPGRADE.md): what changes from one minor version to the next, and what to do.

## Quick start

```bash
composer require phil/ddd-bundle
```

```php
// config/bundles.php
Phil\DddBundle\PhilDddBundle::class => ['all' => true],
```

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        buses:
            command.bus:
                middleware: [validation, doctrine_transaction]
```

```php
final readonly class OrderId extends Identifier {}

final readonly class PlaceOrder implements Command
{
    public function __construct(public string $orderId) {}
}

#[AsCommandHandler]
final readonly class PlaceOrderHandler
{
    public function __invoke(PlaceOrder $command): void { /* … */ }
}

$orderId = OrderId::generate();
$commandBus->dispatch(new PlaceOrder($orderId->toString()));
```

## Requirements

PHP 8.5 or later; `phil/ddd` 0.1; `symfony/config`, `symfony/dependency-injection`, `symfony/messenger` and `symfony/uid` 8.2 or
later; `doctrine/dbal` 4.6 or later only for the identifier column type, and `doctrine/doctrine-bundle` 3.4 or later for its
registration; `symfony/http-kernel` and
`symfony/serializer` 8.2 or later only for the controller argument resolver and the normaliser of identifiers;
`symfony/maker-bundle` 1.68 or later only for the `make:ddd:*` commands.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
