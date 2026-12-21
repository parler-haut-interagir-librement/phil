<!-- phil-dev source-sha256=3890d5abccc1100ea8a1b054762a42a64ea512f16fc06faedd7162a6731543ac -->
# Bus de commandes et de requêtes

Quatre types de phil/ddd dans `Phil\Ddd\Bus`, deux attributs du bundle dans
`Phil\DddBundle\Application\Attribute`, et leurs deux adaptateurs Messenger dans
`Phil\DddBundle\Infrastructure\Messenger`.

| Type | Nature | Rôle |
|---|---|---|
| `Command` | interface marqueur | Une intention de changer l'état |
| `Query` | interface marqueur, générique sur son résultat (`@template TResult`) | Une question posée au modèle de lecture |
| `CommandBus` | port | `dispatch(Command $command): void` |
| `QueryBus` | port | `ask(Query $query): mixed`, typé `TResult` pour l'analyse statique |
| `#[AsCommandHandler]` | attribut, sur une classe ou une méthode | Étiquette le *handler* sur le bus de commandes |
| `#[AsQueryHandler]` | attribut, sur une classe ou une méthode | Étiquette le *handler* sur le bus de requêtes |
| `MessengerCommandBus` | adaptateur de `CommandBus` | Répartit sur le bus de commandes configuré |
| `MessengerQueryBus` | adaptateur de `QueryBus` | Répartit sur le bus de requêtes configuré et retourne le résultat du *handler* |

**Le bus de requêtes est facultatif, et désactivé par défaut.** `QueryBus`, l'étiquette de `#[AsQueryHandler]` et
`MessengerQueryBus` ne sont câblés que si `phil_ddd.query_bus` nomme un bus ; sinon, un *handler* de requête est un
service appelé directement (voir [Requêtes](#requêtes)).

## Commandes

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

- **Une commande ne retourne rien.** L'appelant génère l'identifiant de ce qui est créé (`Identifier::generate()`) et
  le passe dans la commande.
- **Un *handler* de commande a une seule méthode `__invoke` et retourne `void`.** Messenger lit la classe du message
  dans le type de son paramètre.
- **Le bus de commandes est le bus transactionnel.** Ses *middlewares*, déclarés par l'application, enveloppent le
  *handler* dans une transaction (`doctrine_transaction` avec Doctrine).

## Requêtes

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

Sans bus de requêtes, le cas par défaut, le code qui a besoin de la réponse injecte le *handler* et l'appelle :

```php
$summary = ($this->findOrderSummary)(new FindOrderSummary($orderId)); // FindOrderSummaryHandler
```

Quand `phil_ddd.query_bus` nomme un bus, il interroge plutôt le bus :

```php
$summary = $queryBus->ask(new FindOrderSummary($orderId)); // OrderSummary|null for PHPStan and Psalm
```

- **Une requête contourne les agrégats.** Elle lit des DTO par DBAL ou en SQL. On charge un agrégat pour faire
  respecter un invariant, et une lecture n'en fait respecter aucun.
- **Un seul *handler* par requête.** `ask()` retourne le résultat d'exactement un *handler* ; aucun ou plusieurs
  *handlers* donnent une `LogicException` de Messenger.
- **Un bus de requêtes est synchrone et non transactionnel.** Ne routez jamais une requête vers un transport : `ask()`
  ne trouverait aucun résultat et échouerait.

## Pourquoi les attributs décident du bus

Avec deux bus et de simples *handlers* `#[AsMessageHandler]`, un *handler* qui ne nomme aucun bus est enregistré sur
tous les bus. Une commande peut alors être traitée par le bus de requêtes, hors de sa transaction, sans que rien ne le
signale. Le bundle ferme cette porte : `#[AsCommandHandler]` étiquette sa classe ou sa méthode
`messenger.message_handler` avec `bus: <command_bus>`, et `#[AsQueryHandler]` avec `bus: <query_bus>` quand il est
défini. Aucun des deux attributs ne nomme de bus : la configuration le fait, et un réviseur voit le choix dans la
déclaration de la classe.

Les autres options de l'étiquette de Messenger passent par l'attribut : `handles`, la classe du message quand le type
de l'argument ne le dit pas ; `method`, la méthode qui le traite, sur une classe seulement ; `priority`, l'ordre parmi
les *handlers* d'un même message ; `fromTransport`, le seul transport dont le *handler* reçoit le message. Sur une
méthode, l'attribut fait de cette méthode le *handler*, comme `#[AsMessageHandler]` :

```php
final readonly class OrderHandlers
{
    #[AsCommandHandler]
    public function place(PlaceOrder $command): void { /* … */ }

    #[AsCommandHandler(priority: 10)]
    public function cancel(CancelOrder $command): void { /* … */ }
}
```

Une classe qui porte aussi `#[AsMessageHandler]`, sur la classe ou sur l'une de ses méthodes, arrête la construction du
conteneur avec une `LogicException` : l'attribut de Messenger mettrait un second *handler* sur tous les bus.

## Comment sortent les échecs

| Bus | Échec dans le *handler* | Ce que reçoit l'appelant |
|---|---|---|
| Commandes | Une `DomainError` | La `DomainError` elle-même, désenveloppée |
| Commandes | Plusieurs *handlers* échouent, dont un avec une `DomainError` | La première `DomainError` parmi les exceptions enveloppées |
| Commandes | Toute autre chose | La `HandlerFailedException` de Messenger, inchangée ; sur un bus avec `unwrap_exceptions`, l'exception qu'a levée le *handler* quand lui seul a échoué |
| Requêtes | N'importe quoi | L'exception levée par le *handler*, désenveloppée, quel que soit son type |

L'asymétrie est voulue. Une commande peut avoir plusieurs *handlers*, et plusieurs choses peuvent échouer : seule
l'erreur du domaine a un sens pour l'appelant, et désenvelopper tout autre échec le ferait passer pour le refus d'un
invariant. Une requête a exactement un *handler* : son unique échec sort donc tel quel, et l'appelant attrape un
« introuvable » sans connaître Messenger.

Un bus configuré avec le `unwrap_exceptions: true` de Messenger lève l'exception d'un *handler* seul en échec, et non
une `HandlerFailedException`, quand l'application répartit. Les deux adaptateurs lisent l'une ou l'autre forme : l'erreur
du domaine d'une commande et l'échec d'une requête sortent de la même façon, et seul l'autre échec d'une commande
change, comme l'application l'a demandé.

```yaml
framework:
    messenger:
        buses:
            command.bus:
                unwrap_exceptions: true
```

## Messages sur un transport

Les commandes peuvent être routées vers un transport asynchrone. Deux conséquences :

- **Utilisez le sérialiseur JSON.** La sérialisation native de PHP (`unserialize()`), celle de Messenger par défaut,
  est une surface d'injection d'objets. Les messages sont donc de simples DTO qui portent des scalaires et des
  tableaux, jamais des entités Doctrine, des ressources ou quoi que ce soit dont la reconstruction dépend de l'état du
  conteneur. Dans les exemples, les identifiants voyagent comme chaînes et deviennent des objets `Identifier` dans le
  *handler*.
- **Une commande asynchrone échoue dans le *worker*, pas chez l'appelant.** `dispatch()` retourne dès l'envoi du
  message, et une `DomainError` levée plus tard est prise en charge par les transports de nouvelle tentative et
  d'échec de Messenger.
- **Renommez un message en file avec son ancien nom comme alias.** Le sérialiseur JSON écrit la classe du message dans
  son en-tête `type`, et un *worker* la relit. Une commande renommée ou déplacée dans un autre espace de noms prend le
  `#[AsMessage(serializedTypeName: …, serializedTypeNameAliases: […])]` de Messenger, l'ancien nom de classe parmi les
  alias, pour que les messages mis en file avant le changement soient toujours décodés :

  ```php
  #[AsMessage(serializedTypeName: 'billing.charge_order', serializedTypeNameAliases: ['App\\Billing\\Application\\ChargeOrderCommand'])]
  final readonly class ChargeOrder implements Command
  ```

  Un nom de type stable qui lui est propre, plutôt que la classe, laisse la classe se déplacer encore sans alias.

## Utiliser les adaptateurs sans le bundle

Les deux adaptateurs sont de simples classes sur un `Symfony\Component\Messenger\MessageBusInterface` :

```php
$commandBus = new MessengerCommandBus($messengerCommandBus);
$queryBus = new MessengerQueryBus($messengerQueryBus);
```
