<!-- phil-dev source-sha256=f6d13061f2a21c191b193c00597058f8f2029d08fa0d24c01a36240c84ad1965 -->
# Points d'extension

La bibliothèque en est à ses versions `0.x` : les ports, les objets-valeurs et les exceptions peuvent changer dans une
version mineure, ce que dit le journal des changements. Ils sont destinés à être stables à partir de `1.0`.

## Ports

| Port | Implémenté par | Rôle |
|---|---|---|
| `Contract\StockLevelSource` | un adaptateur vers les registres de stock | donne le niveau d'une UGS à un emplacement |
| `Contract\LowStockThresholds` | l'application | donne le seuil de stock bas d'une UGS à un emplacement |
| `Contract\LowStockStateStore` | une table ou un cache de l'application | garde la situation signalée en dernier au personnel |
| `Contract\StaffNotifier` | le courriel ou les notifications de l'application | envoie un sommaire au personnel d'un emplacement |
| `Contract\SubscriptionStore` | une table de l'application | garde les abonnements, en ordre |
| `Contract\SubscriberNotifier` | le courriel de l'application | envoie une vague d'alertes, avec les liens de désabonnement |
| `Contract\SellableSkus` | un adaptateur au catalogue, facultatif | dit si une UGS est en vente, avant toute alerte à son sujet |

## La source de stock

`StockLevelSource::level()` renvoie un `StockLevel` — en main, réservé, en commande — ou null quand l'emplacement n'a
jamais contenu l'UGS (unité de gestion de stock). Un adaptateur vers un bundle de stock qui garde ses niveaux par UGS
et par emplacement, tel que `phil/commerce-logistics-bundle`, convertit un niveau en l'autre ; la bibliothèque ne
dépend jamais de ce bundle.

```php
use Phil\InventoryAlerts\Contract\StockLevelSource;
use Phil\InventoryAlerts\Stock\StockLevel;

final readonly class LogisticsStockSource implements StockLevelSource
{
    public function __construct(
        private StockRepository $stock,          // the stock repository of the logistics bundle
        private PurchaseOrders $purchaseOrders,  // what is ordered and not received yet
    ) {
    }

    public function level(string $sku, string $location): ?StockLevel
    {
        $level = $this->stock->level($sku, $location);

        return null === $level ? null : new StockLevel(
            $sku,
            $location,
            max(0, $level->onHand()),
            max(0, $level->reserved()),
            $this->purchaseOrders->openQuantity($sku, $location),
        );
    }
}
```

Les mouvements remis à `LowStockMonitor::record()` viennent des mêmes registres : chaque mouvement écrit devient un
`StockMovement` avec son identifiant, son UGS, son emplacement, sa variation et sa date, après la transaction qui l'a
écrit.

## L'état du stock bas

`LowStockStateStore` garde une ligne par UGS et par emplacement signalés, dans une table dont ils sont la clé primaire.
`situation()` la lit. `change($sku, $location, $from, $to)` écrit `$to` seulement si la ligne dit encore `$from`, et
renvoie si elle l'a fait : de deux appels en même temps, un seul gagne et prévient le personnel. Null veut dire aucune
ligne. Lire puis écrire ne suffit pas : la condition fait partie de l'instruction.

```php
public function change(string $sku, string $location, ?LowStockSituation $from, ?LowStockSituation $to): bool
{
    $key = ['sku' => $sku, 'location' => $location];

    if (null === $from) {
        try {
            return null === $to
                ? null === $this->situation($sku, $location)
                : 1 === $this->connection->insert('low_stock_state', [...$key, 'situation' => $to->value]);
        } catch (UniqueConstraintViolationException) {
            return false; // another call told it first
        }
    }

    $told = [...$key, 'situation' => $from->value];

    return 1 === (null === $to
        ? $this->connection->delete('low_stock_state', $told)
        : $this->connection->update('low_stock_state', ['situation' => $to->value], $told));
}
```

Validez-la avant l'envoi du sommaire : appelez `record()` hors d'une transaction.

## Les notificateurs

`StaffNotifier::notify()` envoie un `LowStockDigest` ; `SubscriberNotifier::notify()` envoie une `Wave`. L'un et
l'autre peuvent envoyer sur-le-champ ou confier le travail à une file d'attente. Un message mis dans une file ne porte
que des identifiants : l'emplacement et les identifiants de mouvement d'un sommaire, les identifiants d'abonnement
d'une vague, relus par le *handler*. Une adresse ne voyage jamais dans un message.

Un notificateur d'abonnés construit chaque message à partir de l'abonnement : l'UGS, le type, le nouveau prix d'une
baisse de prix, et le lien de désabonnement de `Subscriptions::unsubscribeToken()`, dans le corps et dans les
en-têtes `List-Unsubscribe` et `List-Unsubscribe-Post`, dans la `locale` de l'abonnement, ou dans la langue par défaut
de la boutique quand il n'en a pas. Il n'ajoute rien d'autre à l'historique de l'adresse.

## Le catalogue

`SellableSkus::isSellable()` dit si une UGS est offerte et peut être commandée maintenant, là où les alertes envoient
le client. Avec `phil/commerce-catalog-bundle`, un adaptateur lit l'offre du produit dans le canal des alertes ; la
bibliothèque ne dépend jamais de ce bundle.

```php
use Phil\CommerceCatalogBundle\Application\ProductAvailability;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\InventoryAlerts\Contract\SellableSkus;

final readonly class CatalogSellableSkus implements SellableSkus
{
    public function __construct(
        private ProductRepository $products,
        private ProductAvailability $availability, // a variant's offer is also its family's
        private string $channel,
    ) {
    }

    public function isSellable(string $sku): bool
    {
        $product = $this->products->find($sku);

        return null !== $product && $this->availability->of($product, $this->channel)->orderable;
    }
}
```

## Le magasin d'abonnements

`SubscriptionStore` garde ce que contient un `Subscription` et rien de plus : identifiant, type, UGS, adresse
(`EmailAddress::toString()`), date d'abonnement, montant et devise du seuil, date de notification, et locale (jusqu'à
35 caractères, nullable). L'identifiant est un
UUID v7 de 36 caractères, ou 32 caractères hexadécimaux pour un abonnement pris avant la 0.1.2.

- `save()` insère ou remplace selon l'identifiant ; `find()` et `findActive()` en lisent un.
- `active()` renvoie les abonnements actifs d'un type et d'une UGS **ordonnés par date d'abonnement puis par
  identifiant**, au plus `$limit` ; pour une baisse de prix, seulement ceux dont le seuil est au prix ou au-dessus, dans
  la même devise. Un index sur le type, l'UGS, la date de notification et la date d'abonnement le sert.
- `reserve($ids, $at, $until)` écrit `$until` dans une colonne nullable `reserved_until` des abonnements actifs qui n'ont
  pas de réservation en cours à `$at`, et renvoie les identifiants que **cet appel** a écrits ; `release()` la vide.
- `save()` laisse telle quelle la réservation d'un abonnement qu'il remplace.
- `markNotified()` fixe la date de notification des identifiants qu'on lui remet, et lève leur réservation.
- `delete()` et `deleteNotifiedBefore()` suppriment des lignes, adresse comprise.

La condition de `reserve()` fait partie de l'instruction, pour que de deux appels en même temps un seul réserve un
abonnement. Une instruction par identifiant dit lesquels ont été écrits :

```php
public function reserve(array $ids, DateTimeImmutable $at, DateTimeImmutable $until): array
{
    return array_values(array_filter($ids, fn (string $id): bool => 1 === $this->connection->executeStatement(
        'UPDATE stock_subscription SET reserved_until = :until
         WHERE id = :id AND notified_at IS NULL AND (reserved_until IS NULL OR reserved_until <= :at)',
        ['id' => $id, 'at' => $at, 'until' => $until],
        ['at' => Types::DATETIME_IMMUTABLE, 'until' => Types::DATETIME_IMMUTABLE],
    )));
}
```

Ici aussi, appelez `SubscriberAlerts` hors d'une transaction, pour que la réservation soit validée avant l'envoi de la
vague.

## Options

- `WavePolicy` : abonnés par unité (2), minimum d'une vague (10), maximum d'une vague (500, au plus 10 000).
- `SubscriberAlerts` : la durée de réservation des abonnements d'une vague (600 secondes, au plus un jour).
- `UnsubscribeTokens` : la clé de signature, de 32 octets ou plus.
- `ReplenishmentRule` : min/max ou quantité fixe, taille du lot.
