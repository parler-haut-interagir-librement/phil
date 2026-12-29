# Subscriptions

A subscription holds one subscriber to one offer. **Each period is paid by an order of the core**: the module places
the order, the application stores it and takes its payment through the core, then tells the subscription how the
payment went.

## States

| State | Access | Reached by |
|---|---|---|
| `Pending` | No | Subscribing to a paid offer without trial |
| `Trialing` | Yes | Subscribing to an offer with a trial |
| `Active` | Yes | Subscribing to a free offer; a period paid |
| `PastDue` | As its offer's dunning stages say: every feature by default ([dunning.md](dunning.md)) | A renewal's payment failed, or never came for `unpaid_after_days`; it is being retried |
| `Ended` | No | Cancelled and its period over; the last retry failed; past due longer than `end_past_due_after_days`; cancelled while pending or past due; pending longer than `abandon_pending_after_days` |

## The loop the application keeps

```php
use Phil\CommerceSubscriptionBundle\Application\Subscriptions;
use Phil\CommerceSubscriptionBundle\Domain\Exception\SubscriptionRefused;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;

// When the subscriber subscribes
$subscription = $subscriptions->subscribe($accountId, 'pro', $clock->now());

// Once in a while, from a scheduled command
$refused = static fn (Subscription $subscription, SubscriptionRefused $refusal) => $logger->error($refusal->getMessage(), ['subscription' => $subscription->id]);

foreach ($subscriptions->sweep($clock->now(), $refused) as $due) {
    $order = $subscriptions->order($due, $orderNumbers->next(), $taxZoneOf($due->subscriber), $clock->now());
    $orders->add($order);                                  // the core's OrderRepository
    [$payment, $start] = $payments->start($order, 'card', $clock->now());
}
$entityManager->flush();

// When the core applied the payment's notification
$subscriptions->paid($subscription, $order->number, $clock->now());          // or
$subscriptions->paymentFailed($subscription, $order->number, $clock->now());
```

- **`sweep(at, refused, limit)`** ends the pending subscriptions older than
  `phil_commerce_subscription.abandon_pending_after_days` (7 by default) — signed up and never paid —, ends those
  cancelled at the end of a period now over, gives up the orders [left unpaid](#an-order-left-unpaid), renews the free ones without an order — a trial whose subscriber
  changed to a free tier included —, and returns those whose period must be ordered: pending ones that await no
  order yet, and trials or periods over.
  - Each kind is read by a query of its own; a pending subscription that already awaits its first payment is not
    read at all until it is paid, fails for good or is abandoned.
  - **One subscription the sweep cannot handle never stops the others**: its `SubscriptionRefused` — its offer
    gone, a state it refuses — is handed to the `refused` callable, when given, and the sweep goes on.
  - `limit` caps each of the four kinds, for a sweep run in batches; what is left is read by the next run.
- **`order(subscription, number, taxZone, at)`** places an order of the core with one line `subscription:<id>` —
  the next period of that subscription at its renewal tier, the tier changed to if any — at the tier's current price,
  taxed by the core in the zone given, and records it as awaited. The line sells the tier even once it is withdrawn
  from sale, and only while the subscription awaits no order. A subscription that is not due is refused before
  anything is placed.
- **`paid(subscription, orderNumber, at)`** starts the first period, or adds the next one; a change of tier takes
  effect. A payment of another order than the awaited one is refused.
- **`paymentFailed(subscription, orderNumber, at)`** keeps a pending subscription waiting for another try; a trial
  or a renewal becomes past due, and ends after `phil_commerce_subscription.payment_attempts` failures (3 by
  default), or at once when the subscriber cancelled while the payment was in flight. Each retry is a new payment
  of the same order, through the core.
- Nothing is committed by `Subscriptions`: the application commits its unit of work.

## An order left unpaid

A subscriber who leaves the payment page often produces no notification at all: `paymentFailed()` is never called.
The sweep bounds that wait, so schedule it at least once a day.

| Awaited | After `unpaid_after_days` (7 by default) | Then |
|---|---|---|
| A renewal, or the first period after a trial | Counts as one failed payment: past due, `SubscriptionPaymentFailed` dispatched | Ends after `end_past_due_after_days` (30 by default) past due, with `SubscriptionEnded` for `PaymentFailed` |
| The same, once cancelled or with `payment_attempts` at 1 | Ends at once | — |
| A change of tier | The change is dropped, without an event; the subscription keeps its tier | Its renewal comes due as usual, or it ends if it was cancelled |

- **What the subscriber sees**: until the first delay, nothing changes. Past due, they keep what their offer's
  [dunning stages](dunning.md) leave them, every feature by default. Once ended, they have no feature left.
- **Telling the subscriber is the application's part**: a listener of `SubscriptionPaymentFailed` writes to them that
  the renewal is unpaid, how to pay it and when the access ends, `end_past_due_after_days` after `occurredAt()`; a
  listener of `SubscriptionEnded` tells them it ended.
- **A late payment still counts** while the subscription is past due: its order is still awaited, and `paid()` grants
  the period. The core's `OrderExpiry`, when scheduled, cancels an unpaid order after 24 hours, and a cancelled order
  can no longer be paid: raise `phil_commerce.order_expiry.unpaid_hours`, or the delay of the channel, to leave the
  time to pay.
- **A transfer follows the same delays.** One that arrives after its change of tier was dropped, or after the
  subscription ended, is refused by `paid()`: refund it through the core.
- **Money captured or held is never dropped**: the sweep leaves the subscription as it is and hands `refused` a
  `SubscriptionRefused`, since the application never called `paid()`. The first period of a subscription follows the
  same rule.
- **A charge without the buyer is waited for** until its outcome is known: the bank still settles it, or its answer was
  lost. The sweep hands `refused` a `SubscriptionRefused` meanwhile; `OffSessionCharges::finish()` takes up the one whose
  answer was lost.

## Periods

- **A trial paid early** starts its first period when the trial ends; paid later, when the payment comes.
- **A renewal paid a few days late** does not move the next end: periods are counted from the anchor
  ([offers.md](offers.md#periods)).
- **A tier of another period** — monthly to yearly — starts where the last period paid ends.

## Cancelling and changing tier

| Call | Effect |
|---|---|
| `cancel(subscription, at)` | Active or trialing: ends at the end of the paid period, and is no longer due. Pending or past due: ends now. Ended: refused |
| `resume(subscription)` | Takes a cancellation back before the period ends |
| `changeTo(subscription, offerCode)` | The tier the next period is ordered at, within the family; the current tier takes a change back. Refused for another family, another currency, a withdrawn tier, an ended subscription or one awaiting a payment |
| `changeNow(subscription, offerCode, number, taxZone, at)` | The tier changed now, on an order of its own, the unused part of the period credited; refused before the last of several periods paid — see [Changing tier at once](proration.md) |

**Cancelling while the next period's order awaits its payment** leaves the outcome to that payment, so that no
money is captured for nothing: paid, the period is granted — the subscriber keeps what they paid for — and the
subscription ends at its end; failed, it ends at once. The sweep does not end a cancelled subscription while an
order is awaited, until it is [left unpaid](#an-order-left-unpaid) for too long. An application that wants no charge at
all cancels the order's payment through the core (`Payments::abandon()`, or the processor), then calls
`paymentFailed()`. A charge without the buyer whose answer was lost is taken up first, by `OffSessionCharges::finish()`:
`abandon()` refuses it, since it may have taken the money.

## Events

With an event dispatcher — `event_dispatcher`, when the application has one —, `Subscriptions`, `Gifts` and
`PriceIncreases` dispatch a `Domain\Event\SubscriptionEvent` for each of these facts, by its class. Each carries the
subscription's id, the subscriber, the tier it is at and the moment; a listener — an activity feed, a mailing, a
loyalty programme — reads what else it needs from its own store.

| Event | When | Also carries |
|---|---|---|
| `SubscriptionStarted` | `subscribe()`, or a gift redeemed | `state`: pending, trialing, or active when free or given |
| `SubscriptionRenewed` | A period added: paid by its order — the first one too —, or free at the sweep; a change of tier to another period | `periodsPaid`, `periodEnd`, `orderNumber` (`null` when free) |
| `SubscriptionPaymentFailed` | A failed payment of a period, or one that never came; not that of a change of tier, which only gives the change up | `orderNumber`, `failedPayments` since the last payment |
| `SubscriptionEnded` | Cancelled now, or at the sweep once the period paid is over; payments exhausted; never paid | `reason`: `SubscriptionEnding::Cancelled`, `PaymentFailed` or `Abandoned` |

**They are dispatched before the application flushes**: a listener that must act only once the change is stored —
sending an email — defers its work until the application has committed, by a Messenger message for instance. A step
the sweep refuses dispatches nothing. A subscription cannot be paused yet, so no event tells a pause.

## Storage

With DoctrineBundle, a subscription is one row of `phil_commerce_subscription`.

| Column | Type | Holds |
|---|---|---|
| `id` | `CHAR(36)`, primary key | A time-ordered UUID (v7) |
| `subscriber` | `VARCHAR(255)`, indexed | The application's id of the subscriber |
| `payer` | `VARCHAR(255)`, nullable | Who pays the renewals when it is not the subscriber: the buyer of a gift |
| `family`, `offer`, `next_offer` | `VARCHAR(64)` | The family, the current tier, the tier changed to |
| `state` | `VARCHAR(16)`, indexed with `period_end` | The state |
| `anchor`, `period_end` | `DATETIME`, nullable | The anchor of the periods, the end of the trial or of the last period paid |
| `periods_paid`, `periods_since_anchor` | `INTEGER` | Periods paid in all, and since the anchor |
| `period_unit`, `period_count` | `VARCHAR(8)`, `SMALLINT` | The period last paid |
| `cancel_at_period_end` | `BOOLEAN` | Cancelled, ending at the period's end |
| `awaited_order` | `VARCHAR(64)`, nullable | The order of the core whose payment is awaited |
| `failed_payments` | `SMALLINT` | Failures since the last payment |
| `unpaid_since` | `DATETIME`, nullable | Since when the awaited order is unpaid; empty once it is paid or its payment failed |
| `past_due_since` | `DATETIME`, nullable | The first failure of the renewal past due, which its offer's dunning stages count from |
| `created_at`, `ended_at` | `DATETIME` | When it started, and ended |
| `version` | `INTEGER` | Moved on by each write |

The columns of an immediate change and of the credit are described in [Changing tier at once](proration.md#storage),
those of a price kept through an increase in [Price increases](price-increases.md#storage).
