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
They may still be withdrawn until it comes out.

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
| `withdraw($orderNumber)` | Open, even locked | The deferred sale is given up; `PreorderWithdrawn` |
| `release($key)` | Once out | Billed, or lapsed when the deposit was never paid |
| `cancel($key)` | The release given up | Cancelled; `PreorderCancelled` |

## The release

```sh
bin/console phil:preorders:release deck-2 --batch=200
```

`Preorders::release()` brings the release out, once, then bills up to `$limit` of its open pre-orders, the earliest
placed first; each call bills the next ones and returns an empty list once none is left. The command calls it until
then, and takes up where it stopped when run again. For each pre-order:

- the balance is called in the core (`BalanceCalled`), or nothing remained to pay: the pre-order is billed and its
  waiting lines may leave (`PreorderBilled`);
- the deposit was never paid: the deferred sale is given up and the pre-order lapses (`PreorderLapsed`).

Charging the saved payment method when the balance is called, and refunding a withdrawn or cancelled pre-order, are
the application's, through the events of the core and of this bundle. `--cancel` gives the release up and cancels its
open pre-orders the same way. A billed pre-order stays billed when its release is given up afterwards: its refund goes
through the refunds of the core.

Two processes that release the same key at once call each balance once, the core refusing a second call, but may both
dispatch `PreorderBilled`: run the command once per release, or under a lock of symfony/lock.
