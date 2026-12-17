<!-- phil-dev source-sha256=5ce0ed7c4a58b3a37370caeee374165893a71c7e9701233b565c6ec55d97c23f -->
# Utilisation

## Identifiants

`Identifier` est la base abstraite de tout identifiant d'agrégat : une sous-classe `final readonly` vide par agrégat,
qui enveloppe un UUIDv7.

```php
use Phil\Ddd\Identifier\Identifier;

final readonly class OrderId extends Identifier
{
}

$id = OrderId::generate();                    // the caller generates it, before the command
$same = OrderId::fromString($id->toString()); // InvalidValue when it is not a UUIDv7
$id->equals($same);                           // true: same class, same UUID
```

Le constructeur est `final private` : un identifiant ne vient que de `generate()`, `fromString()` ou `fromUuid()`. Deux
identifiants de classes différentes ne sont jamais égaux, même avec le même UUID. `toString()` donne la forme RFC 4122
en minuscules.

## Erreurs du domaine

`DomainError` est l'interface de ce que lève le domaine quand une règle refuse un changement ; `InvalidValue`, une
`InvalidArgumentException`, est celle que lève un objet-valeur quand il refuse sa construction :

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

Une panne de l'infrastructure — une erreur réseau, une connexion perdue — n'est pas une erreur du domaine : l'appelant
ne peut rien en faire, et un bus qui laisse sortir les erreurs du domaine sans les envelopper ne doit pas confondre
l'une avec l'autre.

## Événements du domaine

`DomainEvent` est un fait passé dans un contexte, avec le moment où il est arrivé :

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

Le moment vient d'une horloge que l'appelant passe, pour qu'un test le contrôle ; la bibliothèque n'a pas d'horloge à
elle.

## Commandes et requêtes

`Command` est une intention de changer l'état et ne retourne rien ; `Query` interroge le modèle de lecture, et déclare
son résultat avec `@implements Query<ResultType>`. `CommandBus::dispatch()` et `QueryBus::ask()` les portent ; la
bibliothèque donne les ports, jamais le bus :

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

Un message peut traverser un transport : il porte les identifiants en chaînes et des scalaires, jamais un objet du
domaine. `dispatch()` lève tel quel le `DomainError` qu'a levé son *handler*.

## Entre contextes

Deux attributs marquent ce qu'un contexte partage avec un autre ; tout le reste reste privé à son contexte.

- `#[SharedContract]` marque une interface qu'un autre contexte peut appeler.
- `#[IntegrationEvent]` marque un événement qu'un autre contexte écoute : `final readonly`, avec seulement des
  identifiants, des scalaires, des `DateTimeImmutable` ou des tableaux de ceux-ci, un `eventId` typé avec un
  `Identifier` et un `occurredAt` typé `DateTimeImmutable`.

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

L'extension PHPStan refuse un événement d'intégration d'une autre forme, et l'attribut d'un contrat partagé sur autre
chose qu'une interface : voir la [référence](reference.md#erreurs-phpstan) pour les identifiants de ses erreurs. Un
événement d'intégration ne porte aucune valeur personnelle : celui qui écoute demande ce dont il a besoin avec
l'identifiant.
