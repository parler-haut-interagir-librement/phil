<!-- phil-dev source-sha256=9c1db417f37fc3f1dcfd56ada99d2360c6943ab3a5f3214906eb38c7387c77e4 -->
# Points d'extension

Ce qu'un projet étend ou implémente. Tout le reste est final.

| Type | Nature | Qui | Contrat |
|---|---|---|---|
| `Identifier` | classe abstraite | chaque identifiant d'agrégat | une sous-classe `final readonly` vide ; ni état, ni constructeur |
| `DomainError` | interface | chaque exception du domaine | étend `Throwable` ; levée pour un refus sur lequel l'appelant peut agir |
| `DomainEvent` | interface | chaque événement du domaine | `occurredAt(): DateTimeImmutable` |
| `Command`, `Query` | interfaces marqueurs | chaque message | de simples DTO ; une `Query` déclare `@implements Query<ResultType>` |
| `CommandBus`, `QueryBus` | ports | l'adaptateur d'un bus | `dispatch()` laisse sortir un `DomainError` tel que le *handler* l'a levé ; `ask()` retourne le résultat de l'unique *handler* |

## `Identifier`

```php
final readonly class OrderId extends Identifier
{
}
```

## `CommandBus`

Un bus autre que les adaptateurs Messenger de phil/ddd-bundle, comme un bus synchrone de tests :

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
