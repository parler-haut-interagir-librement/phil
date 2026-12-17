# Reference

Every public type of the library. All are implemented and tested unless the state says otherwise.

## `Phil\Ddd`

Depends on `symfony/uid` only.

| Type | Kind | Role | State |
|---|---|---|---|
| `Identifier\Identifier` | `abstract readonly class`, `Stringable` | Base of aggregate identifiers: UUIDv7, `generate()`, `fromString()`, `fromUuid()`, `equals()` by class and value, `toString()` | Implemented |
| `Event\DomainEvent` | interface | A past fact inside a context: `occurredAt()` | Implemented |
| `Exception\DomainError` | interface, extends `Throwable` | What the domain throws | Implemented |
| `Exception\InvalidValue` | `final class`, `InvalidArgumentException` and `DomainError` | A value object refused its construction: `because(string $reason)` | Implemented |
| `Attribute\SharedContract` | attribute, on a class-like | Marks an interface another context may call | Implemented |
| `Attribute\IntegrationEvent` | attribute, on a class-like | Marks a flat event another context listens to | Implemented |
| `Bus\Command` | marker interface | An intention to change state; returns nothing | Implemented |
| `Bus\Query` | marker interface, `@template TResult` | A question asked of the read model | Implemented |
| `Bus\CommandBus` | port | `dispatch(Command): void`, throws `DomainError` | Implemented; adapters in phil/ddd-bundle |
| `Bus\QueryBus` | port | `ask(Query): mixed`, typed `TResult` | Implemented; adapters in phil/ddd-bundle |

## `Phil\Ddd\PHPStan`

Loaded by PHPStan alone, through `extension.neon`; needs `phpstan/phpstan`.

| Type | Kind | Role | State |
|---|---|---|---|
| `IntegrationEventRule` | `final class`, PHPStan `Rule` | The shape of an `#[IntegrationEvent]` | Implemented |
| `SharedContractRule` | `final class`, PHPStan `Rule` | `#[SharedContract]` on interfaces only | Implemented |

## PHPStan errors

| Identifier | Refuses |
|---|---|
| `philDdd.integrationEventNotFinalReadonly` | An integration event that is not `final readonly` |
| `philDdd.integrationEventProperty` | A property that is not an `Identifier`, a scalar or a `DateTimeImmutable`, nullable or not, or an array of them |
| `philDdd.integrationEventId` | No `eventId` property typed with an `Identifier` |
| `philDdd.integrationEventOccurredAt` | No `occurredAt` property typed `DateTimeImmutable` |
| `philDdd.sharedContractNotInterface` | `#[SharedContract]` on a class, an enum or a trait |
