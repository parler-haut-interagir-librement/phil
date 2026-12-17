# Extension points

What a project extends or implements. Everything else is final.

| Type | Kind | Who | Contract |
|---|---|---|---|
| `Identifier` | abstract class | each aggregate identifier | an empty `final readonly` subclass; no state, no constructor |
| `DomainError` | interface | each exception of the domain | extends `Throwable`; thrown for a refusal the caller can act on |
| `DomainEvent` | interface | each event of the domain | `occurredAt(): DateTimeImmutable` |
| `Command`, `Query` | marker interfaces | each message | plain DTOs; a `Query` declares `@implements Query<ResultType>` |
| `CommandBus`, `QueryBus` | ports | the adapter of a bus | `dispatch()` lets a `DomainError` out as the handler threw it; `ask()` returns the result of the one handler |

## `Identifier`

```php
final readonly class OrderId extends Identifier
{
}
```

## `CommandBus`

A bus other than the Messenger adapters of phil/ddd-bundle, such as a synchronous bus of tests:

```php
final class InMemoryCommandBus implements CommandBus
{
    /** @param array<class-string<Command>, callable(Command): void> $handlers */
    public function __construct(private array $handlers)
    {
    }

    public function dispatch(Command $command): void
    {
        ($this->handlers[$command::class])($command);
    }
}
```
