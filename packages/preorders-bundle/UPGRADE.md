# Upgrade

[Français](UPGRADE.fr.md)

What changes from one version of `phil/preorders-bundle` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change.

## From 0.4 to 0.5

### Watch the exit code of the release

`phil:preorders:release` goes on past a pre-order that fails, then lists the failures and exits with 1. The exception of
a listener no longer goes through the command: an alert that waited for it reads the exit code, or the log, where each
failure is an error of the channel `phil_preorders`.

### Reload your entities in the listeners

After a balance that could not be written, the bundle resets the default entity manager. A listener called for the next
pre-orders loads its entities again rather than keep them from one event to the next.

### Code that builds the services

- `DoctrineUnitOfWork` takes the `ManagerRegistry` as its second argument: without it, one failed transaction leaves the
  entity manager closed, and the next pre-orders of the run fail too. The third names the entity manager, when it is not
  the default one.
- `Preorders` takes a logger last.
- Code that loops over `release()` or `cancel()` gives them a `PreorderFailures`: see
  [The release](doc/preorders.md#the-release).

## From 0.3 to 0.4

### Confirm each release notice

A balance is now called only once the application confirmed the notice of its buyer. The listener of `ReleaseNoticeDue`,
or the handler of the message it sends, calls `Preorders::confirmNotice($orderNumber)` once the notice is sent. Without
that call, no pre-order is billed, and `ReleaseNoticeDue` is dispatched again an hour later at the earliest
(`notice_retry`): send one notice per order number. See [The release](doc/preorders.md#the-release).

### One column for the notice asked for

Generate the migration with `doctrine:migrations:diff` and run it before the new code serves a request. It holds this
statement; on MySQL and MariaDB, the column also takes the `utf8mb4_bin` collation:

```sql
ALTER TABLE phil_preorders_preorders ADD notice_requested_at VARCHAR(26) DEFAULT NULL;
```

The pre-orders already marked noticed count as confirmed. The former version marked them before the notice was handed
over: if a listener failed during a release still in its notice period, set `noticed_at` to null for the open pre-orders
whose buyer was not told, and the next run asks for their notice again.

### Confirm each cancellation

`PreorderCancelled` is dispatched again until the application confirms it. The listener, or the handler of the message it
sends, calls `Preorders::confirmCancellation($orderNumber)` once the refund is made. Without that call, each run with
`--cancel` tells the same cancellations again, an hour later at the earliest (`notice_retry`): refund once per payment.
See [A release given up](doc/preorders.md#a-release-given-up). An application that refunds on `DeferredSaleCancelled` of
the core confirms as well.

The same migration adds a second column:

```sql
ALTER TABLE phil_preorders_preorders ADD cancellation_due_at VARCHAR(26) DEFAULT NULL;
```

The pre-orders already cancelled count as confirmed. The former version lost the event when a listener failed: for those
cancelled and never refunded, copy `closed_at` into `cancellation_due_at`, and the next run with `--cancel` tells them
again. List them against the refunds made before you do:

```sql
UPDATE phil_preorders_preorders SET cancellation_due_at = closed_at
WHERE state = 'cancelled' AND order_number IN ('…');
```

### Confirm each pre-order billed or lapsed

`PreorderBilled` and `PreorderLapsed` are dispatched again until the application confirms them. The listener, or the
handler of the message it sends, calls `Preorders::confirmBilling($orderNumber)` once the balance is charged, or at once
when it has nothing to do. Without that call, each run tells the same pre-orders again, an hour later at the earliest
(`notice_retry`): **charge once per order number**, or the buyer pays twice. See
[The charge of the balance](doc/preorders.md#the-charge-of-the-balance).

The same migration adds a third column:

```sql
ALTER TABLE phil_preorders_preorders ADD billing_due_at VARCHAR(26) DEFAULT NULL;
```

**The upgrade charges no one again**: the pre-orders already billed or lapsed keep a null `billing_due_at`, count as
confirmed, and are never told again. Do not fill the column for all of them. The former version lost the event when a
listener failed: for those billed whose buyer was never charged, checked one by one against the payments, copy
`closed_at` into `billing_due_at`, and the next run of the release tells them again:

```sql
UPDATE phil_preorders_preorders SET billing_due_at = closed_at
WHERE state IN ('billed', 'lapsed') AND order_number IN ('…');
```

### Find the balances never called

`phil:preorders:release` did not write the deferred sales it changed, unless a listener flushed the entity manager. This
query lists the pre-orders whose sale did not follow:

```sql
SELECT p.order_number, p.state, s.state
FROM phil_preorders_preorders p
INNER JOIN phil_commerce_deferred_sale s ON s.order_number = p.order_number
WHERE (p.state = 'billed' AND s.state = 'awaiting_balance')
   OR (p.state IN ('lapsed', 'cancelled', 'withdrawn') AND s.state NOT IN ('settled', 'cancelled'));
```

For each pre-order `billed`, call `DeferredSales::callBalance($orderNumber, BalanceTrigger::Availability, $at)`; for each
of the others, `DeferredSales::cancel($orderNumber, $at)`; then flush the entity manager. Tell a buyer before the balance
is asked: it may come long after the release. An application that charges on `PreorderBilled` then fills
`billing_due_at` for those `billed`, as above.

### Code that builds or replaces the services

- `Preorders` takes a `Phil\PreordersBundle\Application\Port\UnitOfWork` as its third argument.
- A `PreorderStore` of your own takes `$requestedBy` in `unnoticedPreorders()`, leaves out the notices asked for after
  it, implements `unconfirmedCancellations()` and `unconfirmedBillings()`, and keeps `Preorder::noticeRequestedAt()`,
  `cancellationDueAt()` and `billingDueAt()`, which `Preorder::restore()` takes last.
- The `connection` of the bundle is the one of the default entity manager, or a pre-order and its sale are not written
  together.
