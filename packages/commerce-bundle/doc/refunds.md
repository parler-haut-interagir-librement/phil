# Refunds in two steps

A refund is granted, then executed, each by someone the application allows: two rights, so that the person who
decides is not the only one to move money. A small store where one person holds both merges them.

```php
use Phil\CommerceBundle\Application\Refunds;
use Phil\CommerceBundle\Domain\Model\Refund;
use Phil\CommerceBundle\Infrastructure\Doctrine\RetriedTransaction;

// $refunds: Refunds, from the container
// $payments: PaymentRepository, $transaction: RetriedTransaction, from the container too
$refund = $transaction->run(
    fn (): Refund => $refunds->grant($payments->find($paymentId), $amount, 'Broken die', 'clerk-3', $now),
);
$refunds->execute($refund, 'manager-2', $now);   // asks the processor, or records an offline refund
$refunds->withdraw($refund, $now);               // or gives it up before it is executed
```

- **What is granted never exceeds what is left**: the payment's amount, less the refunds granted and not executed yet,
  and less the larger of what the processor confirmed and what was asked of it; the payment is completed. A refund
  executed but not confirmed yet thus stays owed, and the refunds of a payment never add up to more than it.
- **Two refunds granted at once wait for each other**: `grant()` locks the payment first, through the port
  `PaymentLock` (see [Two clerks at once](#two-clerks-at-once)).
- **Executing goes through `Payments::refund()`**: the processor is asked, with the refund's identifier as the
  idempotency key, so that a refund asked again — after a timeout or a crash — is made once; the refund is recorded
  when the notification comes; an offline payment's refund is recorded at once
  ([payments.md](payments.md#offline-payments)).
- **Who granted and who executed are kept**, with their moments, on the `Refund`, whose states are `granted`,
  `executed` and `withdrawn`.
- **`phil_commerce.refunds.single_step: true`** says that one person holds both rights: the application then refunds
  through `SingleStepRefunds` (see [In one step](#in-one-step)). `grant()` only grants, whatever the setting.
- **The two rights are the application's**: it checks them with its security voters before calling `grant()` and
  `execute()`.

## In one step

```php
use Phil\CommerceBundle\Domain\Exception\RefundNotExecuted;
use Phil\CommerceBundle\Infrastructure\Doctrine\SingleStepRefunds;

// $refunds: SingleStepRefunds, from the container
try {
    $refund = $refunds->refund($paymentId, $amount, 'Broken die', 'owner', $now);
} catch (RefundNotExecuted $notExecuted) {
    // granted and stored; later, in another request:
    $refund = $refunds->finish($notExecuted->refundId, 'owner', $now);
}
```

With `single_step`, call `SingleStepRefunds::refund()` outside any transaction. It commits the refund, then asks the
processor in a second transaction, under the refund's identifier. A refund left `granted` was not confirmed as sent:
take it up with `finish()`, never grant another, which would be sent under another key.

- **`finish()` may be called again**: a refund already executed is given back as it is, and two calls at once wait for
  each other. Both methods throw a `LogicException` inside a transaction already open, which could roll the refund back
  with its key.
- **A failure closes the entity manager**, as Doctrine does when a transaction is rolled back: call `finish()` in
  another request or message, or after `ManagerRegistry::resetManager()`.
- **A processor keeps an idempotency key for a time**: Stripe, 24 hours. Past it, look at the processor's own site
  whether the refund was made before calling `finish()`.
- **`finish()` is refused when the payment was refunded in full meanwhile**, as when the notification of the first try
  arrived: withdraw the refund granted, with `Refunds::withdraw()`.

The refunds that wait, with one step:

```sql
SELECT id, payment_id, amount, currency, granted_at FROM phil_commerce_refund WHERE state = 'granted';
```

### Upgrading from 0.7

Until 0.8, `grant()` asked the processor itself with `single_step: true`, before the refund was committed: a commit
that failed lost the refund and its key, and another try sent the money again. **It no longer sends anything.** With
`single_step: true`, replace each call to `Refunds::grant()` by `SingleStepRefunds::refund()`, outside any transaction;
a refund granted by a module, within a transaction the application commits, is executed by `finish()` once it is
committed. Without `single_step`, nothing changes.

## Two clerks at once

Two clerks who grant a refund of the same payment at the same moment would each count what is left before the other's
refund is stored, and could together grant more than the payment. `grant()` therefore takes the payment's lock before
it counts: with DoctrineBundle, `DoctrinePaymentLock` reads the payment's row with `SELECT … FOR UPDATE`, on MySQL,
MariaDB and PostgreSQL alike, and holds it until the transaction ends. The second clerk waits until the first one's
transaction is committed or rolled back, then counts the first one's refund.

- **`grant()` runs inside a transaction**, which the application commits with the refund, as above: outside one, the
  lock would end with its statement, and `grant()` throws a `LogicException` before it counts anything.
- **The refunds are read under the lock** by a locking read, which sees what the other transaction committed, even
  under the repeatable reads of MySQL, where a plain `SELECT` keeps the snapshot of the transaction's first read.
- **MariaDB, from 11.6.2 on, refuses that read** when what it reads changed since the transaction's snapshot, with its
  error 1020: the lock is lost, and `grant()` throws `LockLost` before anything is decided. `RetriedTransaction` rolls
  the transaction back and runs the operation again in a new one, five times in all at most, then lets `LockLost`
  through. Any other exception is never retried, nor is an operation that had already granted something. Read the
  payment inside the operation, so that another attempt reads it anew, and grant one refund per operation. Inside a
  transaction already open, the operation is run once.
- **A payment changed since it was read** — a processor's notification applied by another request in the meantime —
  throws Doctrine's `OptimisticLockException`, from the payment's version: the application reads the payment again
  and grants on the fresh copy.
- **The payment and its refunds are the ones the store holds**: what is left is never counted from a copy in memory
  older than the lock.

### Upgrading from 0.3

`grant()` called outside a transaction throws a `LogicException` from 0.4 on: wrap each call in
`RetriedTransaction::run()`, or between `beginTransaction()` and `commit()`, with the flush of the
refund. A caller that catches `PaymentRefused` to show the clerk what is left catches `OptimisticLockException` too,
and reads the payment again.

An application that stores payments elsewhere aliases its own `PaymentLock`
([extension-points.md](extension-points.md#paymentlock)); without one, `Refunds` counts the refunds
`RefundRepository::refundsOf()` gives, with no lock, which suits a single process alone, as in tests.

## The refund announced

Once a refund is executed, `Refunds` dispatches `OrderRefunded`, by its class: the order's number, the refund's and the
payment's identifiers, the order's channel and its customer's stable identifier, the amount refunded and the moment.
An activity feed or a loyalty programme withdraws what the order earned without the commerce knowing it
([extension-points.md](extension-points.md#events)). A refund granted or withdrawn is not announced; an order
`Refunds` cannot read leaves the channel and the customer `null`. With no event dispatcher, nothing is announced.

## Storage

Refunds are stored in `phil_commerce_refund` through `RefundRepository` (`DoctrineRefundRepository` with
DoctrineBundle). `Payments::refund()` stays available for a flow that needs no grant.
