<!-- phil-dev source-sha256=7b464a1565c708b0f3da387cb896f1bf79ab48af3727dd9a7233a729f0ffaaa8 -->
# Points d'extension

Le bundle n'a aucun port que l'application doit implémenter avant qu'il fonctionne. Ce que l'application écrit contre
lui, ce sont des sous-classes, des implémentations d'interfaces marqueurs et, si elle le veut, ses propres adaptateurs
des deux ports de bus.

| Point d'extension | Nature | Qui l'implémente | Identifiant de service ou étiquette |
|---|---|---|---|
| `Identifier` | classe abstraite | une sous-classe `final readonly` vide par agrégat | aucun |
| `IdentifierType` | type DBAL concret | une instance par classe d'identifiant, construite par le bundle avec DoctrineBundle | étiquette `doctrine.dbal.type`, sous la classe d'identifiant |
| Classes d'identifiant d'un bundle | ressources | un bundle dont l'application n'analyse pas les identifiants | étiquette de ressource `phil_ddd.identifier` |
| `phil.doctrine.typed_field_mapper` | `DefaultTypedFieldMapper` de l'ORM | les bundles qui associent leurs objets-valeurs à leurs types DBAL | identifiant de service, rempli par `TypedColumnsPass` |
| `DomainEvent` | interface | chaque événement d'un contexte | aucun |
| `DomainError` | interface | chaque exception du domaine d'un contexte | aucun |
| `Command`, `Query` | interfaces marqueurs | chaque message | aucun |
| `#[AsCommandHandler]`, `#[AsQueryHandler]` | attributs | chaque *handler*, classe ou méthode | étiquette `messenger.message_handler` avec le bus configuré |
| `CommandBus`, `QueryBus` | ports | `MessengerCommandBus`, et `MessengerQueryBus` quand `query_bus` nomme un bus ; une application peut les décorer ou les remplacer | alias `Phil\Ddd\Bus\CommandBus` et `…\QueryBus` |

## `Identifier`

- Contrat : rien à écrire. Déclarez `final readonly class XId extends Identifier {}`.
- Invariants : le constructeur est `final private` ; une sous-classe ne peut donc ni ajouter d'état ni contourner la
  validation.
- Voir [identifiers.md](identifiers.md).

## `IdentifierType`

- Contrat : rien à écrire. `new IdentifierType(OrderId::class)` est le type de `OrderId` ; le constructeur refuse une
  classe qui n'est pas une sous-classe concrète d'`Identifier`.
- Invariants : un type par classe d'identifiant, enregistré sous le nom de la classe. Avec DoctrineBundle, le bundle
  l'enregistre ; sans lui, l'application l'enregistre avant la première connexion.
- Voir [doctrine-identifier-type.md](doctrine-identifier-type.md).

## Classes d'identifiant d'un bundle

- Contrat : `$services->set(ListingId::class)->resourceTag(IdentifierTypesPass::TAG)` dans l'extension du bundle.
- Invariants : une sous-classe concrète d'`Identifier` ; tout le reste arrête la compilation.
- Voir [doctrine-identifier-type.md](doctrine-identifier-type.md).

## `phil.doctrine.typed_field_mapper`

- Contrat : un bundle ajoute `new TypedColumnsPass([Address::class => 'phil_address'])`, ou une passe à lui qui remplit
  le même service de la même façon, pour associer une propriété typée avec sa classe à son type DBAL.
- Invariants : chaîné après le mappeur de champs typés de chaque gestionnaire d'entités, qui garde le premier mot ; une
  classe n'a qu'un seul type ; un type qu'aucune connexion n'enregistre est laissé de côté. Un bundle qui enregistre
  lui-même son type au démarrage du noyau passe, en second argument, le paramètre booléen du conteneur qui le dit.
- Voir [doctrine-identifier-type.md](doctrine-identifier-type.md).

## `DomainEvent`

- Contrat : `occurredAt(): DateTimeImmutable`, l'heure à laquelle le fait s'est produit, prise d'une horloge injectée.
- Invariants : immuable ; porte des scalaires et des identifiants ; jamais un événement d'intégration.
- Voir [domain-events.md](domain-events.md).

## `DomainError`

- Contrat : rien au-delà de `Throwable`. Étendez l'exception SPL qui convient (`DomainException`,
  `RuntimeException`…) et implémentez l'interface.
- Invariants : levez-la seulement pour des refus sur lesquels l'appelant peut agir ; les pannes d'infrastructure ne
  sont pas des erreurs du domaine, sinon le bus de commandes les désenvelopperait comme si elles en étaient.
- Voir [errors.md](errors.md).

## `Command`, `Query`

- Contrat : aucun. Une `Query` déclare le type de son résultat avec `@implements Query<ResultType>`.
- Invariants : de simples DTO aux propriétés scalaires et tableaux, sûrs pour le sérialiseur JSON.

## `#[AsCommandHandler]`, `#[AsQueryHandler]`

- Contrat : sur une classe, une méthode publique `__invoke(TheMessage $message)`, ou celle que nomme `method` ; sur une
  méthode, cette méthode. `void` pour un *handler* de commande, le résultat déclaré pour un *handler* de requête.
- Invariants : aucun `#[AsMessageHandler]` sur la même classe, ce que la construction du conteneur refuse ; exactement
  un *handler* par requête.
- Les services de l'application doivent être autoconfigurés.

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

- `CommandBus::dispatch(Command $command): void`. Contrat : remettre la commande à son *handler* ; laisser sortir une
  `DomainError` telle quelle ; ne rien retourner.
- `QueryBus::ask(Query $query): mixed`. Contrat : retourner le résultat de l'unique *handler* de la requête ; laisser
  sortir son échec tel quel. Sans `phil_ddd.query_bus`, rien ne le fournit.
- Une application peut décorer les alias avec la décoration de services de Symfony, pour journaliser ou tracer :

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

- Dans un test unitaire, une implémentation en mémoire de l'un ou l'autre port tient en quelques lignes ; voir
  [testing.md](testing.md).

## Les gabarits de `make:ddd:*`

- Contrat : `DddSkeleton` reçoit l'espace de noms racine, le répertoire des sources et le dossier de ses gabarits. Les
  commandes le construisent avec l'espace de noms racine de MakerBundle, `src` et `templates/maker/` du bundle ; un
  projet qui veut d'autres gabarits construit son propre `DddSkeleton` sur une copie de ce dossier, avec les mêmes noms
  de fichiers et les mêmes paramètres substituables.
- Invariants : un gabarit est du texte avec des paramètres `{{…}}`, jamais exécuté ; le PHP produit doit être analysable.
- Voir [maker.md](maker.md).
