# Command and query buses

Four types of phil/ddd in `Phil\Ddd\Bus`, two attributes of the bundle in `Phil\DddBundle\Application\Attribute`,
and their two Messenger adapters in `Phil\DddBundle\Infrastructure\Messenger`.

| Type | Kind | Role |
|---|---|---|
| `Command` | marker interface | An intention to change state |
| `Query` | marker interface, generic on its result (`@template TResult`) | A question asked of the read model |
| `CommandBus` | port | `dispatch(Command $command): void` |
| `QueryBus` | port | `ask(Query $query): mixed`, typed `TResult` for static analysis |
| `#[AsCommandHandler]` | attribute, on a class or a method | Tags the handler on the command bus |
| `#[AsQueryHandler]` | attribute, on a class or a method | Tags the handler on the query bus |
| `MessengerCommandBus` | adapter of `CommandBus` | Dispatches on the configured command bus |
| `MessengerQueryBus` | adapter of `QueryBus` | Dispatches on the configured query bus and returns the handler's result |

**The query bus is optional, and off by default.** `QueryBus`, the tag of `#[AsQueryHandler]` and `MessengerQueryBus` are wired
only when `phil_ddd.query_bus` names a bus; otherwise a query handler is a service called directly (see
[Queries](#queries)).

## Commands

```php
namespace App\Ordering\Application\Command;

use Phil\Ddd\Bus\Command;

final readonly class PlaceOrder implements Command
{
    public function __construct(
        public string $orderId,
        public string $customerId,
        /** @var list<array{sku: string, quantity: int}> */
        public array $lines,
    ) {
    }
}
```

```php
namespace App\Ordering\Application\Handler;

use App\Ordering\Application\Command\PlaceOrder;
use Phil\DddBundle\Application\Attribute\AsCommandHandler;

#[AsCommandHandler]
final readonly class PlaceOrderHandler
{
    public function __construct(private OrderRepository $orders)
    {
    }

    public function __invoke(PlaceOrder $command): void
    {
        $this->orders->add(Order::place(OrderId::fromString($command->orderId), /* … */));
    }
}
```

```php
$orderId = OrderId::generate();
$commandBus->dispatch(new PlaceOrder($orderId->toString(), $customerId, $lines));
// $orderId is already known: redirect to the order's page.
```

- **A command returns nothing.** The caller generates the identifier of what is created
  (`Identifier::generate()`) and passes it in the command.
- **A command handler has a single `__invoke` method and returns `void`.** Messenger reads the message class from
  the type of its parameter.
- **The command bus is the transactional one.** Its middleware, declared by the application, wraps the handler
  in a transaction (`doctrine_transaction` with Doctrine).

## Queries

```php
namespace App\Ordering\Application\Query;

use Phil\Ddd\Bus\Query;

/** @implements Query<OrderSummary|null> */
final readonly class FindOrderSummary implements Query
{
    public function __construct(public string $orderId)
    {
    }
}
```

```php
namespace App\Ordering\Application\Handler;

use App\Ordering\Application\Query\FindOrderSummary;
use Doctrine\DBAL\Connection;
use Phil\DddBundle\Application\Attribute\AsQueryHandler;

#[AsQueryHandler]
final readonly class FindOrderSummaryHandler
{
    public function __construct(private Connection $connection)
    {
    }

    public function __invoke(FindOrderSummary $query): ?OrderSummary
    {
        $row = $this->connection->fetchAssociative('SELECT … FROM orders WHERE id = ?', [/* … */]);

        return false === $row ? null : OrderSummary::fromRow($row);
    }
}
```

Without a query bus, the default, the code that needs the answer injects the handler and calls it:

```php
$summary = ($this->findOrderSummary)(new FindOrderSummary($orderId)); // FindOrderSummaryHandler
```

With `phil_ddd.query_bus` naming a bus, it asks the bus instead:

```php
$summary = $queryBus->ask(new FindOrderSummary($orderId)); // OrderSummary|null for PHPStan and Psalm
```

- **A query bypasses the aggregates.** It reads DTOs through DBAL or SQL. An aggregate is loaded to enforce an
  invariant, and a read enforces none.
- **One handler per query.** `ask()` returns the result of exactly one handler; zero or several handlers is a
  `LogicException` from Messenger.
- **A query bus is synchronous and not transactional.** Never route a query to a transport: `ask()` would find
  no result and fail.

## Why the attributes decide the bus

With two buses and plain `#[AsMessageHandler]` handlers, a handler that names no bus is registered on every bus,
and a command can end up handled through the query bus, outside its transaction, without anything signalling
it. The bundle closes that door: `#[AsCommandHandler]` tags its class or method `messenger.message_handler` with
`bus: <command_bus>`, `#[AsQueryHandler]` with `bus: <query_bus>` when one is set. Neither attribute names a bus: the
configuration does, and a reviewer sees the choice in the class declaration.

The other options of Messenger's tag pass through the attribute: `handles`, the message class when the type of the
argument cannot tell it; `method`, the method that handles it, on a class only; `priority`, the order among the handlers
of one message; `fromTransport`, the only transport the handler receives the message from. On a method, the attribute
makes that method the handler, as `#[AsMessageHandler]` does:

```php
final readonly class OrderHandlers
{
    #[AsCommandHandler]
    public function place(PlaceOrder $command): void { /* … */ }

    #[AsCommandHandler(priority: 10)]
    public function cancel(CancelOrder $command): void { /* … */ }
}
```

A class that carries `#[AsMessageHandler]` as well, on the class or on any of its methods, stops the container build
with a `LogicException`: the Messenger attribute would put a second handler on every bus.

## How failures come out

| Bus | Failure in the handler | What the caller receives |
|---|---|---|
| Command | A `DomainError` | The `DomainError` itself, unwrapped |
| Command | Several handlers fail, one of them with a `DomainError` | The first `DomainError` among the wrapped exceptions |
| Command | Anything else | Messenger's `HandlerFailedException`, unchanged; on a bus with `unwrap_exceptions`, the exception the handler threw when it alone failed |
| Query | Anything | The exception the handler threw, unwrapped, whatever its type |

The asymmetry is deliberate. A command may have several handlers and several things may fail: only the domain
error means something to the caller, and unwrapping any other failure would pass it off as an invariant refusal.
A query has exactly one handler, so its one failure comes out as is, and the caller catches a "not found" without
knowing Messenger.

A bus configured with Messenger's `unwrap_exceptions: true` throws the exception of a single failing handler itself,
instead of a `HandlerFailedException`, when the application dispatches. Both adapters read either form: the domain
error of a command and the failure of a query come out the same way, and only a command's other failure changes, as
the application asked.

```yaml
framework:
    messenger:
        buses:
            command.bus:
                unwrap_exceptions: true
```

## Messages on a transport

Commands may be routed to an asynchronous transport. Two consequences:

- **Use the JSON serializer.** PHP's native serialization (`unserialize()`), Messenger's default, is an object
  injection surface. Messages are therefore plain DTOs carrying scalars and arrays, never Doctrine entities,
  resources or anything whose reconstruction depends on the state of the container. In the examples, identifiers
  travel as strings and become `Identifier` objects inside the handler.
- **An asynchronous command fails in the worker, not in the caller.** `dispatch()` returns as soon as the message
  is sent, and a `DomainError` raised later is handled by Messenger's retry and failure transports.
- **Rename a queued message with its old name as an alias.** The JSON serializer writes the class of the message in
  its `type` header, and a worker reads it back. A command renamed or moved to another namespace takes Messenger's
  `#[AsMessage(serializedTypeName: …, serializedTypeNameAliases: […])]`, the old class name among the aliases, so that
  the messages queued before the change are still decoded:

  ```php
  #[AsMessage(serializedTypeName: 'billing.charge_order', serializedTypeNameAliases: ['App\\Billing\\Application\\ChargeOrderCommand'])]
  final readonly class ChargeOrder implements Command
  ```

  A stable type name of its own, rather than the class, lets the class move again without an alias.

## Using the adapters without the bundle

Both adapters are plain classes over a `Symfony\Component\Messenger\MessageBusInterface`:

```php
$commandBus = new MessengerCommandBus($messengerCommandBus);
$queryBus = new MessengerQueryBus($messengerQueryBus);
```
