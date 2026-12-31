# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.9.0-alpha.

### Added

- `Sellable::withMaxQuantity()`: the most units an order holds of a sellable, over all its lines. Past it,
  `OrderModifier` throws `QuantityRefused`, and the review of an older cart raises `CartIssueKind::QuantityAboveLimit`,
  which keeps it from being placed; a `match` over the kinds needs that case.
- `Application\Contract\SmallestQuantity`, tagged `phil_commerce.smallest_quantity`: the smallest quantity a line may
  hold of a sellable, for a page that shows a price before anything is in a cart. An application whose own
  `UnitPriceResolver` refuses quantities implements it.
- `Application\Contract\AllowedQuantities`, tagged `phil_commerce.allowed_quantities`, and `QuantityRange`: the minimum,
  the maximum and the step of a line, for a page that says them before the cart refuses a quantity.
- `Domain\Exception\QuantityRefusal`, an interface with the `messages` to show the buyer: `QuantityRefused` implements it,
  and so does the exception of a `UnitPriceResolver` that refuses a quantity.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.

### Fixed

- A channel's name longer than 255 characters is refused when it is given: it reached the column, which the database
  refused with an error, or MySQL cut without a sign outside its strict mode.

## 0.8.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, list the rows the old collation had confused, then run the migration that the
next `doctrine:migrations:diff` writes, which brings the order numbers and the customers to `utf8mb4_bin` and keeps
every row. See [Upgrading from 0.7](doc/payments.md#upgrading-from-07). On PostgreSQL, the migration only adds two
indexes and three columns. Replace your calls to `Payments::chargeOffSession()`. With `refunds.single_step: true`,
replace your calls to `Refunds::grant()`, which no longer sends the money: see
[Refunds](doc/refunds.md#upgrading-from-07).

### Security

- **Break.** A charge without the buyer, tried again after a failure, could debit the card twice: the payment was stored
  after the processor answered, and another try used another key. `OffSessionCharges::charge()` commits the payment,
  then asks the processor; called again with the same key, or by `finish()`, it takes up the charge that was
  interrupted. Replace your calls to `Payments::chargeOffSession()`, which now asks for a payment prepared by
  `prepareOffSessionCharge()` and committed. See [Upgrading from 0.7](doc/payments.md#upgrading-from-07).
- **Break, with `refunds.single_step`.** A refund could be sent twice when its commit failed: the processor was asked
  before the refund was stored, and another try used another key. `Refunds::grant()` now only grants;
  `SingleStepRefunds::refund()` stores the refund, then asks the processor, and `finish()` takes up one that was
  interrupted, under the same key. Replace your calls to `grant()`: none of them sends the money any more.
- On MySQL and MariaDB, the order `A-1` is no longer found for `a-1`, nor its payments, payment links, receipt, quote,
  refunds, changes and journal, and an order numbered `a-1` is no longer refused as a duplicate: the order numbers set
  no collation, so that they folded case. `BinaryKeysListener` gives them `utf8mb4_bin` in the nine tables that hold
  them.
- On MySQL and MariaDB, a query for the orders of the customer `ann` no longer returns those of `Ann`: `customer`, in
  the orders and the quotes, takes `utf8mb4_bin` in the same migration, and so do the employees kept by the refunds,
  the changes and the journal (`granted_by`, `executed_by`, `prepared_by`, `confirmed_by`, `actor`).

### Added

- **Migration.** `charge_key`, `saved_customer` and `saved_method` in `phil_commerce_payment`, the key unique within its
  order.
- `OffSessionCharges`, with `awaiting()` for the charges whose outcome is unknown; `ChargeNotConfirmed`, which names the
  payment to take up again. See [Charging a saved method without the
  buyer](doc/payments.md#charging-a-saved-method-without-the-buyer).
- **Break for your own gateways.** `OffSessionGateway::findOffSessionCharge()` reads what the processor already holds
  for a payment, and `ChargeRefused` says that it took nothing.
- `PaymentNotification` may carry the store's identifier of the payment: the notification of a charge whose answer was
  lost completes it.
- `SingleStepRefunds`, a refund granted and executed by one person, and `RefundNotExecuted`, which names the refund to
  take up again. See [In one step](doc/refunds.md#in-one-step).
- `RetriedTransaction`, an operation that begins with a lock, committed in a transaction of its own and run again, five
  times at most, when the lock is lost; and `LockLost`, which says so. See [Two clerks at
  once](doc/refunds.md#two-clerks-at-once).
- `Payments::complete()`, by which a gateway that is its own processor completes a payment and has the order announced
  once paid in full. See [An order paid in full](doc/payments.md#an-order-paid-in-full).

### Changed

- `Payments::abandonStale()` leaves the charges without the buyer alone, and `abandon()` refuses one whose outcome is
  unknown: abandoned, it could be charged again.
- **Migration.** An index on the customer and the moment placed: finding a customer's orders no longer reads the whole
  table.
- The PDF receipt names the item an adjustment applies to. The label `adjustment_on_line` (`%s: %s`) says how.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

### Fixed

- An offline refund asked twice under the same idempotency key is recorded once.
- Removing a line withdraws the manual discounts granted on it: added again, the item is at its price.
- A manual discount as a share no longer fails on a very large amount.
- On MariaDB 11.6.2 and later, the second of two refunds granted at once on the same payment is granted or refused as on
  MySQL and PostgreSQL, instead of failing with the error 1020, "Record has changed since last read":
  `DoctrinePaymentLock` throws `LockLost`, and `RetriedTransaction` runs the grant again. Nothing was refunded twice,
  and nothing is: a grant is run again only when its lock was lost, before anything was decided. **Replace**
  `wrapInTransaction()` around `Refunds::grant()` by `RetriedTransaction::run()`, and read the payment inside it.
- `DoctrineDocumentNumbering` stores the counter of a series itself, in SQL, under the same lock. It was only stored when
  the caller flushed the entity manager: a module that keeps its documents with DBAL alone, as `phil/invoicing-bundle`
  does, was given the same number for each document. The table does not change. A series left behind that way goes on
  from its row: set its `last_number` to the last number given before the next document, as [Receipts](doc/receipts.md)
  shows; `phil/invoicing-bundle` 0.2.2-alpha does it on its own.
- A payment added and not committed yet counts among the order's: two payments started in one transaction no longer ask
  the whole amount twice, and an offline payment declared and confirmed in one transaction announces the order. A
  `PaymentRepository` of your own gives them back from `forOrder()` too.

### Deprecated

- `DocumentSequence::next()`, which moves a counter in memory only: numbers come from `DocumentRegister`.

## 0.7.0-alpha - 2026-12-26

### Added

- `WishListPrivacy`: with `phil/privacy-bundle` 0.6.4 or later, a member's wish lists are part of their access and erasure
  requests, which left them out until the application wrote its own exporter and eraser.
- A frozen order refuses every change: a module or the application says which orders it holds as they are through the new
  port `Application\Contract\FrozenOrders`, tagged `phil_commerce.frozen_orders`, and `OrderFreeze` reads them all.
  `OrderAmendments::reopen()`, `OrderLifecycle::reopen()`, `OrderLifecycle::force()` to a cart or a quote and
  `Quotes::decline()` throw `OrderLocked::frozen()`; `OrderChanges` throws `OrderChangeRefused::frozen()`, for a change
  prepared before the freeze too; `FrozenOrderGuard` closes the `reopen` transition of the workflow. A frozen order is
  still paid and cancelled. Without an implementation of the port, nothing changes.

### Changed

- The documentation warns that `Payments::chargeOffSession()` is not to be called again on its own after an exception or
  a failed commit: each call creates another payment, and the buyer may be charged twice. It says what to check at the
  processor first.
- The development requirements name `ext-posix`, which the tests of the receipt's logo use.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.4.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.6.1-alpha - 2026-12-22

### Fixed

- A payment link and the time an unpaid order is kept last the time set around a change of time, when the clock runs in
  a timezone that has one: it was an hour off.

## 0.6.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.

## 0.5.8-alpha - 2026-12-16

### Security

- `Payments::chargeOffSession()` refuses, with `PaymentRefused::notAcceptedThere()`, a saved method the order's channel
  does not accept, as `start()` and `declareOffline()` do: a saved method a channel does not name could still be
  charged on its orders.
- Requires `symfony/http-foundation` and `symfony/workflow` 8.2.2: the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/workflow` `CVE-2026-151742`.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/paged-media` 0.2.0-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.5.7-alpha - 2026-12-15

### Added

- Charging a saved payment method without the buyer (v2-038): `Payments::chargeOffSession(Order, SavedPaymentMethod,
  DateTimeImmutable, ?Money)` creates a payment of the placed order, for what is left to pay or a part of it, and asks
  the gateway of the saved method, through the new port `Application\Port\OffSessionGateway`, a `PaymentGateway` with
  `chargeOffSession()`. Its state comes from the processor's notifications: a declined charge fails it and frees its
  share. `SavedPaymentMethod` holds the method and the processor's references of the customer and of the payment
  method; `PaymentRefused::offSessionNotSupported()` refuses a gateway without the port.
- Declared capabilities: a gateway implementing the new port `Application\Port\DeclaresCapabilities` answers a
  `GatewayCapabilities` of `GatewayCapability` cases (`Refund`, `PartialRefund`, `DelayedCapture`, `PartialCapture`,
  `OffSessionCharge`), and `Payments` refuses what it does not declare before asking it, with
  `PaymentRefused::notDeclared()`. A gateway that declares nothing is read by its ports, as before.
  `Payments::capabilities(string $method)` gives what the gateway of a method does.
- Payment and delivery methods per channel: `Channel::acceptPaymentsBy()` and `deliverBy()` name the methods a channel
  allows among the store's — `null`, the default, for every one, `[]` for none —, read back with `paymentMethods()`,
  `deliveryMethods()`, `acceptsPaymentBy()` and `deliversBy()`. The service `ChannelMethods`, registered with
  DoctrineBundle, answers for an order's channel; an order without a channel, or of a channel no longer stored, keeps
  the store's methods.
- `OrderModifier::chooseDeliveryMethod()` refuses a method the order's channel does not offer with the new
  `MethodNotOffered`; `OrderModifier::review()` keeps a `PaymentMethodWithdrawn` issue on a payment method the channel
  no longer accepts, and the new `CartIssueKind::DeliveryMethodWithdrawn` (`CartIssue::deliveryMethodWithdrawn()`,
  `$deliveryMethod`) on a delivery method it no longer offers, resolved by `Order::chooseDeliveryMethod()`.
  `OrderModifier` takes `ChannelMethods` as its tenth argument, `$channelMethods`.
- `Payments::start()` and `declareOffline()` refuse a method the order's channel does not accept with
  `PaymentRefused::notAcceptedThere()`, before a payment is created; `Payments` takes `ChannelMethods` as its last
  argument, `$channelMethods`.
- Documents per channel: `Channel::issueDocumentsAs(?Issuer)` and `documentIssuer()`. `Receipts` issues the receipt of
  an order under its channel's issuer when the channel has one, under `phil_commerce.receipts.issuer` otherwise; it
  takes the `ChannelRepository` as its last argument, `$channels`.
- An issuer's contact lines and logo: `Issuer::of()` takes `$contact`, the lines printed under the address — a
  telephone, an email, a website —, and `$logo`, a name of 1 to 64 visible ASCII characters; the configuration takes
  `receipts.issuer.contact` and `receipts.issuer.logo`. An issuer stored before them is read without them.
- `ReceiptPdf` prints the contact lines under the address, and the issuer's logo at the top right, a JPEG or a PNG
  fitted into 144 by 54 points. Its bytes come from the new port `Application\Contract\DocumentLogos`, an alias of
  `Infrastructure\Pdf\ConfiguredDocumentLogos`, which reads the files of the new `receipts.logos` and throws when a
  configured file cannot be read; `ReceiptPdf` takes it as its last argument, `$logos`.
- Three nullable JSON columns of `phil_commerce_channel`: `payment_methods`, `delivery_methods` and `document_issuer`;
  generate their migration with `doctrine:migrations:diff`. An issue of the `issues` column of `phil_commerce_order`
  now holds `delivery_method`; one kept before it is read without it.

### Changed

- Accepts `phil/ddd-bundle` 0.4, the minor version its main branch opens, as well as 0.3.
- Accepts `phil/money` 0.2, the minor version its main branch opens, as well as 0.1.

### Security

- Requires `phil/safe-http` 0.5.0-alpha, released beside this version with its security fixes (credentials kept on the
  first origin across redirects, host lookup bounded by the timeout); earlier versions are no longer accepted. A host
  that resolves to no address now fails as unreachable rather than refused.

## 0.5.6-alpha - 2026-12-11

### Added

- Capturing later, for part or all of an authorization: `Payments::capture(Payment, Money)` asks the gateway of an
  `Authorized` payment to capture an amount above zero and at most the payment's, through the new port
  `Application\Port\CapturingGateway`, a `PaymentGateway` with `capture()`; any other gateway, state or amount is
  refused with `PaymentRefused` (`notCapturable()`, `captureNotSupported()`, `amount()`). Nothing changes until the
  processor's notification says it captured.
- A `Captured` notification may carry the amount captured (`PaymentNotification::of()`); a capture for less than the
  payment's amount lowers `Payment::$amount` to it, so that the rest, released by the processor, is left to pay on the
  order and is no longer refundable. `Payment::$authorized` keeps what was authorized. A capture of more than the
  amount, of zero or in another currency is refused like any move that does not apply.
- A nullable column `authorized` of `phil_commerce_payment`, filled when a capture says what it took; generate its
  migration with `doctrine:migrations:diff`.
- The port `Application\Contract\SellableStock`, tagged `phil_commerce.sellable_stock` by autoconfiguration:
  `OrderModifier::review()` asks every one whether the stock still covers the units of each sellable over the cart's
  lines, without their configuration, and keeps an `Unavailable` issue on its lines when one says no. The logistics
  module's `Stock` implements it. `OrderModifier` takes the stocks as its ninth argument, `$stocks`.
- A price guarantee on a deferred sale: `DeferredSales::guaranteePrice(Order, Money, DateTimeImmutable)` caps what the
  buyer pays for the order, the core taking the excess off as a discount on the order already placed; a later guarantee
  replaces the one before. `amountDue()` never asks more than the guaranteed price less what was paid, the deposit
  included, and the sale settles once its payments reach that price. `DeferredSale::priceCeiling()`, `payableTotal()`
  and `guaranteeDiscount()`; `DeferredSaleRefused::priceCeiling()` for a ceiling that is not a positive amount in the
  sale's currency. phil/preorders-bundle hands it the price guaranteed: the lowest total announced for what was already
  ordered, plus what the buyer added.
- A nullable column `price_ceiling` of `phil_commerce_deferred_sale`, the guaranteed price in minor units; generate its
  migration with `doctrine:migrations:diff`.
- A tax exemption verified on a proof, kept with the order: `Order::exemptFromTax()` gives the cart the `TaxExemption`
  of phil/tax, only once its billing address is known (`OrderLocked::noBillingAddress()`), and `taxExemption()` reads
  it back. `Order::billingAddress()` and `changeBillingAddress()` hold who the order is billed to, a
  `BillingAddress` of a name and at most eight lines; another address, or none, withdraws the exemption. Placing the
  order freezes both. `OrderModifier::changeBillingAddress()` and `exemptFromTax()` recompute.
- `Order::taxRatesDue()`: the rates still due at an instant, less those the exemption lifts while it holds.
  `TaxOrderProcessor` drops them at the instant of its clock, the `clock` service when there is one, given as its third
  argument, `$clock`.
- A receipt copies the order's billing address, and its exemption if it held when the order was placed;
  `Receipt::billingAddress()` and `taxExemption()`, kept by its credit notes. `ReceiptPdf` prints who the order is
  billed to after the details, label `billed_to`, and the exemption after the total, with the taxes it lifted and the
  proof's number, label `exemption`.
- Nullable columns `billing_address` and `tax_exemption` of `phil_commerce_order` and of `phil_commerce_receipt`, in
  JSON; generate their migration with `doctrine:migrations:diff`.

### Changed

- Requires phil/tax 0.1.1, for `TaxExemption`.

- The cart review marks `Unavailable` a line of a type no resolver sells, instead of leaving it as the application
  priced it: such a cart is no longer quoted nor placed until a resolver sells the type or the line is removed. An
  application that adds lines of its own with `Order::add()` registers a `SellableResolver` for their type.
- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.5.5-alpha - 2026-12-08

### Added

- Cart issues, kept on the cart until resolved and shown to the buyer: `OrderModifier::review()` asks each line again
  what is sold now and at what price. A new price is taken and kept as `PriceChanged`, with the price the buyer saw,
  until `Order::acknowledgePriceChanges()`; a line withdrawn or no longer orderable through the channel — sold out,
  outside the selection — is kept as `Unavailable` until it is removed or sold again; a payment method no longer
  accepted is kept as `PaymentMethodWithdrawn` until another is chosen. `CartIssue` and `CartIssueKind` describe
  them; `Order::issues()`, `raise()`, `resolve()` keep them.
- `Order::paymentMethod()` and `choosePaymentMethod()`, the method the buyer chose for the cart, and `PaymentMethods`,
  the methods accepted now — a registered gateway's or one of `phil_commerce.offline_payments` —, which the bundle
  hands to `OrderModifier`.
- Two columns of `phil_commerce_order`: `payment_method`, nullable, and `issues`, JSON, which a migration fills with
  `[]` for the existing rows; generate it with `doctrine:migrations:diff`.

### Changed

- `OrderModifier::place()` reviews the cart before placing it, and throws `OrderLocked` naming the issues left,
  which stay on the cart for the application to commit and show: a cart is no longer placed at a price the buyer did
  not see, nor with a line no longer sold. `Order::place()` and `Order::quote()` refuse a cart with an issue left.

### Fixed

- The moments of the orders, payments, refunds, receipts, quotes, wish lists, payment links and layaways, and the
  moments their queries compare, are stored in UTC (`datetime_utc_immutable`) and read back as the same instant: with
  `datetime_immutable` the wall time was kept and reread in the default timezone of PHP, so a moment taken in UTC came
  back hours off wherever that timezone is not UTC. The column stays a `DATETIME`; rows written before, by an
  application whose timezone is not UTC, hold its local time and are now read as UTC.

### Security

- `PaymentWebhookController`, which anyone may post to, reads a notification with `RequestBody::read()` of
  phil/safe-http: a `Content-Length` that declares more than `MAX_BYTES` is answered `413` before a byte is read, where
  the body was read to one byte past the limit first; a body without a length, or longer than its length says, is still
  read to one byte past it and no further. Requires `phil/safe-http` 0.3.0-alpha.
- `PaymentAttemptKey::forClientIp()` refuses a text that is no IP address without copying it into the message, which
  may reach a log: `The client address is not an IP address.`

## 0.5.4-alpha - 2026-12-01

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.
- The workflow `phil_commerce_order` no longer dispatches `workflow.announce`, which asked every guard of the
  transitions enabled after each transition, the application's included, with no one listening.
  `phil_commerce.workflow_announce: true` dispatches it again; every other event of `symfony/workflow` is dispatched as
  before. `OrderWorkflow::create()` takes the flag after the dispatcher.
- `Payments` given no clock announces a purchase at the moment of the global clock of `symfony/clock`, `Clock::get()`,
  which `ClockSensitiveTrait::mockTime()` freezes in a test. Requires `symfony/clock` 8.2.

### Security

- Requires `phil/paged-media` 0.1.2-alpha, which puts a timeout on its calls to the vault, and no longer accepts the
  vulnerable versions of its own dependencies; earlier versions are no longer accepted.

## 0.5.3-alpha - 2026-11-29

### Security

- `PaymentWebhookController`, which anyone may post to, read the whole body before the gateway verified it, without
  a limit. It reads the stream to one byte past `PaymentWebhookController::MAX_BYTES`, 1 MiB, and no further, and
  answers `413` beyond it.

## 0.5.2-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.5.1-alpha - 2026-11-25

### Changed

- `Order::force()` is internal, not part of the public API: `OrderLifecycle::force()` is its one caller, which asks
  `TransitionForcing`, journals the move with its reason and announces it; a test keeps any other caller out of the
  bundle.

## 0.5.0-alpha - 2026-11-24

A gateway acknowledges a verified event the store does not act on instead of refusing it, so that the processor
stops sending it. A gateway that maps every case of `PaymentEvent` with an exhaustive `match` adds `Ignored`.

### Added

- `PaymentEvent::Ignored` and `PaymentNotification::ignored(string $id, string $type)`: a verified notification of an
  event the store does not act on, carrying the processor's type of the event in `ignoredType`, and
  `PaymentNotification::isIgnored()`. `PaymentNotification::of()` refuses `Ignored`, and `Payment::apply()` refuses an
  ignored notification.
- `NotificationOutcome::Ignored`: `Payments::notify()` looks no payment up for an ignored notification and changes
  nothing.
- `PaymentWebhookController` answers an ignored notification 204 without a commit, and logs its id, its type and the
  method at the `info` level of the `logger` service, when there is one, as its third argument.

### Changed

- `PaymentNotification::$externalReference` is null for an ignored notification, and only for one.
- `Payments::notify()` returns the notification as the gateway read it as a third element.
- `psr/log` is a requirement.

## 0.4.0-alpha - 2026-11-20

Two refunds granted at once on the same payment can no longer add up to more than it;
`Refunds::grant()` runs inside a transaction. See [Upgrading from 0.3](doc/refunds.md#upgrading-from-03).

### Added

- `Application\Contract\PaymentLock`, which holds a payment for one refund at a time, and its Doctrine adapter
  `Infrastructure\Doctrine\DoctrinePaymentLock`, aliased with DoctrineBundle: the payment's row locked with `SELECT …
  FOR UPDATE` until the transaction ends, on MySQL, MariaDB and PostgreSQL, its version checked against the copy in
  memory, and its refunds read by a locking read.
- `Refunds` takes a `PaymentLock` as its last argument.
- Integration tests on MySQL and PostgreSQL that grant two refunds of one payment from two processes at once.

### Changed

- `Refunds::grant()` takes the payment's lock before it checks the payment's state and counts what is left: with
  `DoctrinePaymentLock`, it throws a `LogicException` outside a transaction, and Doctrine's `OptimisticLockException`
  when the payment changed since the entity manager read it.

### Security

- Two refunds granted at the same moment on the same payment each counted what was left before the other was stored,
  and together could exceed the payment: the second one now waits for the first one's transaction and counts its
  refund.

## 0.3.0-alpha - 2026-11-18

The methods and provider references of the payments and the owners of the wish lists
compare byte by byte on MySQL and MariaDB. See [Upgrading from 0.2](doc/payments.md#upgrading-from-02).

### Added

- `Infrastructure\Doctrine\BinaryKeysListener`, on the ORM's `loadClassMetadata` event, and its `FIELDS`: the fields of
  the bundle's entities that compare byte by byte on MySQL and MariaDB.

### Changed

- On MySQL and MariaDB, `method` and `external_reference` of `phil_commerce_payment` and `id` and `owner` of
  `phil_commerce_wish_list` take the `utf8mb4` character set and the `utf8mb4_bin` collation in the schema the ORM
  generates, through `Infrastructure\Doctrine\BinaryKeysListener`. PostgreSQL and SQLite keep their default, which
  compares bytes already.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, a notification of a provider about a payment was
  applied to another payment of the same method whose reference differed only by case, and the unique key of the
  method and the reference refused the second; the wish lists of the owner `Ann` were listed for `ann`.

## 0.2.0-alpha - 2026-11-17

A refund is refused that was granted before, and `PaymentGateway::refund()` and
`Payments::refund()` take an idempotency key.

### Added

- `Payment::hasApplied()`: whether a notification of this id, or a refund under this idempotency key, was applied.

### Changed

- `PaymentGateway::refund()` takes a third argument, `string $idempotencyKey`, which an adapter hands to its processor;
  `Payments::refund()` takes it too and passes it on.
- `Payments::refund()` does nothing when the payment already applied the key: a gateway that is its own processor
  records a refund at once under its key, and asking it again — all of the payment or part of it — was refused once
  what is left no longer covered it.

### Security

- `Refunds::grant()` counts the refunds executed and not confirmed yet: once a refund was asked of the processor, it
  no longer counted until the processor's notification, so that 70 and 70 could be granted on a payment of 100. What
  is left is now the payment's amount, less the refunds granted, and less the larger of what the processor confirmed
  and what was asked of it.
- `Refunds::execute()` hands the refund's identifier to the gateway as the idempotency key: a refund asked again,
  after a timeout or a crash, could be made twice by the processor.

## 0.1.0-alpha - 2026-11-15

### Added

- `Order`, `OrderLine`, `Adjustment`, `AdjustmentType` (`Option`, `Promotion`, `Proration`, `Tax`, `Shipping`, `Fee`,
  `Tip`),
  `SellableReference`, `Sellable`, `PricingContext`, `LineNotInOrder`, `UnknownSellable`.
  `Adjustment::$origin`, what gave an adjustment as its processor names it, kept in the `adjustments` JSON column
  under `origin`; a row without the key reads as an adjustment without one. `Order::adjustmentsByLine()`: the
  adjustments on lines grouped by line in one pass.
- Options and configured lines: `OptionSet`, `OptionDefinition` (text, choice, ink, draw, amount), `OptionKind`,
  `AmountRange`, an amount the buyer chooses within it — pay what you want, a donation, a tip — charged as the option's
  supplement, `TextConstraints`, `TextSource`, `PrintZone`, `OptionChoice`, `LineConfiguration`, `OptionValue`,
  `InvalidConfiguration`, `DrawRefused`, `OrderLocked::notPlaced()`; `Sellable::$options` and `withOptions()`;
  `OrderLine::$configuration`, `OrderLine::stored()` and `withDraws()`; `SellableReference::$configuration`, the
  fingerprint of a configured line's values, `configuredBy()`, `unconfigured()` and `fromValue()`, so that two
  configurations of one sellable are two lines; `Order::add()` and `OrderModifier::add()` take a configuration and
  return the line; `Order::recordDraws()`.
- Amounts counted with `phil/money` and taxes with `phil/tax`, which the bundle requires: `TaxRateResolver`, under
  `Application\Port`, returns its `TaxRate`.
- Order states (`OrderState`: cart, quoted, placed, cancelled), `Order::place()`, `Order::cancel()`, `OrderLocked`,
  `OrderModifier::place()`, which places through the order workflow when it is wired and takes who places. Quotes:
  `Order::quote()` and `reopen()`, `Quote`, `QuoteState`, `QuoteRefused`, `QuoteRepository`, `DoctrineQuoteRepository`,
  `Quotes`.
- The channel, the customer group, the delivery method and the promotion codes of an order, read by the price
  resolvers and the order processors; `OrderModifier::changeAudience()`, `chooseDeliveryMethod()`, `enterCode()`
  and `removeCode()`.
- `OrderModifier`, over the ports `SellableResolver`, `UnitPriceResolver` and `OrderProcessor`, which
  autoconfiguration tags `phil_commerce.sellable_resolver`, `phil_commerce.unit_price_resolver` and
  `phil_commerce.order_processor`.
- The `SellableOptions` port, tagged `phil_commerce.sellable_options`, read by `LineOptions` for `OrderModifier` and
  `OptionSupplementProcessor`, which charges what the options add as `Option` adjustments before the taxes; the
  `OptionDrawer` port, tagged `phil_commerce.option_drawer`, read by `OptionDraws`, which draws the options of a paid
  order once per unit.
- Channels: `Channel`, with `expireUnpaidOrders()`, `unpaidExpiryHours()` (24 by default) and `expiredRetentionDays()`
  (30 by default), columns `unpaid_expiry_hours` and `expired_retention_days`; `ChannelRepository` and
  `DoctrineChannelRepository` on `phil_commerce_channel`, `Channels`, `UnknownChannel`; the `SellableAvailability` port,
  tagged `phil_commerce.sellable_availability`, whose `offerThrough()` answers an `Offer` — a `Visibility`, `Listed`,
  `Unlisted` for the direct link only, or `Hidden`, then whether an order may hold it and whether its price is shown
  —, the strictest of every selection given by `SellableOffers` to the pages and read by `OrderModifier`, which
  refuses with `NotSoldThere` a line no order of its channel may hold.
- `TaxOrderProcessor` and `ConfiguredTaxRates`, on the `phil_commerce.tax_rates` configuration, whose dashed tax
  categories, zones and rate codes (`CA-QC`) are kept as written. `TaxOrderProcessor` reads the promotions of every
  line through `Order::adjustmentsByLine()`, so a recalculation is linear in lines and adjustments, and taxes each
  line with its `Option` and `Proration` adjustments.
- Prices that include the taxes: `Order::taxIncluded()`, `changeTaxIncluded()` and `includedTax()`, column
  `tax_included`; `OrderModifier::changeTaxIncluded()`; `TaxOrderProcessor` takes the taxes out of each line and marks
  them neutral; `Receipt::includedTaxes()`; `ReceiptPdf` prints them after the total, labels `included` and
  `taxes_included`.
- Orders stored in one row of `phil_commerce_order` with DoctrineBundle, indexed on the state and the moment placed: the
  attribute mapping, the column types `phil_commerce_order_lines` and `phil_commerce_adjustments`, a version column,
  `OrderRepository` and `DoctrineOrderRepository`. A configured line keeps its configuration in the `lines` column,
  under `configuration`, with its `version` (`LineConfiguration::VERSION`); an adjustment on it keeps the line's
  fingerprint. The mapping runs on SQLite, MySQL 8.4 and PostgreSQL 17: every `lines` column is quoted, and no JSON
  column declares a default.
- Payments: `Payment` and its states, `PaymentEvent`, `PaymentNotification`, `PaymentStart`, `OrderPayments`
  and `OrderPaymentState`, `PaymentRefused`, `InvalidNotification`; the `Payments` service and its outcomes; the
  `PaymentGateway` port, tagged `phil_commerce.payment_gateway`; `PaymentRepository` and
  `DoctrinePaymentRepository` on `phil_commerce_payment`; `PaymentWebhookController`. A refund notification in
  another currency than the payment's is refused (`NotificationOutcome::Refused`, 204). `Payments` takes the
  `OrderRepository`, the event dispatcher, the offline methods and a PSR-20 clock, all optional.
- `Order::countPaymentStart()` and `paymentsStarted()`, column `payments_started`: each payment started moves the
  order's version on, so of two payments started at once over the same copy of an order, the second commit fails as
  stale.
- Abandoned payments: `PaymentState::Abandoned`, `Payment::abandon()`, `Payments::abandon()` and
  `Payments::abandonStale()`; a checkout the buyer left can be abandoned, an abandoned payment frees its share, and a
  late notification still applies to it.
- Amending a placed order: `OrderAmendments`, `OrderPayments::overpaid()`.
- Deferred sales, one per order: `DeferredSalePolicy` (deposit, balance trigger, stock commitment, fulfilment, days to
  the due date) with `preorder()`, `installments()` and `layaway()`, `Deposit`, `BalanceTrigger`, `StockCommitment`,
  `Fulfilment`, `DeferredSaleState`, `DeferredSale` on `phil_commerce_deferred_sale`, `DeferredSaleRefused`; the
  domain events `DeferredSaleOpened`, `DepositReceived`, `BalanceCalled`, `DeferredSaleSettled`,
  `DeferredSaleCancelled`, `StockCommitted` and `StockReleased`, dispatched by their classes; the
  `Application\Contract\StockCommitments` port, tagged `phil_commerce.stock_commitments`; `DeferredSales`, which
  follows an order's payments, calls a balance by its trigger and the balances due in batches of at most 1,000, and
  says what is due and whether the goods may leave; `Domain\Contract\DeferredSaleRepository` and
  `DoctrineDeferredSaleRepository`, which lists the balances due through DBAL. The bundle requires
  `symfony/event-dispatcher-contracts`.
- `PaymentAttemptKey`, `PaymentAttemptPolicy`, `PaymentAttemptState`, `PaymentAttemptDecision`, `PaymentAttemptLimiter`;
  the `PaymentAttemptStateStore` port, under `Application\Port`.
- Receipts and credit notes: `Receipt`, `DocumentKind`, `Issuer`, `ReceiptRefused`; the `Receipts` service and the
  `phil_commerce.receipts` configuration, whose `receipt_prefix` and `credit_note_prefix` are refused when a prefix
  and `number_digits` exceed the 32 characters of a document number (`PhilCommerceBundle::DOCUMENT_NUMBER_LENGTH`),
  or when the two prefixes are equal, and whose `issuer.tax_numbers` codes are kept as written; the
  `DocumentNumbering` port and `DoctrineDocumentNumbering` on `phil_commerce_document_sequence`; `ReceiptRepository`
  and `DoctrineReceiptRepository` on `phil_commerce_receipt`. `Receipts::issue()` and `credit()` check again once
  the number is taken, under the series' lock, so two concurrent issues for one order give one receipt and a line is
  never credited twice. `DoctrineDocumentNumbering` reads the series' row again once locked, and creates a series'
  first row in a savepoint.
- The PDF invoice: `ReceiptPdf`, written by the native `Document` of `phil/paged-media`, which the bundle requires;
  Helvetica by default, or a TrueType font and its bold given by the application; PDF/A-2u for an archived receipt;
  the document's title, author and creation date are the receipt's. The minus sign, the narrow no-break space and the
  thin spaces print as their Windows-1252 equivalents, and a long description wraps below its line. The options of a
  configured line print below it, labels `option` and `to_draw`.
- The order's life cycle as the `phil_commerce_order` state machine of `symfony/workflow`, which the bundle requires:
  `OrderWorkflow`, `OrderMarkingStore`, the service `phil_commerce.order_workflow`, `OrderWorkflowPass`, which adds it
  to `workflow.registry`; `OrderLifecycle` (`quote()`, `place()`, `reopen()`, `cancel()`, `expire()`, `apply()`,
  `force()`, `changeStatus()`); the journal `OrderStateChange`, `Domain\Contract\OrderJournal` and
  `DoctrineOrderJournal` on `phil_commerce_order_state_change`; forced moves through the port
  `Application\Contract\TransitionForcing`, refused by `DenyForcing` by default, journalled with their reason and
  announced by `OrderStateForced`; `OrderCancelled`, dispatched by `OrderLifecycle` whenever an order ends cancelled —
  cancelled, expired or forced —, with its number, the state it left, its channel, its customer, whether it expired
  and who cancelled it; `Order::force()`, `OrderLocked::forcingRefused()` and `blocked()`; the application's
  statuses, `phil_commerce.order_statuses`, `Order::status()` and `changeStatus()`, cleared by each move,
  `OrderLocked::status()`.
- The customer of an order, `Order::customer()` and `assignCustomer()`, column `customer`, a stable identifier checked
  by `Identifier`, which refuses an email address.
- Gift options: `GiftOptions`, `Order::giftOptions()` and `offerAsGift()`, column `gift`;
  `OrderModifier::offerAsGift()`; `GiftWrapping`, the order processor of `phil_commerce.gift_wrapping`, which charges
  one `Fee` adjustment of origin `gift_wrap` or `gift_wrap:recycled` per wrapped order and refuses the options the
  store does not offer.
- Wish lists shared by a link where others buy: `WishList`, `WishListItem`, `Domain\Contract\WishListRepository`,
  `DoctrineWishListRepository` on `phil_commerce_wish_list`, `WishLists` (`create()`, `share()`, `shared()`,
  `buyFrom()`, `recordPurchase()`, listening to `OrderPurchased`), `Order::wishList()` and `buyFromWishList()`, column
  `wish_list`; `SecretToken`, 192 random bits shown once and stored as their SHA-256, which the bundle requires
  `ext-sodium` for.
- `OrderPurchased`, dispatched by `Payments` once per order when the payment that completes it is applied: the
  order's number, channel, customer and total.
- Manual discounts: `ManualDiscount` (`amount()`, `share()`), `Order::manualDiscounts()`, `grantManualDiscount()` and
  `withdrawManualDiscount()`, column `manual_discounts`; `OrderModifier::grantManualDiscount()` and
  `withdrawManualDiscount()`; `ManualDiscountProcessor`, tagged after the options and the catalogue's promotions and
  before the taxes, whose `Promotion` adjustments of origin `manual:<key>` share a discount on the whole order between
  its lines.
- Offline payments: `phil_commerce.offline_payments`, `Payment::declareOffline()`, `isOffline()`, `confirmReceived()`,
  `cancelOffline()` and `recordOfflineRefund()`, column `offline`; `Payments::declareOffline()`, `confirmOffline()`,
  `cancelOffline()` and `offlineMethods()`; `Payments::refund()` records an offline refund at once and
  `abandonStale()` leaves offline payments alone; `PaymentRefused::offline()` and `notOfflineMethod()`.
- Payment links that expire: `PaymentLink`, `Domain\Contract\PaymentLinkRepository`,
  `DoctrinePaymentLinkRepository` on `phil_commerce_payment_link`, `PaymentLinks` (`create()`, `open()`,
  `revokeAll()`), `phil_commerce.payment_links` (72 hours by default, 720 at most).
- Changes of placed orders, prepared, confirmed and versioned: `OrderChange`, `OrderChangeState`, `OrderChangeLine`,
  `OrderChangeRefused`, `Domain\Contract\OrderChangeRepository`, `DoctrineOrderChangeRepository` on
  `phil_commerce_order_change`, `OrderChanges` (`prepare()`, `confirm()`, `abandon()`); `Order::revision()` and
  `recordRevision()`, column `revision`.
- Expiry of unpaid orders: `Order::expire()` and `expiredAt()`, column `expired_at`; `OrderExpiry::sweep()` and
  `ExpirySweep`; `Domain\Contract\ExpiringOrders`, implemented by `DoctrineOrderRepository`, which deletes an expired
  order with its payments that captured nothing, its payment links, its changes and its journal;
  `phil_commerce.order_expiry` for orders of no channel the store knows.
- Refunds in two steps: `Refund`, `RefundState`, `Domain\Contract\RefundRepository`, `DoctrineRefundRepository` on
  `phil_commerce_refund`, `Refunds` (`grant()`, `execute()`, `withdraw()`), `phil_commerce.refunds.single_step`;
  `PaymentRefused::refundSettled()`; `OrderRefunded`, dispatched by `Refunds` once per refund executed, with the
  order's number, the refund's and the payment's identifiers, the order's channel and customer, and the amount.
- `Application\Contract\OrderShipments`, when an order or one of its lines left the store, aliased over
  `UnknownShipments`, which knows of none, for a logistics module or the application to replace.
- The document register: `DocumentType`, the ports `Application\Contract\DocumentTypes`, tagged
  `phil_commerce.document_types`, and `Application\Contract\DocumentSeries`, which `DoctrineDocumentNumbering`
  implements; `CoreDocumentTypes`, `DocumentRegister`, `phil_commerce.document_types`; two types never share a code or
  a prefix. Each type has a `Visibility` — listed among the buyer's documents, by direct link only, or kept for the
  store, the default —, receipts and credit notes listed; `DocumentRegister::listed()`, the key `visibility` of
  `phil_commerce.document_types`. The bundle requires `psr/clock`.
- The Flex recipe under `recipe/`: the bundle registered, `config/packages/phil_commerce.yaml` and the route of the
  webhook endpoint.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
