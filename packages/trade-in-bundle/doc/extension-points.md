# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Take paid items into stock | Implement `Phil\TradeInBundle\Application\Port\TradedInStock` and name it in `stock` |
| Grant the credit another way | Alias `Phil\TradeInBundle\Application\Port\CreditPayout` to your own service |
| Keep trade-ins or the buylist elsewhere | Alias `Phil\TradeInBundle\Domain\Repository\TradeInRepository` or `BuylistRepository` to your own service, with a `TradeInTransactions` of its store |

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

Which SKU a used item in a condition is stocked under, and at which cost when it was paid in credit, is the
application's. The call runs in the transaction of the payment: an exception rolls the payment back.

## `CreditPayout`

The default, `StoreCreditPayout`, grants a store credit of phil/commerce-stored-value-bundle. Another one must grant
nothing more when asked again under the same idempotency key.
