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

`mayDeliver($orderNumber, $reference)` tells the shipping or download code whether a line may leave. An order that is
no pre-order is never held back.

| Step | When | What happens |
|---|---|---|
| `change($order, $deliveredOnPurchase)` | Open, before the lock | The lines follow the order as the buyer changed it |
| `withdraw($orderNumber)` | Open, even locked or noticed | The deferred sale is given up; `PreorderWithdrawn` |
| `release($key)` | Once out | Noticed, then billed, or lapsed when the deposit was never paid |
| `cancel($key)` | The release given up | Cancelled; `PreorderCancelled` |

## The release

```sh
bin/console phil:preorders:release deck-2 --batch=200
```

`Preorders::release()` brings the release out, once, then handles up to `$limit` of its open pre-orders, the earliest
placed first, and returns their order numbers; each call handles the next ones and returns an empty list once none is
ready. The command calls it until then, and takes up where it stopped when run again.

First every buyer is told: each open pre-order is marked noticed and `ReleaseNoticeDue` is dispatched, so that the
application sends the release notice, by phil/notifications-bundle for instance. No balance is called while a buyer of
the release is still to be told, and a pre-order is never billed without its notice. Then the pre-orders noticed at
least `notice_period` ago are billed; the others wait, and the command, run again by a scheduled task once the period
is over, bills them. The buyer may withdraw meanwhile. For each pre-order billed:

- the balance is called in the core (`BalanceCalled`), or nothing remained to pay: the pre-order is billed and its
  waiting lines may leave (`PreorderBilled`);
- the deposit was never paid: the deferred sale is given up and the pre-order lapses (`PreorderLapsed`).

Charging the saved payment method when the balance is called, and refunding a withdrawn or cancelled pre-order, are
the application's, through the events of the core and of this bundle. `--cancel` gives the release up and cancels its
open pre-orders the same way. A billed pre-order stays billed when its release is given up afterwards: its refund goes
through the refunds of the core.

Two processes that release the same key at once call each balance once, the core refusing a second call, but may both
dispatch `PreorderBilled`: run the command once per release, or under a lock of symfony/lock.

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
