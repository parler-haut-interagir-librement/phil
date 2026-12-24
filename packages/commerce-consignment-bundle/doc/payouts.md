# Payouts

The bundle **moves no money**. The application pays its consignors — a transfer, a cheque, cash, store credit — and
writes here what it paid; the bundle keeps what is owed and what was paid, and the balance between them.

```php
use Phil\CommerceConsignmentBundle\Application\ConsignorPayouts;

$payout = $payouts->record(
    idempotencyKey: $transfer->id,
    consignor: Owner::consignor('author-17'),
    amount: $statement->share(),
    paidAt: $transfer->sentAt,
    method: 'transfer',
    reference: $transfer->reference,
    at: $clock->now(),
);
$entityManager->flush();
```

| Field | What it holds |
|---|---|
| `idempotencyKey` | A key the application gives the payout — the identifier of the transfer, of the cheque, of the form that sent it —, 1 to 64 characters, unique. |
| `amount` | What was paid, more than zero, in `Money`: at most the balance owed in its currency. |
| `paidAt` | When it was paid, in UTC. |
| `method` | How it was paid, as the application names it: 1 to 32 lowercase letters, digits, dots, dashes or underscores — `transfer`, `cheque`, `cash`, `store_credit`. |
| `reference` | A free reference, up to 64 characters: the transfer's, the cheque's number; or `null`. |

A payout may be partial: the balance keeps the rest.

## The same payout twice

A payout whose key is written already is refused: the same payout written twice by mistake, a form sent again. The
key is unique in the table too, so that two requests that write the same payout at once cannot both flush: the second
flush throws Doctrine's `UniqueConstraintViolationException`, and nothing of it is written.

## Two payouts at once

Two different payouts to one consignor, in one currency, written at once would each read the same balance, and pay
together more than it. `record()` takes the lock of the consignor and the currency before it reads the balance: the
second flush throws Doctrine's `OptimisticLockException` — or, for the first payout ever written to that consignor,
`UniqueConstraintViolationException` —, and nothing of it is written. Try again with a new entity manager: the payout is
then held to what is left. Record the payout before the money leaves, or a payout refused here is paid already.

## Corrections

A payout is never changed nor deleted. A payout written by mistake is cancelled by its **reversal**:

```php
$payouts->reverse($payout->id, idempotencyKey: $payout->idempotencyKey.'-reversal', at: $clock->now());
```

The reversal is a payout of the opposite amount, by the same method and reference, that names the payout it reverses.
A payout is reversed once — the table refuses a second reversal, even from two requests at once —, and a reversal is
never reversed: the right payout is written again instead.

## A commission corrected after a payout

A sale's commission can turn out wrong once the consignor was paid: a rate keyed in wrong, a share agreed again. The
payout and the statement it settled stay as they were; the correction is an entry of its own:

```php
// ORD-1 sold a mug at 40.00 on a commission of 30 %: 28.00 were owed, and paid. The whole 40.00 was the artisan's.
$difference = $payouts->correctShare(
    reference: 'ORD-1',
    sku: 'MUG-7',
    consignor: Owner::consignor('artisan-bo'),
    share: Money::of(4000, Currency::of('CAD')),
    at: $clock->now(),
);
$entityManager->flush();

$difference->toDecimal(); // "12.00": the shop owes 12.00 more, and its commission is 12.00 less
```

- **`share` is what the sale owes the consignor in all**, in the currency it was sold in, its returns and earlier
  corrections counted; the entry holds the difference. A second request with the same share is refused, since there is
  nothing left to correct: the same correction sent twice is never written twice.
- **The entry names the sale**: its reference, its SKU, the consignor and the layer the sale took units from. It moves
  no unit, brings nothing in, and its commission is the opposite of its share.
- **It lands on the statement of the period it is written in**; the statement that listed the sale is unchanged, and
  issued again for its period, lists the same lines.
- **The balance follows**: a correction upwards is owed — paid with the next payout —, one downwards makes the
  consignor owe the shop, as a return does.
- **A return gives back its part**: when units of a corrected sale come back, the correction follows them in
  proportion — a third of the units, a third of the correction, rounded so that the last unit takes the rest —, in an
  entry of its own beside the return's.

A correction of a sale that owes the consignor nothing in that currency, of the shop's own units, or to a negative share
is refused, and nothing is written.

## The balance

```php
$balance = $payouts->balance(Owner::consignor('author-17'), Currency::of('CAD'));

$balance->owed;     // from the ledger: the shares of the units sold and bought out, less those brought back, corrections counted
$balance->paid;     // the payouts, reversals deducted
$balance->balance;  // owed less paid
$balance->state;    // PayoutState::Due, PartlyPaid or Paid
```

| State | When |
|---|---|
| `Due` | Something is owed and nothing was paid. |
| `PartlyPaid` | Something was paid, and something is still owed. |
| `Paid` | Nothing is owed: everything was paid, or nothing was ever owed. |

What is owed is read from the whole ledger, in one currency, as the statements are; it does not wait for a statement.
A customer's return after a payout can make the balance negative: the consignor then owes the shop, and the state is
`Paid`. The bundle does not decide how that is settled — deducted from the next payout, paid back —: the next payouts
are smaller, or the application writes what was paid back as it sees fit.

The sums count the entries and payouts this request wrote and did not flush yet: a sale and a payout in one request
see each other.
