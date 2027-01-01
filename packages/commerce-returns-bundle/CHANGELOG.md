# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-returns-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.7.0-alpha.

**When upgrading:** if the application registered an exporter or an eraser of its own under the module name
`commerce.returns`, remove it: phil/privacy-bundle refuses two modules of one name.

### Security

- With `phil/privacy-bundle` 0.6.4 or later, the returns of a customer are part of their access and erasure requests;
  they were missing from both, and an erasure reported done left their notes, the tracking of their labels and the
  identifier of the customer in the returns without a receipt, their locks and their credit notes. See [Personal
  data](doc/returns.md#personal-data).

### Added

- The port `CustomerReturns`, which reads and erases every return of a customer.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

### Fixed

- A return asked for after another was cancelled takes the units that one left, with their cents, in its value and in the
  taxes of its credit note: it was given the cents of units still held by another return, so that the returns of a whole
  line could come to a few cents more or less than the line. The returns already asked for keep what they are worth.

## 0.6.0-alpha - 2026-12-29

### Security

- **Migration.** On MySQL and MariaDB, the returns, the credit notes and the lock of the order `A-1` are no longer
  found for `a-1`, whose returns were refused or cut short by those of the other: `BinaryKeysListener` gives
  `order_number` the `utf8mb4_bin` collation in the three tables. See the [upgrade notes](UPGRADE.md).
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-stored-value-bundle` before 0.4: on MySQL and MariaDB, the store credit of `Ann` was spent by
  `ann`. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-logistics-bundle` before 0.7: on MySQL and MariaDB, the reservations and shipments of the
  order `A-1` were taken for those of `a-1`. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-promotions-bundle` before 0.4: on MySQL and MariaDB, the uses of a promotion by `Ann` counted
  against `ann`. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-catalog-bundle` before 0.4: on MySQL and MariaDB, the community copy of `Ann` was taken for
  one of `ann`. Run its migration on MySQL and MariaDB.
- The slip of a return without a receipt no longer prints the customer's identifier as its order number: it prints no
  order. **Breaking**: `ReturnSlip::$orderNumber` is `null` for such a return; a `ReturnSlipRenderer` of your own leaves
  the order out.
- The store credit of a return without a receipt no longer keeps the customer's identifier as an order number.

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- The documentation says how the restocking fee is rounded, and how to give back what an exchange without a receipt
  does not take.

### Fixed

- A return and its credit note are stored on MySQL and MariaDB: the column `lines`, a reserved word there, is quoted,
  and no longer breaks every `INSERT` and `UPDATE`.
- An order paid in full by an exchange is announced by `OrderPurchased`, once: it never was, so that its courses,
  downloads and seats were not granted. An order already paid that way is not announced afterwards: grant by hand what
  it bought, as the [upgrade notes](UPGRADE.md#orders-an-exchange-paid-in-full) say.
- `Returns::label()` gives back the label the return already has, instead of buying another and losing the first one's
  tracking number. `replace: true` asks for a new one.
- A long reason wraps in its column on the return slip, instead of running off the page — in French, "Non conforme à la
  description" did.

## 0.5.0-alpha - 2026-12-26

It adds two columns: the [upgrade notes](UPGRADE.md) give the migration.

### Added

- `deliveryTaxes()` on `ReturnRequest` and `ReturnCreditNote`: the taxes of the delivery charge given back, apart from
  it. `ReturnRequest::request()` takes them last, zero by default.

### Changed

- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- A return that gives the delivery back gives its taxes back too: only the charge was, and the credit note, the refund
  and the store credit all lacked them — 1.50 on a delivery of 10.00 taxed at 15 %. The taxes come back as invoiced; when
  a promotion reduced the delivery, they already were on the reduced charge.

### Security

- Refuses `phil/commerce-stored-value-bundle` before 0.3.1-alpha when installed, which issued the gift cards of an order
  whose money had not come in.

## 0.4.0-alpha - 2026-12-22

### Changed

- The development requirements take `phil/commerce-catalog-bundle` 0.3 and `phil/commerce-stored-value-bundle` 0.3, the
  minor versions published on 2026-12-18, and no earlier ones.
- `GuestReturnLinks::sign()` takes the email address after the order number, and `verify()` the `GuestContacts` before
  the moment: an application that calls them itself passes both. The links sent before the update open nothing more;
  their holders ask for a new one.

### Fixed

- A link of a return without an account lasts `guest_returns.link_minutes` on the day the clocks change too, instead of
  an hour more or less.

### Security

- The link of a return without an account (VA08) is signed for the address it was asked for, as a keyed digest, and no
  longer for the order number alone: once the order's address is corrected or erased, the links sent before are refused.

## 0.3.0-alpha - 2026-12-18

### Changed

- The development requirements take `phil/commerce-promotions-bundle` 0.2 and `phil/paged-media` 0.2, the minor versions
  published on 2026-12-16, and no earlier ones.
- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.
- The development requirements take `phil/commerce-logistics-bundle` 0.6, the minor version released with it, and no
  earlier one.
- The development requirements take `phil/commerce-promotions-bundle` 0.3, the minor version released with it, and no
  earlier one.

## 0.2.2-alpha - 2026-12-16

### Changed

- Requires `phil/ddd-bundle` 0.4 and `phil/money` 0.2, the minor versions published on 2026-12-15, and no earlier ones.
- The development requirements take `phil/commerce-catalog-bundle` 0.2, the minor version published on 2026-12-15, and
  no earlier one.
- The development requirements take `phil/commerce-logistics-bundle` 0.5, the minor version published on 2026-12-11, and
  no earlier one.

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-11

Nothing changes in the schema: the shop's reason is kept in the JSON of a return's lines, and a return without a
receipt under the order number `no-receipt:` and the customer.

### Added

- The shop's own reasons of return: `shop_reasons.reasons` lists them by code, each under one of the module's reasons,
  which says whether the shop is at fault; `ShopReasons` lists them, and a line names one by `shop_reason`, kept on
  `ReturnLine::$shopReason` and printed on the slip from the translation of `phil_commerce_returns.shop_reason.<code>`.
  With `shop_reasons.required_from_staff`, on by default, a return asked with `byStaff: true` names one for each line;
  an integration or a customer may still give the module's reason alone.
- Returns without a receipt (LS-11), refused by default: `receiptless.mode` takes them as `credit_or_exchange` or
  `refund`. `Returns::requestWithoutReceipt()` values each unit at the lowest price it sold at over
  `receiptless.price_days`, from the application's new `RecentPrices`, and holds each customer to
  `receiptless.max_returns` — one by default — and `receiptless.max_value` over `receiptless.period_days`; the
  customer's returns without a receipt are locked before they are counted. Such a return is refused as a refund unless
  the mode is `refund`, and then paid out by the till as the settlement's shortfall.
- `ReturnRequest::isReceiptless()` and `ReturnRequest::RECEIPTLESS`; `ReceiptlessPolicy`, `ReceiptlessMode`,
  `ShopReason`; `ReturnRefused::unknownShopReason()`, `shopReasonMissing()`, `shopReasonMismatch()`,
  `reasonMissing()`, `receiptlessRefused()`, `noRecentPrice()`, `receiptlessLimit()` and `receiptlessRefund()`.

### Changed

- `Returns::request()` and `GuestReturns::request()` take a line's `reason` or its `shop_reason`, and
  `Returns::request()` a last argument, `byStaff`. `Returns` takes three optional last arguments: `reasons`,
  `receiptless` and `prices`.
- An order whose number starts with `no-receipt:` takes no return: it would read and lock a customer's returns
  without a receipt.

## 0.2.0-alpha - 2026-12-08

A change of contract and of schema in alpha, a minor bump: `ReturnRepository` gains `lockOrder()`, and the module a
table, `phil_commerce_return_order_lock`. The migration on MySQL, which `doctrine:migrations:diff` writes:

```sql
CREATE TABLE phil_commerce_return_order_lock (requests INT NOT NULL, version INT DEFAULT 1 NOT NULL, order_number VARCHAR(64) NOT NULL, PRIMARY KEY (order_number));
```

### Added

- `Domain\Model\ReturnOrderLock`, the lock of an order's returns: one row per order in
  `phil_commerce_return_order_lock`, under a version; `DoctrineReturnRepository::lockOrder()` inserts it at the order's
  first request and changes it at each later one.

- Returns without an account (VA08): `GuestReturns`, enabled by `guest_returns`, opens a guest order's returns with
  its number and the email address given at checkout, which the application tells through the new contract
  `GuestContacts`. `open()` gives the token of a signed link for the application to send to that address;
  `order()`, `returns()` and `request()` then read the order, list its returns and ask for one. `GuestReturnLinks`
  signs the tokens with an HMAC-SHA256 under a key derived from `guest_returns.secret`; `guest_returns.link_minutes`
  bounds them, a day by default, and `guest_returns.rate_limiter` the links asked for each order.
- `ReturnRefused::guestNotFound()` and `ReturnRefused::guestLinkInvalid()`.
- `ext-sodium` is required, for the base64url of the links.

### Changed

- `ReturnRepository` declares `lockOrder(string $orderNumber)`, which `Returns::request()` calls before it reads the
  returns of the order. A repository of the application's own implements it: a lock, or a version compared and swapped,
  in the same transaction as the return it adds.

### Security

- An unknown order, an order bought with an account, one with no address on file and an address that does not match
  get the same refusal of a guest return, after the same work — the addresses compared as SHA-256 digests in constant
  time —, so that the refusal tells nothing of which it was.
- Two requests of one order made at once no longer hold the same units: each read the returns already holding units,
  found the same ones and wrote its own, so that more units than the order had were returned and refunded. The second
  request's flush is now refused — Doctrine's `OptimisticLockException`, or `UniqueConstraintViolationException` when
  both were the order's first —, and retried, it counts the first one's return.
- Requires `phil/commerce-bundle` 0.5.5-alpha, whose payment webhook refuses a body declared too long before reading it,
  and whose messages no longer copy a client address; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-01

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.
- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.
- The development requirements accept `phil/commerce-stored-value-bundle` 0.2, the minor version of its main branch and
  no earlier one, so that the package installs on its own beside that bundle.

### Security

- Requires `phil/commerce-bundle` 0.5.4-alpha, which bounds the body of a payment webhook it reads before the gateway
  verifies it, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.

## 0.1.1-alpha - 2026-11-24

### Added

- `LogisticsRestocking`, the `Restocking` of `phil/commerce-logistics-bundle` 0.2 or later, enabled by the
  configuration `logistics_restocking` — off by default — and its `location`, null for where each SKU left from: the
  resellable units of a product line go back in its stock under the return's order, at the cost they left at when its
  costing is on. The package conflicts with the logistics module below 0.1.1.

### Fixed

- It requires `phil/commerce-bundle` 0.4, the version published on 2026-11-20, beside which its requirement of 0.2 or
  0.3 kept it from installing.

### Changed

- It requires `phil/commerce-bundle` 0.5, the minor released the same evening.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `symfony/event-dispatcher-contracts` 3.8, `symfony/translation-contracts` 3.8), and of each development requirement
  (`doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

## 0.1.0-alpha - 2026-11-20

### Added

- `ReturnRequest`, `ReturnLine`; `ReturnState` — with `AwaitingInformation` and `Expired` —, `ReturnReason`,
  `ItemCondition`, `Resolution`, `DeliveryRefund`; `ReturnRefused`. A return keeps the discounts of the specials it
  breaks (`specialCharges()`), the delivery it gives back (`deliveryRefund()`), its `ReturnLabel` and its slip
  number, and erases its free text on `anonymize()`.
  `ReturnLine` keeps the units of its order line earlier returns hold (`returnedBefore`, `returned_before` in the
  stored lines): returns of one line in several parts add up to what the line came to, to the minor unit.
- `Returns`, `Settlement`, `ReturnPolicy`; `ReturnsGateway`, the core's `PaymentGateway` for the method `exchange`.
  `ReturnValuation`: a set comes back whole, a special's discount disappears when one of its products comes back —
  taxes it saved included, pair by pair, never below zero —, and the delivery charge comes back once per order as
  `delivery_refund` says. `Returns::askForInformation()`, `provideInformation()`, `expire()`, `label()` and
  `anonymize()`; the window from the last shipment (`window_from`); a rate limit per customer (`rate_limiter`).
  `Returns::refund()` and `exchange()` skip the order's payments of method `exchange`, whose refund moves no value;
  their part is in the shortfall. A refund a gateway fails goes to `Settlement::$failures`, so the refunds already
  sent stay recorded with the return's resolution. `Returns::request()` reads each holding return's lines, the
  order's lines and its adjustments once per request: its cost is linear in lines and returns.
- The ports `Restocking`, tagged `phil_commerce_returns.restocking` by autoconfiguration and given the order line's
  reference read back by `SellableReference::fromValue()`, a configured line's fingerprint included, and
  `StoreCreditGranter`, with `StoredValueStoreCredit` on `phil/commerce-stored-value-bundle`.
- `ReturnCreditNotes` and `ReturnCreditNote`: the credit note of a return, part of a line included, numbered in the
  core's series of credit notes. `ReturnSlips`, `ReturnSlip` and `ReturnDocumentTypes`: the slip of an authorized
  return, numbered in the series `return_slip`, drawn by `PagedMediaReturnSlips` on `phil/paged-media`, with the
  translations of the domain `phil_commerce_returns` in English and French.
- The events `ReturnStateChanged`, `ReturnSettled` and `ReturnCreditNoteIssued`, identifiers and amounts only.
- The ports `SetParts`, `SpecialDiscounts`, `ShipmentDates`, `ReturnLabels` and `ReturnSlipRenderer`, with
  `CatalogSetParts`, `PromotionSpecials` and `LogisticsShipmentDates`, registered beside their modules.
- `ReturnRepository` and `DoctrineReturnRepository`, with the authorized returns waiting since a moment and the
  credit notes.
- `PhilCommerceReturnsBundle`, extension alias `phil_commerce_returns` (`window_days`, `window_from`,
  `restocking_fee`, `delivery_refund`, `expiry_days`, `rate_limiter`, `slips`), which refuses to load without
  `PhilCommerceBundle`.
- The Flex recipe in `recipe/0.1`: the bundle registered, its defaults needing no configuration file.
- The documentation in `doc/`, one file per topic, indexed by the README; the installation guide lists
  `ext-mbstring` among the requirements.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
- Refunds under an idempotency key, the one of the core's `PaymentGateway::refund()`: `Returns::refund()` and
  `exchange()` refund each payment under the return's id and the payment's, the same on every try, and
  `ReturnsGateway` records a refund under its key, so that one asked again is recorded once.
