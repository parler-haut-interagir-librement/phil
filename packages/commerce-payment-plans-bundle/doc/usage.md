# Usage

Every method takes the moment it acts at: no class reads the clock.

## Offering a plan

At checkout, `PaymentPlans::offers($order, $now)` gives the terms offered for the order: in its currency, its total at
least their minimum, with two instalments or more before their deadline. `preview($order, $terms, $now)` gives the
schedule the buyer accepts: each `Instalment` with its position, amount and due date. A total too small to put at least
one cent in each instalment is not offered the plan.

For 100.00 CAD in three monthly instalments, the schedule is 33.34, 33.33 and 33.33: the cents left over go to the
first instalments, and the same total always gives the same schedule. Opened on 31 January, the instalments fall on 31
January, the last day of February and 31 March.

## Opening it

`open($order, $terms, $now)` opens the plan on a placed order and a deferred sale of `phil/commerce-bundle`: its deposit
is the first instalment, its stock is committed from the order, and its goods leave only once it is settled. The
application then takes the first instalment as it takes any payment of the order, and hands the order back.

The buyer accepts in one request and the plan opens in another: near a deadline, the schedule may lose an instalment in
between. Keep the amounts shown, and give them as `$accepted`, a list of `Money`; when the schedule has changed, `open()`
throws `PaymentPlanRefused`, nothing is opened, and the new schedule is shown to the buyer:

```php
$entityManager->wrapInTransaction(static function () use ($paymentPlans, $order, $now, $accepted): void {
    $paymentPlans->open($order, 'three_months', $now, $accepted);
});
// the buyer pays $paymentPlans->amountToCharge($order, $now) at checkout, then:
$entityManager->wrapInTransaction(static fn () => $paymentPlans->recordPayments($order, $now));
```

**Every call that changes a plan runs in a transaction** that also flushes the ORM, as above: `open()`,
`recordPayments()`, `lapse()` and `cancel()`. The plan is written at once and its deferred sale at the flush; apart, a
failed flush would leave a plan without the sale that holds its goods back. The store refuses a write outside a
transaction, and `phil_commerce_payment_plans.connection` is the connection of the entity manager.

The events are dispatched inside that transaction: send emails from an asynchronous message, or once it is committed.

A plan changed by another request since it was read gives `PaymentPlanChanged`: the transaction rolls back, and the call
is made again.

An order has one deferred sale: an order already deferred otherwise — a pre-order — is refused.

## Charging the instalments

A scheduled task charges the plans due from the buyer's stored payment method, once a day at most, since a declined
plan stays due:

```php
foreach ($charges->awaiting() as $paymentId) {
    $charges->finish($paymentId); // a charge the last run left without an answer
}

foreach ($paymentPlans->due($now) as $plan) {
    $order = $orders->find($plan->orderNumber);
    $amount = $paymentPlans->amountToCharge($order, $now);

    if ($amount->isPositive()) {
        $charges->charge($order->number, $savedMethod, 'plan-'.$now->format('Y-m-d'), $now, $amount);
    }
}
```

`$charges` is `OffSessionCharges` of phil/commerce-bundle, which commits each payment before the processor is asked, and
charges once per key. `amountToCharge()` leaves out the payments the processor has not settled yet, one whose answer was
lost among them: a task run again charges nothing twice, and the next run takes that charge up. Run the task outside
any transaction. An exception closes the entity manager: hand each order to a message of its own, so that one does not
hold the others back.

The outcome comes with the processor's notification: call `recordPayments($order, $now)` when the payment is captured,
`recordDecline($order->number, $now)` when it failed, or when `charge()` or `finish()` gives it back failed. Do not
charge a plan one of whose payments is disputed with the bank before a person has looked at it.

`recordPayments()` reads what the order's payments hold: each instalment they now cover is paid, and the plan is
completed once they cover the total, settling the deferred sale so that `DeferredSales::mayFulfil()` lets the goods
leave. A payment larger than asked pays the next instalments early; a refund makes the instalments it uncovers due
again; one whose date is past then has a whole correction period, from the moment the refund is recorded.

## Declines and defaults

`recordDecline()` dispatches `InstalmentDeclined` with the end of the correction period: the instalment's due date and
the plan's grace days. A decline does not move it. The same task calls `lapse()`, one plan per transaction:

```php
do {
    $lapsed = $entityManager->wrapInTransaction(static fn (): array => $paymentPlans->lapse($now, 1));
} while ([] !== $lapsed);
```

Each plan still unpaid after its correction period defaults, its deferred sale is cancelled and its goods released. A
plan with a payment under way waits for its outcome: give up the payments left at the processor's page with
`Payments::abandonStale()` of commerce. What was paid is the application's
to refund or keep, as its conditions of sale say.

## Cancelling and freezing

`cancel($orderNumber, $now)` gives the plan and its deferred sale up.

The order of a plan is frozen: the schedule was computed on its total. The freeze starts when `open()` stores the plan,
before the first instalment is paid, and ends when the plan completes, defaults or is cancelled. In between,
`isFrozen()` is true, and `phil/commerce-bundle` refuses to reopen the order or to change it: `OrderLocked`, or
`OrderChangeRefused` for a change prepared before. Paying the order and cancelling it stay open. A refund that uncovers
an instalment of a completed plan does not freeze the order again. An order has one plan: to change it, cancel the plan
first; another plan cannot be opened on it.

## Layaways and deposits

A layaway at the counter is a plan whose first instalment is the deposit, with terms of its own; a reseller's deposit
with the balance asked later is a plan of two instalments.
