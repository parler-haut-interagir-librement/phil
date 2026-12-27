# Pre-orders

A release is something that comes out later: a book, a deck of cards, the second edition of a game. Until then it is
pre-ordered; when it comes out, its pre-orders are billed.

## A release

```php
$preorders->announce('deck-2', new DateTimeImmutable('2027-03-01'), locksAt: new DateTimeImmutable('2027-02-15'));
```

The key holds 1 to 64 lower-case letters, digits, dots, hyphens or underscores. The expected date is an estimate shown
to the buyers; `postpone()` moves it and dispatches `ReleasePostponed`, so that the application tells the buyers, who
may withdraw. A lock time after the expected date is refused; postponing to a date before the lock brings the lock to
that date.

Once locked, at its lock time or by `lock()`, the release takes no new pre-order and its pre-orders no longer change.
They may still be withdrawn until they are billed, after the release notice too.

## The soft close

The lock is a soft close, shown to the buyers and reversible until the release comes out:

```php
$preorders->scheduleLock('deck-2', new DateTimeImmutable('2027-02-20'));
$preorders->reopen('deck-2', locksAt: new DateTimeImmutable('2027-02-25'));
```

`scheduleLock()` sets, moves, or clears with null, the lock time of a release still open and dispatches
`ReleaseLockMoved`, with the previous lock time; `reopen()` undoes the lock of a locked one, by hand or by time, takes
pre-orders and changes again until the new lock time, or until locked by hand when it is null, and dispatches
`ReleaseReopened`. A new lock time falls after now and at the latest on the expected date. A release out or given up is
neither moved nor reopened.

## The reminders

```sh
bin/console phil:preorders:remind deck-2
```

From `reminder_lead` before the lock time, two weeks by default, `Preorders::remind()` dispatches `LockReminderDue` for
each open pre-order of the release, so that the application reminds the buyer that the pre-order may still change until
then. A buyer is reminded at most once per `reminder_interval`, a week by default, counted from the placement: a buyer
who ordered within the interval is not reminded yet. `stopReminders($orderNumber)` unsubscribes the buyer of the
pre-order; the link in the reminder leads there. A release without a lock time, or locked, reminds no one.

The command reminds in batches until none is due: run it daily, by cron or phil/scheduler-bundle.

## A pre-order

```php
$preorder = $preorders->place($order, 'deck-2', Deposit::share(2_000), deliveredOnPurchase: ['product:deck-2-pdf']);
```

The order is a placed order of phil/commerce-bundle. Each of its lines becomes a line of the pre-order: those named in
`deliveredOnPurchase` may leave at once, the others once the release is out and the order billed. At least one line
waits for the release, an order waits for one release only (one deferred balance per order), and an order holds 100
lines at most. `place()` opens the deferred sale of the order in the core with its pre-order policy: the deposit is due
now, the balance when the release comes out, the goods leave once it is settled.

`place()`, `change()` and `withdraw()` change the deferred sale in the entity manager and write the pre-order at once.
Call them in a transaction of that entity manager, so that both are kept or neither:

```php
$entityManager->wrapInTransaction(
    fn () => $preorders->place($order, 'deck-2', Deposit::share(2_000)),
);
```

`mayDeliver($orderNumber, $reference)` tells the shipping or download code whether a line may leave. An order that is
no pre-order is never held back.

| Step | When | What happens |
|---|---|---|
| `change($order, $deliveredOnPurchase)` | Open, before the lock | The lines follow the order as the buyer changed it |
| `withdraw($orderNumber)` | Open, even locked or noticed | The deferred sale is given up; `PreorderWithdrawn` |
| `release($key)` | Once out | Its notice asked for, then, once confirmed and the notice period over, billed, or lapsed when the deposit was never paid; `PreorderBilled` or `PreorderLapsed`, until confirmed |
| `cancel($key)` | The release given up | Cancelled; `PreorderCancelled`, until confirmed |

## The release

```sh
bin/console phil:preorders:release deck-2 --batch=200
```

`Preorders::release()` brings the release out, once, then handles up to `$limit` of its open pre-orders, the earliest
placed first, and returns their order numbers; each call handles the next ones and returns an empty list once none is
ready. The command calls it until then, and takes up where it stopped when run again.

**A pre-order that fails does not stop the next ones.** The command logs each failure, goes on, then lists what failed
and exits with an error; the next run tries it again. Code that loops over `release()` or `cancel()` itself gives the
same `PreorderFailures` to every call of a run: nothing is thrown for a pre-order, and one that failed is not taken
again in that run.

```php
use Phil\PreordersBundle\Application\PreorderFailures;

$failures = new PreorderFailures();

while ([] !== $preorders->release('deck-2', failures: $failures)) {
}

foreach ($failures->all() as $orderNumber => $failure) {
    // Each one is already in the log.
}
```

Without it, a call handles its whole batch, then throws the first failure.

First the notice of every buyer is asked for: `ReleaseNoticeDue` is dispatched for each open pre-order, and the
application sends the release notice, by phil/notifications-bundle for instance, then confirms it:

```php
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Event\ReleaseNoticeDue;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class TellTheRelease
{
    public function __construct(
        private Preorders $preorders,
        private ReleaseMailer $mailer,
    ) {
    }

    public function __invoke(ReleaseNoticeDue $event): void
    {
        if (null !== $this->preorders->find($event->orderNumber)?->noticedAt()) {
            return;
        }

        $this->mailer->send($event->orderNumber);
        $this->preorders->confirmNotice($event->orderNumber);
    }
}
```

**A balance is called only once the notice of its buyer is confirmed.** `confirmNotice()` starts the notice period; the
pre-orders confirmed at least `notice_period` ago are billed, the others wait, and the command, run again by a scheduled
task once the period is over, bills them. The buyer may withdraw meanwhile. A notice not confirmed after `notice_retry`,
an hour by default, is asked for again by the next run: the listener sends one notice per order number, as above. A
second confirmation changes nothing.

A listener that throws holds back the balance of its own pre-order only: the run goes on, the command fails at the end,
and its next run asks for the failed notices again.

Confirm a notice once it is sent, not once it is queued. With Messenger, the handler of the message confirms. With
phil/outbox-bundle, the listener of `ReleaseNoticeDue` only records an event of the application, which holds the order
number, and the listener the relay tells sends the notice and confirms it: a relay stopped for longer than the notice
period then holds the balances back, where a confirmation at the recording would let them go before the notice.

For each pre-order billed:

- the balance is called in the core (`BalanceCalled`), or nothing remained to pay: the pre-order is billed and its
  waiting lines may leave (`PreorderBilled`);
- the deposit was never paid: the deferred sale is given up and the pre-order lapses (`PreorderLapsed`).

Each pre-order billed, lapsed or cancelled is written with its deferred sale in one transaction of the ORM, which the
bundle flushes itself: both are kept, or neither, and the application flushes nothing after the command. The events of
this bundle are dispatched after the commit. Those of the core, `BalanceCalled` and `DeferredSaleCancelled`, are
dispatched during the transaction: their listeners write to the same database, or send a message through a transport
that joins the transaction, and leave to `PreorderBilled` and `PreorderCancelled` what reaches the outside world. One
that throws undoes the pre-order it was told of, which stays open for the next run, and the command goes on to the next.

Doctrine closes an entity manager whose transaction failed: the bundle resets it, so that the next pre-orders are
written. The entities your listeners loaded before are then detached, and what they had not flushed is lost: load them
again at each event.

Charging the saved payment method when the balance is called, as [below](#the-charge-of-the-balance), and refunding a
withdrawn or cancelled pre-order, are the application's, through the events of the core and of this bundle. `--cancel`
gives the release up and cancels its open pre-orders: see [A release given up](#a-release-given-up). A billed pre-order
stays billed when its release is given up afterwards: its refund goes through the refunds of the core.

## The charge of the balance

The application charges what `Preorders::amountDue()` asks, nothing when the order is already paid, then confirms it:

```php
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Event\PreorderBilled;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class ChargeTheBalance
{
    public function __construct(
        private Preorders $preorders,
        private BalanceCharges $charges,
    ) {
    }

    public function __invoke(PreorderBilled $event): void
    {
        $this->charges->chargeOnce($event->orderNumber, 'preorder-billed-'.$event->orderNumber);
        $this->preorders->confirmBilling($event->orderNumber);
    }
}
```

**A pre-order billed or lapsed is told until it is confirmed.** One not confirmed after `notice_retry`, an hour by
default, is told again by the next run, as is one whose process stopped before its event left. A listener that throws
stops no other pre-order: the command fails at the end, and the next runs tell the failed ones again, once no other is
ready to be billed. Confirm `PreorderLapsed` as well, even with nothing to do for it. Keep the command scheduled: once
it counts no pre-order more than `notice_retry` after the run before, all are confirmed.

The same pre-order may therefore be told twice: when the process stops between the charge and its confirmation, or when
a queue takes longer than `notice_retry`. **Charge once per payment, not once per event.** An order has one balance, so
its order number names the payment: `preorder-billed-` followed by the order number is the same at every try, unlike a
key drawn at each event or made from the time. `BalanceCharges`, a class of yours, hands it to the processor as its
idempotency key.

`Payments::chargeOffSession()` of phil/commerce-bundle takes no such key: each call creates another payment, under
another key. Before calling it, commit a row of your own, unique by this key. When the row is already there, do not
charge: look at the processor for the charge of that order, as its documentation asks after a failure, then confirm, or
charge if there is none. Processors also forget their keys after a while, 24 hours for some: the row protects the buyer
beyond that.

A card the bank declines is not a listener that fails: confirm the pre-order, and ask the buyer for another way to pay.
With Messenger, the handler of the message charges and confirms, not the listener that queues it.

## Two runs at once

Two processes that release the same key at once call each balance once: the pre-order fails in the second one, on the
version of the deferred sale, and that run fails at the end. Both may still dispatch `PreorderBilled`, where the sale
was already paid in full or when they tell it again: run the command once per release, or under a lock of symfony/lock.

## A release given up

```sh
bin/console phil:preorders:release deck-2 --cancel
```

`Preorders::cancel()` gives the release up, once, then cancels its open pre-orders in batches, and dispatches
`PreorderCancelled` for each once it is written. The application refunds what was paid, then confirms it:

```php
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Event\PreorderCancelled;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class RefundTheCancelled
{
    public function __construct(
        private Preorders $preorders,
        private DepositRefunds $refunds,
    ) {
    }

    public function __invoke(PreorderCancelled $event): void
    {
        $this->refunds->refundOnce($event->orderNumber);
        $this->preorders->confirmCancellation($event->orderNumber);
    }
}
```

**A cancellation is told until it is confirmed.** One not confirmed after `notice_retry`, an hour by default, is told
again by the next run with `--cancel`, as is one whose process stopped before its event left. A listener that throws
stops no other pre-order: the command fails at the end, and the next runs tell the failed cancellations again, once
every open pre-order is cancelled. Run the command again, by a scheduled task for instance: once it counts no pre-order
more than `notice_retry` after the run before, every cancellation is confirmed.

The same cancellation may therefore be told twice: when the process stops between the refund and its confirmation, or
when a queue takes longer than `notice_retry`. **Refund once per payment, not once per event**: ask
`Payments::refund()` of phil/commerce-bundle with a key that every try of this refund shares, such as
`preorder-cancelled-` followed by the payment's id, which the gateway hands to the processor as its idempotency key.
Without such a key, keep a row of your own, unique by order number, in the transaction that records the refund. With
Messenger, the handler of the message refunds and confirms, not the listener that queues it.

`PreorderWithdrawn` is not told again: call `withdraw()` in a transaction, as [above](#a-pre-order), and a listener that
throws leaves the pre-order open, for the buyer to try again.

## The price guarantee

The total of the order when it is placed is the announced total, kept with the pre-order as the price guaranteed
(`announcedTotal()`). **The lowest total holds only for what was already ordered**: a change the buyer makes before the
lock lowers the price guaranteed when what they had ordered now costs less, and what they add, a new line or more units
of a line, is added to it at its price then.

What a change adds is its share of the new total, taxes and other adjustments included: the order's total times the
added units' part of the items' total, rounded down. A guarantee of 20.00 for two boxes at 10.00, raised to 12.00 before
a third is added, becomes 20.00 + 12.00 = 32.00, not 36.00; had the price dropped to 9.00, it would become 27.00.
Removing a line or units lowers the guarantee only when the order then costs less than it.

The guarantee is handed to the deferred sale of the core (`DeferredSales::guaranteePrice()`), which applies it itself,
as a discount on the order already placed: `DeferredSales::amountDue()` never asks more than the guaranteed price less
what was paid, whatever the order costs later (shipping or taxes recalculated, a price raised after the lock), and the
sale is settled once its payments reach that price. `DeferredSale::guaranteeDiscount($total)` gives what the guarantee
takes off, for the receipt. `Preorders::amountDue($order)` asks what the core asks; an order that costs less asks less.
The deposit is fixed when the pre-order is placed, and never above the guaranteed price.
