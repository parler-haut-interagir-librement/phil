# Extension points

The bundle has no port the application must implement before it works. What the application writes against it
are subclasses, implementations of marker interfaces, and, if it wants, its own adapters of the two bus ports.

| Extension point | Kind | Who implements it | Service id or tag |
|---|---|---|---|
| `Identifier` | abstract class | one empty `final readonly` subclass per aggregate | none |
| `IdentifierType` | concrete DBAL type | one instance per identifier class, built by the bundle with DoctrineBundle | tag `doctrine.dbal.type`, under the identifier class |
| Identifier classes of a bundle | resources | a bundle whose identifiers the application does not scan | resource tag `phil_ddd.identifier` |
| `phil.doctrine.typed_field_mapper` | ORM `DefaultTypedFieldMapper` | the bundles that map their value objects to their DBAL types | service id, filled by `TypedColumnsPass` |
| `DomainEvent` | interface | each event of a context | none |
| `DomainError` | interface | each domain exception of a context | none |
| `Command`, `Query` | marker interfaces | each message | none |
| `#[AsCommandHandler]`, `#[AsQueryHandler]` | attributes | each handler, class or method | tag `messenger.message_handler` with the configured bus |
| `CommandBus`, `QueryBus` | ports | `MessengerCommandBus`, and `MessengerQueryBus` when `query_bus` names a bus; an application may decorate or replace them | aliases `Phil\Ddd\Bus\CommandBus` and `…\QueryBus` |

## `Identifier`

- Contract: none to write. Declare `final readonly class XId extends Identifier {}`.
- Invariants: the constructor is `final private`, so a subclass cannot add state or bypass validation.
- See [identifiers.md](identifiers.md).

## `IdentifierType`

- Contract: none to write. `new IdentifierType(OrderId::class)` is the type of `OrderId`; the constructor refuses a
  class that is not a concrete subclass of `Identifier`.
- Invariants: one type per identifier class, registered under the name of the class. With DoctrineBundle the bundle
  registers it; without it, the application registers it before the first connection.
- See [doctrine-identifier-type.md](doctrine-identifier-type.md).

## Identifier classes of a bundle

- Contract: `$services->set(ListingId::class)->resourceTag(IdentifierTypesPass::TAG)` in the bundle's extension.
- Invariants: a concrete subclass of `Identifier`; anything else stops the compilation.
- See [doctrine-identifier-type.md](doctrine-identifier-type.md).

## `phil.doctrine.typed_field_mapper`

- Contract: a bundle adds `new TypedColumnsPass([Address::class => 'phil_address'])`, or a pass of its own that fills
  the same service the same way, to map a property typed with its class to its DBAL type.
- Invariants: chained after the typed field mapper of each entity manager, which keeps the first say; a class maps to
  one type only; a type no connection registers is left out. A bundle that registers its type itself when the kernel
  boots passes, as second argument, the boolean container parameter that says it does.
- See [doctrine-identifier-type.md](doctrine-identifier-type.md).

## `DomainEvent`

- Contract: `occurredAt(): DateTimeImmutable`, the time the fact happened, taken from an injected clock.
- Invariants: immutable; carries scalars and identifiers; never an integration event.
- See [domain-events.md](domain-events.md).

## `DomainError`

- Contract: none beyond `Throwable`. Extend whichever SPL exception fits (`DomainException`, `RuntimeException`…)
  and implement the interface.
- Invariants: throw it only for refusals the caller can act upon; infrastructure failures are not domain errors,
  or the command bus would unwrap them as if they were.
- See [errors.md](errors.md).

## `Command`, `Query`

- Contract: none. A `Query` declares its result type with `@implements Query<ResultType>`.
- Invariants: plain DTOs with scalar and array properties, safe for the JSON serializer.

## `#[AsCommandHandler]`, `#[AsQueryHandler]`

- Contract: on a class, a public `__invoke(TheMessage $message)`, or the method `method` names; on a method, that
  method. `void` for a command handler, the declared result for a query handler.
- Invariants: no `#[AsMessageHandler]` on the same class, which the container build refuses; exactly one handler per
  query.
- The application's services must be autoconfigured.

```php
#[AsCommandHandler]
final readonly class CancelOrderHandler
{
    public function __construct(private OrderRepository $orders, private ClockInterface $clock)
    {
    }

    public function __invoke(CancelOrder $command): void
    {
        $order = $this->orders->get(OrderId::fromString($command->orderId));
        $order->cancel($this->clock->now()); // may throw a DomainError
    }
}
```

## `CommandBus`, `QueryBus`

- `CommandBus::dispatch(Command $command): void`. Contract: hand the command to its handler; let a `DomainError`
  out as thrown; return nothing.
- `QueryBus::ask(Query $query): mixed`. Contract: return the result of the query's one handler; let its failure
  out as thrown. Without `phil_ddd.query_bus`, nothing provides it.
- An application can decorate the aliases with Symfony's service decoration, for logging or tracing:

```php
use Phil\Ddd\Bus\Command;
use Phil\Ddd\Bus\CommandBus;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

#[AsDecorator(CommandBus::class)]
final readonly class LoggingCommandBus implements CommandBus
{
    public function __construct(
        #[AutowireDecorated] private CommandBus $inner,
        private LoggerInterface $logger,
    ) {
    }

    public function dispatch(Command $command): void
    {
        $this->logger->info('Dispatching {command}', ['command' => $command::class]);
        $this->inner->dispatch($command);
    }
}
```

- In a unit test, an in-memory implementation of either port is a few lines; see [testing.md](testing.md).

## The `make:ddd:*` templates

- Contract: `DddSkeleton` takes the root namespace, the source directory and the folder of its templates. The commands
  build it with MakerBundle's root namespace, `src` and the bundle's `templates/maker/`; a project that wants other
  templates builds its own `DddSkeleton` on a copy of that folder, with the same file names and placeholders.
- Invariants: a template is text with `{{…}}` placeholders, never executed; the rendered PHP must parse.
- See [maker.md](maker.md).
