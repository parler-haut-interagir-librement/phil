# Usage

Three services do the work: `Buylist` for the prices, `TradeInDesk` for the trade-ins and `PurchaseRegister` for the
register. A seller, the trade-in's `holder`, is named by the application's own identifier, the one its store credit is
kept under.

## The buylist

```php
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;

$cad = Currency::of('CAD');
$buylist->set('BOX-7', Condition::LikeNew, Money::of(2_000, $cad), limit: 2);
$buylist->set('BOX-7', Condition::Good, Money::of(1_500, $cad));

$buylist->offerFor('BOX-7', Condition::Good); // Offer: 15.00 in cash, 18.75 in credit with a bonus of 25 %
$buylist->pricesOf('BOX-7');                  // from the best condition to the worst
$buylist->remove('BOX-7', Condition::Good);    // the shop no longer buys it in that condition
```

A price is above zero: an item the shop does not buy in a condition is left off the buylist. The limit caps the units
of the item one trade-in may bring in that condition.

## A quote

```php
use Phil\TradeInBundle\Domain\ValueObject\Item;

$tradeIn = $desk->quote('customer-42', $cad, [
    Item::of('BOX-7', 'Starter box', Condition::LikeNew, 1),
    Item::of('CARD-123', 'A card', Condition::Good, 3),
]);
$tradeIn->quotedCash(); // the estimate
$tradeIn->validUntil;   // the quote's end, after quote_validity_days
```

Every item must be on the buylist in the condition declared and the currency of the trade-in, within its limit;
otherwise the quote is refused with `InvalidTradeIn`. A trade-in holds 1 to 200 lines of 1 to 10 000 units each.

## The inspection

```php
use Phil\TradeInBundle\Domain\ValueObject\Inspection;

$desk->inspect($tradeIn->id, [
    Inspection::of(0, Condition::Good, 1), // found good, not like new
    Inspection::of(1, Condition::Good, 2), // one card kept by the seller
]);
$offer = $desk->offer($tradeIn->id); // Offer: cash and credit
```

One inspection per line, by its index. The price of each line:

| The quote | The condition found | The unit price |
|---|---|---|
| Valid | The one declared | The quoted price |
| Valid | Another one | The buylist price of that condition, never more than quoted |
| Expired | Any | The buylist price of that condition |
| — | — | Zero for a line of which no unit is accepted |

A condition found that is off the buylist, or more units than its limit, refuses the inspection. An inspection may be
done again until the trade-in is paid or declined.

## The payment

```php
use Phil\TradeInBundle\Domain\ValueObject\SellerIdentity;

$desk->payInCredit($tradeIn->id);

$seller = SellerIdentity::of('Ann Example', 'Driving licence', 'E1234-…', 'staff-7', $checkedAt);
$desk->payInCash($tradeIn->id, $seller);
```

Credit grants the offer's credit through phil/commerce-stored-value-bundle under the key `trade-in:<id>`, with the note
`Trade-in <id>`, then records the payment; retried after a failure, it does not grant twice. With `identity_required:
always`, `payInCredit()` takes the seller's identity too. Cash records the offer's cash: the shop hands it over. A
trade-in of which nothing is accepted is declined, never paid.

Keep of an identity document what the law asks and no more: its kind, and the part of its number it requires.

Once paid, the trade-in goes to the `TradedInStock` service, when one is named, inside the same transaction.

## A decline

```php
$desk->decline($tradeIn->id, 'The seller kept the items');
```

A quoted or inspected trade-in may be declined, with its reason.

## The purchase register

```php
$register->entries(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2027-01-01'));
```

Every trade-in paid in the period whose seller's identity was checked, in the order they were paid: its items, their
condition, what was paid and to whom. How long the register is kept, and who reads it, is the shop's: check the law
that applies where it buys.
