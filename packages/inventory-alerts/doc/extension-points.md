# Extension points

The library is in its `0.x` releases: the ports, the value objects and the exceptions may change in a minor release,
said in the changelog. They are meant to be stable from `1.0`.

## Ports

| Port | Implemented by | Does |
|---|---|---|
| `Contract\StockLevelSource` | an adapter to the stock records | gives the level of a SKU at a location |
| `Contract\LowStockThresholds` | the application | gives the low-stock threshold of a SKU at a location |
| `Contract\LowStockStateStore` | a table or a cache of the application | keeps the situation last told to the staff |
| `Contract\StaffNotifier` | the application's mail or notifications | sends a digest to the staff of a location |
| `Contract\SubscriptionStore` | a table of the application | keeps the subscriptions, in order |
| `Contract\SubscriberNotifier` | the application's mail | sends a wave of alerts, with the unsubscription links |
| `Contract\SellableSkus` | an adapter to the catalogue, optional | says whether a SKU is on sale, before any alert about it |

## The stock source

`StockLevelSource::level()` returns a `StockLevel` — on hand, reserved, on order — or null when the location never
held the SKU. An adapter to a stock bundle that keeps its levels by SKU and location, such as
`phil/commerce-logistics-bundle`, maps one level to another; the library never depends on that bundle.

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

The movements given to `LowStockMonitor::record()` come from the same records: each written movement becomes a
`StockMovement` with its identifier, SKU, location, change and date, after the transaction that wrote it.

## The low-stock state

`LowStockStateStore` keeps one row per SKU and location told, in a table with a primary key on both. `situation()` reads
it. `change($sku, $location, $from, $to)` writes `$to` only if the row still says `$from`, and returns whether it did: of
two calls at once, one wins and tells the staff. Null stands for no row. Read then write is not enough: the condition is
part of the statement.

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

Commit it before the digest is sent: call `record()` outside a transaction.

## The notifiers

`StaffNotifier::notify()` sends one `LowStockDigest`; `SubscriberNotifier::notify()` sends one `Wave`. Either may
send at once or hand the work to a queue. A message put on a queue carries identifiers only: the location and the
movement identifiers of a digest, the subscription identifiers of a wave, read back by the handler. An address never
travels in a message.

A subscriber notifier builds each message from the subscription: the SKU, the kind, the new price of a price drop,
and the unsubscription link from `Subscriptions::unsubscribeToken()`, in the body and in the `List-Unsubscribe` and
`List-Unsubscribe-Post` headers, in the subscription's `locale`, or the shop's default language when it has none. It
adds nothing else to the address's history.

## The catalogue

`SellableSkus::isSellable()` says whether a SKU is offered and orderable now, where the alerts send the customer. With
`phil/commerce-catalog-bundle`, an adapter reads the product's offer in the channel of the alerts; the library never
depends on that bundle.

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

## The subscription store

`SubscriptionStore` keeps what a `Subscription` holds and nothing more: identifier, kind, SKU, address
(`EmailAddress::toString()`), subscription date, threshold amount and currency, notification date, and locale (up to 35
characters, nullable). The identifier is a
UUID v7 of 36 characters, or 32 hexadecimal characters for a subscription made before 0.1.2.

- `save()` inserts or replaces by identifier; `find()` and `findActive()` read one.
- `active()` returns the active subscriptions of a kind and SKU **ordered by subscription date then identifier**, at
  most `$limit`; for a price drop, only those whose threshold the price is at or below, in the same currency. An index
  on kind, SKU, notification date and subscription date serves it.
- `reserve($ids, $at, $until)` writes `$until` in a nullable `reserved_until` column of the active subscriptions that
  have no reservation running at `$at`, and returns the identifiers **this call** wrote; `release()` empties it.
- `save()` leaves the reservation of a subscription it replaces as it is.
- `markNotified()` sets the notification date of the identifiers it is given, and lifts their reservation.
- `delete()` and `deleteNotifiedBefore()` delete rows, address included.

The condition of `reserve()` is part of the statement, so that of two calls at once one alone reserves a subscription.
One statement per identifier says which ones were written:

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

Here too, call `SubscriberAlerts` outside a transaction, so that the reservation is committed before the wave is sent.

## Options

- `WavePolicy`: subscribers per unit (2), minimum of a wave (10), maximum of a wave (500, at most 10,000).
- `SubscriberAlerts`: how long a wave's subscriptions are reserved (600 seconds, at most a day).
- `UnsubscribeTokens`: the signing key, 32 bytes or more.
- `ReplenishmentRule`: min/max or fixed quantity, pack size.
