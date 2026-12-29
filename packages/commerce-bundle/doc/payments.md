# Payments

A placed order is paid through one or more payments, each through a method whose gateway speaks to one
processor. **The amount is the server's, and the state is the processor's**: a payment moves only when a
notification its gateway has verified says so, never when the buyer comes back to the store.

| Type | Role |
|---|---|
| `Domain\Model\Payment` | One payment: order, method, amount, amount authorized, refunded amount, state, the processor's reference |
| `Domain\Payment\PaymentState` | `New`, `Processing`, `Authorized`, `Completed`, `Failed`, `Cancelled`, `Abandoned`, `Refunded`, `Disputed`, `ChargedBack` |
| `Domain\Payment\PaymentEvent` | What a notification says: `Processing`, `Authorized`, `Captured`, `Failed`, `Cancelled`, `Refunded`, `DisputeOpened`, `DisputeWon`, `DisputeLost`, and `Ignored` for an event the store does not act on |
| `Domain\ValueObject\PaymentNotification` | A verified notification: its id, the processor's reference, the event, a refund's amount or a capture's; or, made by `ignored()`, its id and the processor's type of an event the store does not act on |
| `Domain\ValueObject\PaymentStart` | What the buyer goes on with: the processor's reference, a page or a client secret |
| `Domain\ValueObject\OrderPayments` | An order's payments summed: captured, returned, net, payable, state |
| `Domain\Payment\OrderPaymentState` | `Unpaid`, `PartiallyPaid`, `Paid`, `PartiallyRefunded`, `Refunded` |
| `Application\Payments` | Starts payments, prepares and asks the charges without the buyer, abandons those the buyer gave up, applies notifications, asks captures and refunds, sums an order |
| `Application\Port\PaymentGateway` | Port: one processor, implemented by the application or a package per processor |
| `Application\Port\CapturingGateway` | Port: a processor whose payments are authorized first and captured later, for part or all of them |
| `Application\Port\OffSessionGateway` | Port: a processor that charges a payment method the buyer saved, without them |
| `Application\Port\DeclaresCapabilities` | Port: what a gateway's processor, as configured, can do |
| `Domain\ValueObject\SavedPaymentMethod` | A method saved with the processor: the method and the processor's references of the customer and of the payment method |
| `Domain\ValueObject\GatewayCapabilities` | The `GatewayCapability` cases a gateway declares: `Refund`, `PartialRefund`, `DelayedCapture`, `PartialCapture`, `OffSessionCharge` |
| `Infrastructure\Doctrine\OffSessionCharges` | Charges a saved method without the buyer, once per key, and takes up a charge that was interrupted |
| `Infrastructure\Http\PaymentWebhookController` | Receives the processors' notifications |

## Paying an order

```php
use Phil\CommerceBundle\Application\Payments;

// $payments: Payments, from the container; $order: a placed order
[$payment, $start] = $payments->start($order, 'card', $clock->now());          // all that is left to pay
[$deposit] = $payments->start($order, 'card', $clock->now(), $depositAmount);  // or part of it

$orders->add($order);    // nothing is committed by Payments
$entityManager->flush(); // the application commits its unit of work

// The buyer goes on with $start->redirectUrl, or the processor's script with $start->clientSecret.
```

- **Only a placed order is paid**; a cart throws `PaymentRefused`.
- **Only by a method its channel accepts**: a channel that names its payment methods refuses any other with
  `PaymentRefused::notAcceptedThere()`, before a payment is created ([channels.md](channels.md#payment-and-delivery-methods)).
- **The amount defaults to what is left to pay** (`OrderPayments::payable()`): the total less every payment that
  holds or may still hold money — new, processing, authorized, completed or disputed, less what was refunded of
  them. A failed, cancelled or abandoned payment frees its share. An amount above zero and at most that is accepted, which
  makes **split payments** a series of `start()` calls; anything else throws `PaymentRefused`, and another
  currency throws `CurrencyMismatch`.
- **The gateway of the method** hands the payment to its processor and answers with a `PaymentStart`; the
  payment keeps the processor's reference and becomes `Processing`.
- **Two payments started at once cannot both take the same share.** Each start counts on the order
  (`Order::countPaymentStart()`, column `payments_started`), which moves its version on: when two requests start a
  payment over the same copy of the order, the second commit fails with Doctrine's `OptimisticLockException` and its
  payment is not stored. The application answers it as a conflict, and the buyer starts again on the fresh order.
  The processor may have created a payment for the refused start; no notification will ever name a stored
  payment for it, and the webhook answers 404 to any that comes.

## A payment the buyer gave up

A new or processing payment holds its share of the order until its processor says it failed or was cancelled. A
buyer who leaves the processor's page often makes no notification come at all, so the application abandons it:

```php
$payments->abandon($payment);                                       // the buyer came back without paying
$payments->abandonStale($order, $clock->now()->modify('-1 hour'));  // every new or processing payment older than that
```

- **An abandoned payment frees its share**: `payable()` no longer counts it, and a new attempt may take the
  balance. `abandonStale()` returns the payments it abandoned; calling it before each new attempt, or on a schedule,
  keeps a checkout the buyer left from blocking the order for ever.
- **Only a new or processing payment is abandoned**; any other throws `PaymentRefused`.
- **A late notification still applies.** If the processor captures an abandoned payment after all, the capture is
  recorded and the payment counts again; when the order was paid otherwise meanwhile, `OrderPayments::overpaid()`
  shows the excess to refund. Choose the delay of `abandonStale()` longer than the processor's own expiry of a
  checkout, so that this stays rare.

## Notifications

`Payments::notify(string $method, string $payload, array $headers)` asks the gateway of the method to verify and
read the notification, finds the payment by the processor's reference, and applies the event. It returns the
outcome, the payment, if one was found, and the notification as the gateway read it.

| Outcome | When |
|---|---|
| `Applied` | The payment moved |
| `AlreadyApplied` | The notification's id was applied before: a replay changes nothing |
| `Refused` | The event does not apply to the payment as it stands; nothing changes |
| `UnknownPayment` | No payment of the method by that reference, yet or at all |
| `Ignored` | The gateway read an event the store does not act on: no payment is looked up, nothing changes |

A gateway that cannot verify or read a notification throws `InvalidNotification`. A gateway that verifies a
notification of an event the store does not act on — a customer created, a payout sent — returns
`PaymentNotification::ignored($id, $type)`, so that the processor is told it was received and stops sending it.

| Event | From | To |
|---|---|---|
| `Processing` | `New` | `Processing` |
| `Authorized` | `New`, `Processing`, `Abandoned` | `Authorized` |
| `Captured` (with the amount captured, or without for the whole payment) | `New`, `Processing`, `Authorized`, `Abandoned` | `Completed` |
| `Failed`, `Cancelled` | `New`, `Processing`, `Authorized`, `Abandoned` | `Failed`, `Cancelled` |
| `Refunded` (with its amount) | `Completed` | `Completed`, or `Refunded` when nothing is left |
| `DisputeOpened` | `Completed` | `Disputed` |
| `DisputeWon` | `Disputed` | `Completed` |
| `DisputeLost` | `Disputed` | `ChargedBack` |
| `Ignored` | none: `Payment::apply()` refuses it | |

A refund of more than is left, of zero, of a negative amount or in another currency than the payment's is refused
like a move the table does not list: the outcome is `Refused`, and the webhook answers 204. So is a capture of more
than the payment's amount, of zero or in another currency.

## The webhook endpoint

With DoctrineBundle, the bundle registers `PaymentWebhookController`, which the application routes with a `method`
attribute:

```yaml
# config/routes/phil_commerce.yaml
phil_commerce_payment_webhook:
    path: /commerce/webhooks/{method}
    controller: Phil\CommerceBundle\Infrastructure\Http\PaymentWebhookController
    methods: [POST]
    requirements: { method: '[a-z][a-z0-9_]{0,31}' }
```

| Answer | When | What a processor does |
|---|---|---|
| 204 | Applied, already applied, refused by the payment's state, or ignored | Stops sending it |
| 400 | The gateway does not verify or read it | Retries, then gives up |
| 404 | No gateway for the method, or no payment by the processor's reference yet | Retries |
| 413 | A body over 1 MiB (`PaymentWebhookController::MAX_BYTES`), read to one byte past it and no further, or declared so by its `Content-Length` and refused unread | Gives up |

The change is committed before the 204, so an acknowledged notification is never lost. An ignored notification is
committed nothing and logged at the `info` level of the `logger` service, when there is one, with its id, the
processor's type of the event and the method: nothing of the payload, so no personal data. Exclude the route from
CSRF protection and from authentication: the gateway's signature check is what admits a notification.

## Refunds

`Payments::refund(Payment $payment, Money $amount, string $idempotencyKey)` asks the gateway of the payment to refund
part or all of what is left of a completed payment, with a key that stays the same for every try of one refund. **The refund is recorded when the processor's notification confirms it**,
not when it is asked: the processor may refuse it, or take time. A refund whose key the payment already applied, as
a gateway that is its own processor does at once, was made: asked again, it does nothing and refuses nothing, even
when what is left no longer covers it. A refund granted by one person and executed by another goes through `Refunds`
([refunds.md](refunds.md)).

## Capturing later

A processor may authorize a payment first and capture it later — once an order is packed, weighed or shipped short —
for part or all of what it authorized, and release the rest to the buyer. Its gateway implements `CapturingGateway`,
a `PaymentGateway` with one more method.

`Payments::capture(Payment $payment, Money $amount)` asks the gateway of an `Authorized` payment to capture an amount
above zero and at most the payment's. It refuses, with `PaymentRefused`, a payment in any other state, an amount
outside those bounds, and a gateway that is not a `CapturingGateway`; an amount in another currency throws
`CurrencyMismatch`. **Nothing changes until the processor's notification says it captured**: a `Captured`
notification with the amount captured completes the payment.

A payment **captured for less than it was authorized holds only what was captured**: `Payment::$amount` is lowered to
it, `Payment::$authorized` keeps what was authorized, and the rest, released by the processor, is left to pay on the
order (`OrderPayments::payable()`) and is no longer refundable. A capture notification without an amount, or for the
whole amount, captures the whole payment.

```php
$payments->capture($payment, Money::of(4_250, Currency::of('CAD'))); // 42.50 of the 50.00 authorized
$entityManager->flush();
```

## Charging a saved method without the buyer

A crowdfunding campaign charges its balance once it ends; a payment plan charges each instalment on its date: the buyer
saved a payment method with the processor, agreed to these charges, and is not there when they are made. The gateway of
such a processor implements `OffSessionGateway`, a `PaymentGateway` with one more method.

**`OffSessionCharges::charge()` charges it once, however often it is called.** It commits a payment of the placed order,
for what is left to pay or a part of it, then asks the gateway of the saved method to charge it. It refuses, with
`PaymentRefused` and before anything is stored, an order that is not placed, a method its channel does not accept, an
amount outside what is left, a gateway that is not an `OffSessionGateway` and one that does not declare
`OffSessionCharge`. The payment is then processing, **its state coming from the processor's notifications** as for any
other: a card the bank declines, or one that asks the buyer to authenticate, fails the payment and frees its share of
the order. When the processor refuses the charge at once and takes nothing — an unknown customer —, the payment comes
back `Failed`, and no notification follows.

A `SavedPaymentMethod` holds the method and the processor's references of the customer and of the payment method —
never a card number. The application keeps it with the buyer's consent: what is charged, when, and how to withdraw.

```php
use Phil\CommerceBundle\Domain\Exception\ChargeNotConfirmed;
use Phil\CommerceBundle\Infrastructure\Doctrine\OffSessionCharges;

// $charges: OffSessionCharges, from the container
$saved = SavedPaymentMethod::of('card', $buyer->stripeCustomer, $buyer->stripePaymentMethod);

try {
    $payment = $charges->charge($order->number, $saved, 'balance', $clock->now());
} catch (ChargeNotConfirmed $notConfirmed) {
    // stored, its outcome unknown; later, the same call, or:
    $payment = $charges->finish($notConfirmed->paymentId);
}
```

### The key of a charge

`'balance'` is the key of the charge within its order, 1 to 255 visible ASCII characters: `instalment-3`,
`renewal-2027-01`. **Give the same key at every try**, never one made from the time of the try. A key already used gives
back the payment it named, whatever its state, and charges nothing more; for another method or amount, it is refused.
After a decline, a new key makes a new charge. While a charge waits, the saved method first given is the one charged.

### After a failure

- **Call `charge()` again with the same key, or `finish()`**, after any exception, a commit that failed or a process
  that stopped: Messenger may retry the message. The gateway first reads what the processor already holds for the
  payment, and charges only when there is nothing, even once the processor forgot its idempotency key.
- **A notification that comes meanwhile applies**: the gateway reads the payment's identifier in it, when the processor
  repeats it, so that a charge whose answer was lost still completes.
- **Schedule the rest**: `awaiting()` gives the payments whose outcome is unknown, oldest first, to hand to `finish()`.
  Until then they hold their share of the order, `abandon()` refuses them and `abandonStale()` leaves them alone.
- **An order cancelled meanwhile is not charged**: `finish()` fails its payment, unless the processor already charged
  it; refund it then.
- **Two workers at once charge once**: the second waits for the lock of the first, then finds its payment.
- **Call both methods outside any transaction**: they throw a `LogicException` inside one, which could roll the payment
  back with its key. A failure closes the entity manager, as Doctrine does: go on in another message, or after
  `ManagerRegistry::resetManager()`.
- **`OptimisticLockException` says that the order changed** since the entity manager read it: nothing was stored nor
  charged, call again.

`Payments::prepareOffSessionCharge()` and `chargeOffSession()` are the two steps, for an application without
`OffSessionCharges`: the first must be committed before the second.

## What a gateway can do

Processors do not all refund in part, capture later or charge without the buyer, and one processor may do so or not by
its configuration. A gateway says what it does by implementing `DeclaresCapabilities`, whose `capabilities()` answers a
`GatewayCapabilities` of `GatewayCapability` cases:

| Capability | What `Payments` then allows |
|---|---|
| `Refund` | `refund()` |
| `PartialRefund` | `refund()` for less than the payment, or several refunds of one payment |
| `DelayedCapture` | `capture()` |
| `PartialCapture` | `capture()` for less than what was authorized |
| `OffSessionCharge` | `prepareOffSessionCharge()` and `chargeOffSession()`, which `OffSessionCharges` calls |

**What a gateway does not declare is refused before it is asked**, with `PaymentRefused::notDeclared()`. A gateway
that declares nothing is read by its ports: a refund, whole or partial, for any; a capture later, whole or partial, for
a `CapturingGateway`; a charge without the buyer for an `OffSessionGateway`. `Payments::capabilities(string $method)`
gives an application what the gateway of a method does, to offer only that — a partial refund in the back office, a
"pay later" choice at checkout.

## Offline payments

A method of `phil_commerce.offline_payments` — a cheque, a bank transfer, cash handed over later — is paid without a
gateway:

```php
$payment = $payments->declareOffline($order, 'cheque', $now);          // all of what is left, or part of it
$payments->confirmOffline($order, $payment, $now);                       // the money came in
$payments->cancelOffline($payment);                                      // or it never came
```

- **A declared payment holds its share** of the order as processing, named `offline:<id>`, until someone of the store
  confirms it or cancels it; `abandonStale()` never abandons it.
- **Only a declared method is paid offline**, one the order's channel accepts, for an amount of what is left, never
  more.
- **Its refunds are recorded at once** by `Payments::refund()`, since no processor will notify them. The key of an
  offline refund is kept with the payment: asked again, it changes nothing.
- **Confirming announces the order** once it is paid in full, like a processor's notification.

The column `offline` of `phil_commerce_payment` tells an offline payment.

## An order paid in full

When the payment that completes an order is applied — a processor's notification, or an offline payment confirmed —,
`Payments` dispatches `OrderPurchased`, by its class, once: the order's number, its channel, its customer's stable
identifier, its total and the moment. A loyalty programme, an activity feed or a wish list listens to it without the
commerce knowing them; `WishLists` does ([gifts.md](gifts.md#wish-lists)). The event carries identifiers and the
amount only; a listener reads what else it needs from its own store, and a listener that hands it to Messenger sends
those identifiers alone.

A gateway that is its own processor — a gift card, store credit, a payment on account — completes its payment by itself.
It does so through `Payments`, never by `Payment::apply()`, which announces nothing:

```php
[$payment] = $payments->start($order, 'store_credit', $now, $amount);
$payments->complete($order, $payment, PaymentNotification::of($movementId, $payment->id, PaymentEvent::Captured), $now);
```

Both calls fit in one transaction: a payment added and not committed yet counts among the order's.

`Payments` announces only when it can read the order (`OrderRepository`, wired by the bundle) and has an event
dispatcher.

## An order's payments

`Payments::summary(Order)` returns `OrderPayments`:

| Member | Holds |
|---|---|
| `total` | The order's total |
| `captured()` | What the processors captured, whatever happened to it since |
| `returned()` | What went back: refunds, and disputes lost |
| `net()` | Captured less returned |
| `payable()` | What a new payment may still ask, never below zero |
| `overpaid()` | What the payments that count hold beyond the total: an order amended down after it was paid |
| `state()` | `Unpaid` when nothing was captured; `PartiallyPaid` or `Paid` while nothing went back; `PartiallyRefunded` or `Refunded` once something did |

## Storage

With DoctrineBundle, a payment is one row of `phil_commerce_payment`, aliased through `PaymentRepository` to
`DoctrinePaymentRepository`.

| Column | Type | Holds |
|---|---|---|
| `id` | `CHAR(36)`, primary key | A time-ordered UUID (v7) |
| `order_number` | `VARCHAR(64)`, indexed | The order paid |
| `method` | `VARCHAR(32)` | The method, as its gateway names it |
| `amount`, `refunded` | `BIGINT` | Minor units; `amount` is what was captured, once a capture took less than was authorized |
| `authorized` | `BIGINT`, nullable | Minor units: what was authorized, once a capture said what it took |
| `currency` | `CHAR(3)` | The order's currency |
| `state` | `VARCHAR(16)` | The payment's state |
| `external_reference` | `VARCHAR(255)`, nullable; unique with `method` | The processor's reference |
| `applied_notifications` | JSON | The ids of the notifications applied |
| `offline` | `BOOLEAN`, `false` by default | Whether the payment is paid offline |
| `charge_key` | `VARCHAR(255)`, nullable; unique with `order_number` | The application's key of a charge without the buyer |
| `saved_customer`, `saved_method` | `VARCHAR(255)`, nullable | The processor's references of the saved method, only while its charge waits |
| `created_at` | `DATETIME` | When the payment was created |
| `version` | `INTEGER` | Moved on by each write; two notifications applied at once cannot both win |

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them. A notification of a provider finds its payment by the method and
the provider's reference, which mixes cases: a notification about `pi_3AbC` never applies to the payment `pi_3abc`.
The order `A-1` is never found for `a-1`, nor its payments, its receipt or its quote. The orders of a customer and the
wish lists of an owner are listed by the person's identifier: those of `Ann` are never listed for `ann`.
`BinaryKeysListener` gives these fields the binary collation when the ORM loads their metadata on MySQL or MariaDB;
the mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_commerce_order` | `number`, `customer` |
| `phil_commerce_deferred_sale` | `order_number` |
| `phil_commerce_order_change` | `order_number`, `prepared_by`, `confirmed_by` |
| `phil_commerce_order_state_change` | `order_number`, `actor` |
| `phil_commerce_payment_link` | `order_number` |
| `phil_commerce_quote` | `order_number`, `customer` |
| `phil_commerce_receipt` | `order_number` |
| `phil_commerce_refund` | `order_number`, `granted_by`, `executed_by` |
| `phil_commerce_payment` | `method`, `external_reference`, `order_number`, `charge_key` |
| `phil_commerce_wish_list` | `id`, `owner` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation, given the
connection's platform: the default collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL's
default collations are deterministic, equal only when the bytes are, and SQLite compares bytes: their columns keep the
default.

#### Upgrading from 0.2

The tables of a 0.2 install on MySQL or MariaDB kept the connection's collation. `doctrine:migrations:diff` writes the
migration that brings the columns above to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. The change only
makes values more distinct, so no existing row breaks a key. Rows that a case-insensitive collation had already merged
stay merged; values written from the migration on are kept apart. On PostgreSQL and SQLite the diff is empty.

#### Upgrading from 0.7

Until 0.8, the order numbers and the customers kept the default collation of the connection on MySQL and MariaDB:
`a-1` found the order `A-1`, an order numbered `a-1` was refused as a duplicate, and a query for the orders of `ann`
also returned those of `Ann`. `doctrine:migrations:diff` writes the migration that brings the columns above to
`utf8mb4_bin`; run it with `doctrine:migrations:migrate`. The server rewrites the tables and holds the writes
meanwhile: choose a quiet moment for large ones. Every row is kept. On every platform, the migration also adds an index
to `phil_commerce_order`, on `customer` and `placed_at`, and the columns `charge_key`, `saved_customer` and
`saved_method` to `phil_commerce_payment`, with a unique index. On a large PostgreSQL table, write the indexes as
`CREATE INDEX CONCURRENTLY`, in a migration whose `isTransactional()` gives `false`.

**Replace each call to `Payments::chargeOffSession($order, $saved, $now, $amount)`** and the flush that followed by
`OffSessionCharges::charge($order->number, $saved, $key, $now, $amount)`, outside any transaction. A gateway of yours
that charges without the buyer implements `findOffSessionCharge()`, throws `ChargeRefused` when the processor certainly
took nothing, and gives `PaymentNotification::of()` the payment's identifier when the processor repeats it.

The migration covers `phil/commerce-storefront-bundle` 0.4 too, whose checkouts are joined to the orders: run both
together, since a comparison between two collations gives up the index. The modules that keep order numbers or
customers in tables of their own do the same in `phil/commerce-returns-bundle` 0.6,
`phil/commerce-stored-value-bundle` 0.4, `phil/commerce-pos-bundle` 0.6, `phil/commerce-wholesale-bundle` 0.3,
`phil/commerce-logistics-bundle` 0.7, `phil/commerce-subscription-bundle` 0.6, `phil/commerce-syndication-bundle` 0.4,
`phil/commerce-promotions-bundle` 0.4 and `phil/commerce-catalog-bundle` 0.4, in the same migration; their upgrade
notes say what to list before it.

**What the collation had already confused.** Two orders never shared a row: the second number was refused, and nothing
was written for it. A payment, a receipt or a quote written under another case than its order's was found with it, and
no longer is after the migration. List those rows **before** the migration, while the two numbers are still equal:

```sql
SELECT 'deferred_sale' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_deferred_sale x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'order_change' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_order_change x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'order_state_change' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_order_state_change x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'payment' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_payment x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'payment_link' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_payment_link x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'quote' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_quote x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'receipt' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_receipt x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'refund' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_refund x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

Nothing listed, nothing to do. For each row listed, read the payment or the document, decide whose it is, and write the
order's exact number in `order_number`. A receipt already sent keeps its number and its content.

An order number holds visible ASCII characters only, never a space: the trailing spaces that `utf8mb4_bin` ignores
cannot confuse two orders.

**Customers written in two ways.** An application that wrote one person as `Ann` and as `ann` read all their orders
together; from 0.8 on, each spelling has its own. List them **before** the migration:

```sql
SELECT customer, COUNT(*) AS orders, GROUP_CONCAT(DISTINCT CONVERT(customer USING utf8mb4) COLLATE utf8mb4_bin) AS spellings
FROM phil_commerce_order WHERE customer IS NOT NULL
GROUP BY customer HAVING COUNT(DISTINCT CONVERT(customer USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

Nothing listed, nothing to do. When the spellings are two people, there is nothing to do either: each now sees their own
orders. When they are one, write the identifier the application uses today in `customer`. The customer of an order holds
no space, so that the trailing spaces `utf8mb4_bin` ignores cannot confuse two customers.

An application's own query that joins `customer` to its table of members keeps that table's index only when the
member's identifier takes `utf8mb4_bin` too.

## The payment attempt limiter

`Payments::start()` does not call the limiter: the application decides the attempt with `PaymentAttemptLimiter`
before starting a payment, and records it after ([payment-attempts.md](payment-attempts.md)).
