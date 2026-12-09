# Price increases

A price raised on an offer applies at once to whoever subscribes from then on. **Its current subscribers keep the
price they pay until they are told**, and the increase applies to each of them no sooner than the notice allows; they
may refuse it, which cancels their subscription without charge. The defaults follow section 11.2 of Québec's Consumer
Protection Act: a written notice at least 30 and at most 90 days before the change, and 30 days after it to refuse it.
Each shop checks the law where it sells, and sets the [configuration](#configuration) accordingly.

`Application\PriceIncreases` holds the steps; the application sends the notices.

## Announcing an increase

```php
use Phil\CommerceSubscriptionBundle\Application\PriceIncreases;
use Phil\Money\Currency;
use Phil\Money\Money;

$owed = $priceIncreases->announce('pro', Money::of(1_299, Currency::of('CAD')), new DateTimeImmutable('2027-03-01 00:00 UTC'), $clock->now());
$entityManager->flush();
```

- **The moment it takes effect** falls between the minimum and the maximum notice from now, 30 and 90 days by default;
  otherwise `announce()` throws `InvalidValue` and changes nothing.
- **Only a higher price** in the offer's currency is an increase; a lower price is set with `Offer::reprice()`, and
  applies to everyone at their next order.
- **The offer is repriced at once**: a new subscriber pays the new price from the start, since that is the price they
  agree to.
- **Each subscription renewing at the offer keeps its price**: those not ended whose current tier, or the tier changed
  to at the next renewal, is the offer. A lower price kept from an earlier increase stays. `announce()` returns how
  many subscribers are now owed a notice.

## Sparing current subscribers

```php
$priceIncreases->spareCurrentSubscribers('pro', Money::of(1_299, Currency::of('CAD')));
```

The offer is repriced for new subscribers only: each current subscriber keeps the price they pay **for good**, and is
owed no notice. A later increase leaves them alone.

## Sending the notices

```php
foreach ($priceIncreases->awaitingNotice(100) as $subscription) {
    $notice = $priceIncreases->noticeFor($subscription, $clock->now());
    $mailer->send(/* the notice, to $notice->payer ?? the subscriber's address */);
    $priceIncreases->noticeSent($subscription, $clock->now());
}

$entityManager->flush();
```

`noticeFor()` says what the notice tells the subscriber if sent now; `noticeSent()` records that it was. A notice is
sent once per increase: asked again, or for a subscription owed none, both throw `SubscriptionRefused`.

| `PriceNotice` | Holds |
|---|---|
| `subscription`, `subscriber` | The subscription and its subscriber, as the application named them |
| `payer` | Who pays the renewals when it is not the subscriber — the buyer of a gift —, who is told instead |
| `offerCode` | The offer raised |
| `currentPrice`, `newPrice` | The price the subscriber pays, and the new one |
| `risesAt` | When the new price applies to them |
| `refuseBy` | Until when they may refuse it and cancel without charge |

Under section 11.2, the notice is written clearly and legibly, and holds only the new clause and the former one — here
the two prices —, the date the change takes effect, and the subscriber's right to refuse it and cancel without charge
until `refuseBy`.

## When the new price applies

**The new price applies once the announced moment has come and the minimum notice has passed since the notice was
sent**: told on 10 February of an increase announced for 1 March, the subscriber pays the old price until 12 March.
`risesAt` is that moment. The first order `Subscriptions::order()` places from then on is at the new price, and gives
the kept price up. **Never told, a subscriber never pays the new price**, whatever the announced moment.

A second increase announced before the first applies keeps the oldest price, and owes a new notice: the first one
may still be refused until its own time runs out.

## Refusing an increase

```php
$priceIncreases->refuse($subscription, $clock->now());
```

From the notice until `refuseBy`, the subscriber may refuse the increase: the subscription is cancelled at the end of
its paid period — at once when past due — and is not renewed unless resumed. The subscriber's features are read again.
After `refuseBy`, or for a subscription told nothing, `refuse()` throws `SubscriptionRefused`. Cancelling stays open
at any time, increase or not.

## What else gives the kept price up

- **A change to another tier**, once it takes effect — at the renewal, during a trial, or paid at once —, gives up the
  price kept at the former tier.
- **A lower price set since** with `Offer::reprice()` is paid rather than the price kept.
- **An ended subscription** keeps nothing, and is owed no notice.

## Configuration

```yaml
phil_commerce_subscription:
    price_increases:
        minimum_notice_days: 30   # the default
        maximum_notice_days: 90   # the default
        refusal_days: 30          # the default
```

| Key | Type | Default | Effect |
|---|---|---|---|
| `price_increases.minimum_notice_days` | int, 0 to 365 | `30` | How many days at least separate the notice from the increase |
| `price_increases.maximum_notice_days` | int, 0 to 365, no less than the minimum | `90` | How many days at most an increase is announced ahead |
| `price_increases.refusal_days` | int, 0 to 365 | `30` | How many days after it applies the subscriber may still refuse the increase |

## Storage

The price kept and the notice live on the subscription's row of `phil_commerce_subscription`. Every column is nullable
or has a default, so the migration that adds them to an existing table leaves its rows as they are.

| Column | Type | Holds |
|---|---|---|
| `kept_price` | `BIGINT`, nullable | The price kept, in minor units of the subscription's currency |
| `kept_price_offer` | `VARCHAR(64)`, nullable | The offer whose increase it is kept through |
| `price_increase_at` | `DATETIME`, nullable | When the increase takes effect at the earliest; `NULL` while kept for good |
| `price_notice_owed` | `BOOLEAN`, default false | Whether the subscriber is still to be told |
| `price_notice_at` | `DATETIME`, nullable | When the subscriber was told of the last increase |
| `price_rises_at` | `DATETIME`, nullable | When that increase applies to them; kept after, for the time they may refuse it |

`Application\Contract\PriceIncreaseRepository` reads the subscriptions an increase concerns and those owed a notice;
`Infrastructure\Doctrine\DoctrinePriceIncreaseRepository` is its Doctrine adapter.
