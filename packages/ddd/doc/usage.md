# Usage

## Identifiers

`Identifier` is the abstract base of every aggregate identifier: one empty `final readonly` subclass per aggregate,
which wraps a UUIDv7.

```php
use Phil\Ddd\Identifier\Identifier;

final readonly class OrderId extends Identifier
{
}

$id = OrderId::generate();                    // the caller generates it, before the command
$same = OrderId::fromString($id->toString()); // InvalidValue when it is not a UUIDv7
$id->equals($same);                           // true: same class, same UUID
```

The constructor is `final private`: an identifier comes only from `generate()`, `fromString()` or `fromUuid()`. Two
identifiers of different classes are never equal, even with the same UUID. `toString()` gives the lowercase RFC 4122
form.

## Domain errors

`DomainError` is the interface of what the domain throws when a rule refuses a change; `InvalidValue`, an
`InvalidArgumentException`, is the one a value object throws when it refuses its construction:

```php
use Phil\Ddd\Exception\DomainError;
use Phil\Ddd\Exception\InvalidValue;

final readonly class Quantity
{
    public function __construct(public int $value)
    {
        if ($value < 1) {
            throw InvalidValue::because('A quantity is at least 1.');
        }
    }
}

final class OrderAlreadyShipped extends \DomainException implements DomainError
{
}
```

A failure of the infrastructure — a network error, a lost connection — is not a domain error: the caller cannot act on
it, and a bus that lets domain errors out unwrapped must not mistake one for the other.

## Domain events

`DomainEvent` is a past fact inside a context, with the moment it happened:

```php
use Phil\Ddd\Event\DomainEvent;

final readonly class OrderPlaced implements DomainEvent
{
    public function __construct(public OrderId $orderId, private \DateTimeImmutable $occurredAt)
    {
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
```

The moment comes from a clock the caller passes, so that a test controls it; the library has no clock of its own.

## Commands and queries

`Command` is an intention to change state and returns nothing; `Query` asks the read model, and declares its result
with `@implements Query<ResultType>`. `CommandBus::dispatch()` and `QueryBus::ask()` carry them; the library gives the
ports, never the bus:

```php
use Phil\Ddd\Bus\Query;
use Phil\Ddd\Bus\QueryBus;

/**
 * @implements Query<OrderSummary|null>
 */
final readonly class FindOrderSummary implements Query
{
    public function __construct(public string $orderId)
    {
    }
}

$summary = $queryBus->ask(new FindOrderSummary($orderId)); // OrderSummary|null for PHPStan
```

A message may cross a transport: it carries identifiers as strings and scalars, never an object of the domain.
`dispatch()` throws the `DomainError` its handler threw, as is.

## Between contexts

Two attributes mark what one context shares with another; everything else stays private to its context.

- `#[SharedContract]` marks an interface another context may call.
- `#[IntegrationEvent]` marks an event another context listens to: `final readonly`, with only identifiers, scalars,
  `DateTimeImmutable` values or arrays of them, an `eventId` typed with an `Identifier` and an `occurredAt` typed
  `DateTimeImmutable`.

```php
use Phil\Ddd\Attribute\IntegrationEvent;

#[IntegrationEvent]
final readonly class OrderShipped
{
    public function __construct(
        public OrderShippedId $eventId,
        public OrderId $orderId,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
```

The PHPStan extension refuses an integration event of another shape, and the attribute on anything but an interface
for a shared contract: see the [reference](reference.md#phpstan-errors) for the identifiers of its errors. An
integration event carries no personal value: the listener asks for what it needs with the identifier.
