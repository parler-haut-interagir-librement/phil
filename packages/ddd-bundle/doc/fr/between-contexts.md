<!-- phil-dev source-sha256=ac8b47e35c3a6f02ed4d8f05781276012fbcb8d6b0a9132ffa090c7bf5796909 -->
# Entre contextes

Un contexte garde ses classes pour lui. D'un autre contexte, il n'atteint que ce que ce contexte a choisi de partager,
et le choix est écrit dans le code avec l'un des deux attributs de `Phil\DddBundle\Domain\Attribute` :

| Attribut | Sur | Signifie |
|---|---|---|
| `#[SharedContract]` | une interface | Un autre contexte peut l'appeler : le contexte publie la promesse et garde l'implémentation |
| `#[IntegrationEvent]` | une classe `final readonly` | Un autre contexte l'écoute : un fait passé, plat, qui voyage souvent de façon asynchrone |

Il n'y a pas de dossier `Contracts` : une interface partagée reste là où son contexte l'a mise, dans
`Domain/Repository` ou à côté du port qu'elle est. Les attributs sont du PHP simple, sans conteneur ni entrée-sortie,
donc la couche Domain peut les porter.

## Contrats partagés

```php
namespace App\Catalog\Domain;

use Phil\DddBundle\Domain\Attribute\SharedContract;

#[SharedContract]
interface ProductCatalogInterface
{
    public function isListed(string $sku): bool;
}
```

- **Une interface seulement.** L'implémentation reste celle du contexte, dans son infrastructure, et peut changer sans
  demander l'avis d'un autre contexte. La règle PHPStan `philDdd.sharedContractNotInterface` refuse l'attribut sur une
  classe, une énumération ou un trait.
- **Ce que nomment les signatures est partagé aussi.** Un autre contexte qui appelle l'interface nomme les types de ses
  paramètres et de son résultat : des scalaires, ou des classes qui portent l'un des deux attributs. Un identifiant du
  contexte n'est pas partagé par le contrat : l'appelant passe sa chaîne, comme ci-dessus.

## Événements d'intégration

Un événement de la couche Domain reste dans son contexte. Un événement qu'un autre contexte écoute est une classe à
part, plate :

```php
namespace App\Catalog\Domain\Event;

use App\Catalog\Domain\EventId;
use App\Catalog\Domain\ProductId;
use DateTimeImmutable;
use Phil\DddBundle\Domain\Attribute\IntegrationEvent;

#[IntegrationEvent]
final readonly class ProductPublished
{
    public function __construct(
        public EventId $eventId,
        public DateTimeImmutable $occurredAt,
        public ProductId $productId,
        public string $sku,
    ) {
    }
}
```

Les règles de l'extension PHPStan du bundle tiennent sa forme :

| Identifiant | Refuse |
|---|---|
| `philDdd.integrationEventNotFinalReadonly` | Une classe qui n'est pas `final readonly` |
| `philDdd.integrationEventProperty` | Une propriété qui n'est pas un `Identifier`, un scalaire ou un `DateTimeImmutable`, nullable ou non, ou un tableau de ceux-ci : un objet de la couche Domain, une entité, un `DateTime` ou un tableau `mixed` |
| `philDdd.integrationEventId` | Aucune propriété `eventId` typée avec un `Identifier` : la boîte de réception de l'écouteur en a besoin pour traiter l'événement une seule fois |
| `philDdd.integrationEventOccurredAt` | Aucune propriété `occurredAt` typée `DateTimeImmutable` |

**Aucune valeur personnelle.** Un courriel, un nom ou une adresse est un scalaire comme un autre, et aucun type ne
l'en distingue : la revue la tient à l'écart. L'écouteur demande ce dont il a besoin avec l'identifiant, de sorte
qu'une valeur personnelle s'efface à un seul endroit.

### Charger l'extension PHPStan

Avec `phpstan/extension-installer`, rien à faire : le bundle déclare `extension.neon` dans son `composer.json`.
Sinon, incluez-la :

```neon
# phpstan.neon
includes:
    - vendor/phil/ddd-bundle/extension.neon
```

## Deptrac : seuls les attributs passent

Un collecteur par attribut place les classes partagées d'un contexte dans une couche à part, que les autres contextes
peuvent atteindre ; le reste du contexte demeure dans une couche que seul le contexte atteint :

```yaml
# deptrac.yaml
deptrac:
    paths: [./src]
    layers:
        - name: Catalog
          collectors:
              - type: bool
                must:
                    - { type: classLike, value: '^App\\Catalog\\.*' }
                must_not:
                    - { type: attribute, value: 'Phil\DddBundle\Domain\Attribute\SharedContract' }
                    - { type: attribute, value: 'Phil\DddBundle\Domain\Attribute\IntegrationEvent' }
        - name: CatalogShared
          collectors:
              - type: bool
                must:
                    - { type: classLike, value: '^App\\Catalog\\.*' }
                must_not:
                    - { type: layer, value: Catalog }
        - name: Ordering
          collectors:
              - type: bool
                must:
                    - { type: classLike, value: '^App\\Ordering\\.*' }
                must_not:
                    - { type: attribute, value: 'Phil\DddBundle\Domain\Attribute\SharedContract' }
                    - { type: attribute, value: 'Phil\DddBundle\Domain\Attribute\IntegrationEvent' }
        - name: OrderingShared
          collectors:
              - type: bool
                must:
                    - { type: classLike, value: '^App\\Ordering\\.*' }
                must_not:
                    - { type: layer, value: Ordering }
    ruleset:
        Catalog: [CatalogShared, OrderingShared]
        CatalogShared: [Catalog]
        Ordering: [OrderingShared, CatalogShared]
        OrderingShared: [Ordering]
```

Une classe partagée atteint son propre contexte — ses identifiants, par exemple —, et rien d'un autre. Une
application qui découpe chaque contexte en ses couches (`Domain`, `Application`, `Infrastructure`) applique la même
exclusion à chaque couche.

## Routage vers la boîte d'envoi

Un événement d'intégration part par la boîte d'envoi : un transport Doctrine, sur la connexion du modèle, qui écrit le
message dans la transaction de la commande. L'événement est envoyé si et seulement si le changement est validé, et un
*worker* le livre plus tard aux écouteurs des autres contextes :

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            outbox:
                dsn: 'doctrine://default?queue_name=outbox'
                serializer: messenger.transport.symfony_serializer
        routing:
            App\Catalog\Domain\Event\ProductPublished: outbox
```

```bash
bin/console messenger:consume outbox
```

- **Envoyé dans la transaction** du bus de commandes (`doctrine_transaction`) : envoyé après, un événement pourrait
  annoncer un changement annulé, ou se perdre après un changement validé.
- **Le sérialiseur JSON**, jamais la sérialisation native de PHP : la forme plate est ce qui permet à l'événement de
  traverser le transport et d'être relu par du code qui ne connaît pas le modèle de son contexte.
- **Messenger route par classe, parent, interface ou espace de noms (`App\Catalog\Domain\Event\*`), jamais par
  attribut.** Listez chaque événement d'intégration, ou donnez-leur un espace de noms à eux et routez-le. Le
  `#[AsMessage]` de Messenger le ferait aussi, mais c'est du Symfony dans la couche Domain, qui ne l'admet pas.
- **L'écouteur traite chaque événement une seule fois** : sa boîte de réception note l'`eventId` des événements qu'il
  a traités, puisqu'un *worker* peut livrer un événement deux fois.
