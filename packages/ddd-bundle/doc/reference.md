# Reference

Every public type of the bundle, by layer. All are implemented and tested unless the state says otherwise.

## `Phil\DddBundle\Domain`

Depends on `symfony/uid` only.

| Type | Kind | Role | State |
|---|---|---|---|
| `Identifier\Identifier` | `abstract readonly class`, `Stringable` | Base of aggregate identifiers: UUIDv7, `generate()`, `fromString()`, `equals()` by class and value, `toString()` | Implemented |
| `Event\DomainEvent` | interface | A past fact inside a context: `occurredAt()` | Implemented |
| `Exception\DomainError` | interface, extends `Throwable` | What the domain throws | Implemented |
| `Exception\InvalidValue` | `final class`, `InvalidArgumentException` and `DomainError` | A value object refused its construction: `because(string $reason)` | Implemented |
| `Attribute\SharedContract` | attribute, on a class-like | Marks an interface another context may call | Implemented |
| `Attribute\IntegrationEvent` | attribute, on a class-like | Marks a flat event another context listens to | Implemented |

## `Phil\DddBundle\Application`

| Type | Kind | Role | State |
|---|---|---|---|
| `Bus\Command` | marker interface | An intention to change state; returns nothing | Implemented |
| `Bus\Query` | marker interface, `@template TResult` | A question asked of the read model | Implemented |
| `Bus\CommandBus` | port | `dispatch(Command): void`, throws `DomainError` | Implemented |
| `Bus\QueryBus` | port | `ask(Query): mixed`, typed `TResult`; wired when `phil_ddd.query_bus` names a bus | Implemented |
| `Bus\CommandHandler` | autoconfiguration marker | Tags the handler on the command bus | Implemented |
| `Bus\QueryHandler` | autoconfiguration marker | Tags the handler on the query bus, when there is one | Implemented |
| `Maker\DddSkeleton` | `final readonly class` | Renders the files of the `make:ddd:*` commands from `templates/maker/`, without writing them; refuses a name that is not a PascalCase word | Implemented |
| `Maker\SkeletonFile` | `final readonly class` | One rendered file: its path, relative to the project, and its contents | Implemented |

## `Phil\DddBundle\Infrastructure`

| Type | Kind | Role | State |
|---|---|---|---|
| `Messenger\MessengerCommandBus` | `final readonly class`, `CommandBus` | Dispatches on the configured Messenger bus; unwraps the first `DomainError` | Implemented |
| `Messenger\MessengerQueryBus` | `final class`, `QueryBus` | Dispatches on the configured Messenger bus; returns the one handler's result; unwraps any handler failure | Implemented |
| `Doctrine\IdentifierType` | `final class`, DBAL `Type`, `@template T of Identifier` | Column type of the identifier class its constructor receives: native UUID or 16-byte binary | Implemented; optional, needs `doctrine/dbal` 4.6 or later |
| `Doctrine\IdentifierTypesPass` | `final class`, compiler pass | Registers one `IdentifierType` per class tagged `phil_ddd.identifier`, under the name of the class | Implemented; with DoctrineBundle 3.4 or later |
| `Doctrine\TypedColumnsPass` | `final readonly class`, compiler pass | Maps a property typed with a given class to its DBAL type, in the shared mapper `phil.doctrine.typed_field_mapper` | Implemented; with `doctrine/orm` |
| `HttpKernel\IdentifierValueResolver` | `final readonly class`, `ValueResolverInterface` | Turns the request attribute named like a controller argument into the identifier class it declares; 404 for any other value | Implemented; registered when `symfony/http-kernel` is installed |
| `Serializer\IdentifierNormalizer` | `final readonly class`, `NormalizerInterface`, `DenormalizerInterface` | An identifier as its canonical string, built back to the requested class; `NotNormalizableValueException` for any other value | Implemented; registered when `symfony/serializer` is installed |
| `PHPStan\IntegrationEventRule`, `PHPStan\SharedContractRule` | `final class`, PHPStan `Rule` | The shape of an `#[IntegrationEvent]`, and `#[SharedContract]` on interfaces only | Implemented; loaded by PHPStan through `extension.neon` |
| `Maker\MakeDddContext`, `Maker\MakeDddIdentifier`, `Maker\MakeDddCommand`, `Maker\MakeDddQuery`, `Maker\MakeDddEvent` | `final class`, MakerBundle `AbstractMaker` through `Maker\AbstractDddMaker` | The `make:ddd:*` commands: write what `DddSkeleton` renders, never over an existing file | Implemented; registered when `symfony/maker-bundle` is installed |

## The bundle

| Type | Kind | Role | State |
|---|---|---|---|
| `PhilDddBundle` | `final class`, `AbstractBundle` | Configuration alias `phil_ddd`; wires the command bus adapter, the query bus adapter when `query_bus` is set, their aliases, the marker autoconfiguration, the resolver and normaliser of identifiers, and the `make:ddd:*` commands, when their packages are installed | Implemented |

## Not in the code yet

| Part | State |
|---|---|
| Recording domain events on aggregates and dispatching them after the flush, inside the transaction | Not started |
| Documented Messenger inbox configuration for consumers of integration events | Not started |

See [configuration.md](configuration.md) for the services and tags, and [out-of-scope.md](out-of-scope.md) for
what the bundle will not contain.
