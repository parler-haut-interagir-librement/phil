# Struck prices

A page that shows a reduced price may strike through the price it replaces — but only a price the shop actually
charged. Quebec's Consumer Protection Act and Canada's Competition Act forbid a reduction measured from a price nobody
paid: a suggested retail price, a price announced for later, a price charged for a day to inflate the saving.
`StruckPrices` answers, for the price a page shows, which price to strike through beside it, or none.

```php
use Phil\CommerceCatalogBundle\Application\StruckPrices;

$struck = $struckPrices->of($product, $priceShown, $clock->now(), reducedSince: $blackFriday->startsAt);

if (null !== $struck) {
    // show $struck->price struck through, charged from $struck->chargedFrom until $struck->chargedUntil
}
```

## The reference price

A `ReferencePrice` is a price the shop charged and the period it charged it: `price`, more than zero; `chargedFrom`,
included; `chargedUntil`, excluded, after `chargedFrom`. A product holds one of two kinds.

| Source | How the product learns it |
|---|---|
| Its base price, until a reduction started | `basePriceUntil($reducedSince)`: the base price, charged from `pricedSince()` until the reduction — a price book, a promotion — started. `null` when the start of the base price is unknown or not before the reduction |
| The last price before its base price | `referencePrice()`: recorded by `reprice($price, $at)`, dated, from the price it replaces; or kept from the shop's own records by `recordReferencePrice(ReferencePrice)` |

| Member of `Product` | Rule |
|---|---|
| `create(..., ?DateTimeImmutable $pricedSince)` | Since when the price is charged; `null` when unknown |
| `reprice(Money, ?DateTimeImmutable $at)` | Dated, records the price it replaces as the reference price, charged from `pricedSince()` until `$at`, and dates the new price from `$at`; a moment before `pricedSince()` is refused. The same price, dated, only dates a price whose start was unknown. Undated, the start of the new price is unknown, and the reference price already recorded stays |
| `pricedSince()` | Since when the base price is charged; `null` when unknown |
| `referencePrice()`, `recordReferencePrice(?ReferencePrice)` | The last price charged before the base price; in the product's currency; `null` forgets it |
| `basePriceUntil(DateTimeImmutable $reducedSince)` | The base price as a reference price, until the reduction started |

A price charged for no time at all — repriced at the moment it was set —, or a free price, is no reference: the one
recorded before stays. **A suggested retail price is never a reference**: nobody paid it at the shop.

## Which price is struck through

`strike(Money $shown, ?ReferencePrice $reference, DateTimeImmutable $at)` strikes the reference through only when every
rule holds; otherwise the page shows its price alone.

| Rule | Why |
|---|---|
| Higher than the price shown, in its currency | A struck price that is not above says nothing true |
| Charged until `$at` at the latest | A price still to come was never charged |
| Charged for `minimum_days` at least, 180 by default, within the `window_days` before `$at`, 365 by default | A price charged for a day only inflates the saving, and a price left long ago is not the ordinary price any more |

`of(Product|ListedProduct, Money $shown, DateTimeImmutable $at, ?DateTimeImmutable $reducedSince)` tries the base
price until the reduction started, when the page gives that start, then the reference price recorded: the first one
`strike()` keeps. A list gives the `ListedProduct` that `ProductListing` read: it carries `pricedSince` and
`referencePrice` from the product's row, and `basePriceUntil()`, so the same price is struck through beside it without
loading the entity.
The days come from the configuration ([configuration.md](configuration.md)): 1 or more, and the window as long as the
minimum at least. The defaults are the time test of the Competition Bureau's guidelines on ordinary selling prices: a
price charged in good faith for six months within the twelve before the price shown. A shop that holds to a stricter
rule sets its own days.

## schema.org

`ProductSchema::of(..., struck: $struck)` adds the price struck through to the `Offer` as a
`UnitPriceSpecification` of type `https://schema.org/StrikethroughPrice`. Give it only what `StruckPrices` returned:
the search engines that read it hold the shop to the same rules.

## Storage

Four nullable columns of `phil_commerce_catalog_product`: `priced_since`, `reference_charged_from` and
`reference_charged_until`, of type `datetime_utc_immutable`, and `reference_price`, a `BIGINT` in minor units of the
product's currency. A table created before 0.1.4-alpha gains them, null for the existing rows: their products strike
nothing through until a dated reprice, or a reference from the shop's records, gives them a price actually charged.
