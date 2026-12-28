# Reference

Every public type of the bundle, by layer. All are implemented and tested unless the state says otherwise.

## The types of phil/ddd

`Identifier`, `DomainEvent`, `DomainError`, `InvalidValue`, `#[SharedContract]`, `#[IntegrationEvent]`, `Command`,
`Query`, `CommandBus`, `QueryBus` and the PHPStan rules of the first two attributes live in `Phil\Ddd\`, in phil/ddd,
which the bundle requires: see its [reference](https://github.com/parler-haut-interagir-librement/ddd/blob/main/doc/reference.md).

## `Phil\DddBundle\Application`

| Type | Kind | Role | State |
|---|---|---|---|
| `Attribute\AsCommandHandler` | attribute, on a class or a method, repeatable | Tags the handler on the command bus; `handles`, `method`, `priority`, `fromTransport` | Implemented |
| `Attribute\AsQueryHandler` | attribute, on a class or a method, repeatable | Tags the handler on the query bus, when there is one; the same options | Implemented |
| `Maker\DddSkeleton` | `final readonly class` | Renders the files of the `make:ddd:*` commands from `templates/maker/`, without writing them; refuses a name that is not a PascalCase word | Implemented |
| `Maker\SkeletonFile` | `final readonly class` | One rendered file: its path, relative to the project, and its contents | Implemented |

## `Phil\DddBundle\Infrastructure`

| Type | Kind | Role | State |
|---|---|---|---|
| `Messenger\MessengerCommandBus` | `final readonly class`, `CommandBus` | Dispatches on the configured Messenger bus; unwraps the first `DomainError` | Implemented |
| `Messenger\HandlerAutoconfiguration` | `final readonly class`, invokable | Turns `#[AsCommandHandler]` or `#[AsQueryHandler]` into the `messenger.message_handler` tag of its bus; refuses a class that also carries `#[AsMessageHandler]` | Implemented |
| `Messenger\MessengerQueryBus` | `final class`, `QueryBus` | Dispatches on the configured Messenger bus; returns the one handler's result; unwraps any handler failure | Implemented |
| `Doctrine\IdentifierType` | `final class`, DBAL `Type`, `@template T of Identifier` | Column type of the identifier class its constructor receives: native UUID or 16-byte binary | Implemented; optional, needs `doctrine/dbal` 4.6 or later |
| `Doctrine\IdentifierTypesPass` | `final class`, compiler pass | Registers one `IdentifierType` per class tagged `phil_ddd.identifier`, under the name of the class | Implemented; with DoctrineBundle 3.4 or later |
| `Doctrine\TypedColumnsPass` | `final readonly class`, compiler pass | Maps a property typed with a given class to its DBAL type, in the shared mapper `phil.doctrine.typed_field_mapper` | Implemented; with `doctrine/orm` |
| `HttpKernel\IdentifierValueResolver` | `final readonly class`, `ValueResolverInterface` | Turns the request attribute named like a controller argument into the identifier class it declares; 404 for any other value | Implemented; registered when `symfony/http-kernel` is installed |
| `Serializer\IdentifierNormalizer` | `final readonly class`, `NormalizerInterface`, `DenormalizerInterface` | An identifier as its canonical string, built back to the requested class; `NotNormalizableValueException` for any other value | Implemented; registered when `symfony/serializer` is installed |
| `Maker\MakeDddContext`, `Maker\MakeDddIdentifier`, `Maker\MakeDddCommand`, `Maker\MakeDddQuery`, `Maker\MakeDddEvent` | `final class`, MakerBundle `AbstractMaker` through `Maker\AbstractDddMaker` | The `make:ddd:*` commands: write what `DddSkeleton` renders, never over an existing file | Implemented; registered when `symfony/maker-bundle` is installed |

## The bundle

| Type | Kind | Role | State |
|---|---|---|---|
| `PhilDddBundle` | `final class`, `AbstractBundle` | Configuration alias `phil_ddd`; wires the command bus adapter, the query bus adapter when `query_bus` is set, their aliases, the autoconfiguration of the handler attributes, the resolver and normaliser of identifiers, the translations, assets and templates folders of the contexts, and the `make:ddd:*` commands, when their packages are installed | Implemented |

## Not in the code yet

| Part | State |
|---|---|
| Recording domain events on aggregates and dispatching them after the flush, inside the transaction | Not started |
| Documented Messenger inbox configuration for consumers of integration events | Not started |

See [configuration.md](configuration.md) for the services and tags, and [out-of-scope.md](out-of-scope.md) for
what the bundle will not contain.
