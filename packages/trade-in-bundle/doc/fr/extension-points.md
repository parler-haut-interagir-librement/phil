<!-- phil-dev source-sha256=c9ce545d824a0f1cd1c3f9b0a57c1a9fb6c29141355b7d0d05c5d5913d33c6e9 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Entrer en stock les articles payés | Implémentez `Phil\TradeInBundle\Application\Port\TradedInStock` et nommez-le dans `stock` |
| Accorder le crédit autrement | Créez un alias de `Phil\TradeInBundle\Application\Port\CreditPayout` vers votre propre service |
| Garder les reprises ou la liste de rachat ailleurs | Créez un alias de `Phil\TradeInBundle\Domain\Repository\TradeInRepository` ou `BuylistRepository` vers votre propre service, avec un `TradeInTransactions` de son stockage |

## `TradedInStock`

```php
use Phil\TradeInBundle\Application\Port\TradedInStock;
use Phil\TradeInBundle\Domain\Model\TradeIn;

final class UsedStock implements TradedInStock
{
    public function receive(TradeIn $tradeIn, DateTimeImmutable $at): void
    {
        foreach ($tradeIn->lines() as $line) {
            // $line->accepted units of $line->sku in $line->inspectedCondition, bought at $line->unitCash.
        }
    }
}
```

Sous quel SKU un article usagé dans un état est stocké, et à quel coût quand il a été payé en crédit, relève de
l'application. L'appel se fait dans la transaction du paiement : une exception annule le paiement.

## `CreditPayout`

Celui par défaut, `StoreCreditPayout`, accorde un crédit en magasin de phil/commerce-stored-value-bundle. Un autre ne
doit rien accorder de plus quand on le lui redemande sous la même clé d'idempotence.
