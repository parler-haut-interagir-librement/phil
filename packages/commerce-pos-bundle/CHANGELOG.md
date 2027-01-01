# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-pos-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.7.0-alpha.

### Added

- `RegisterPayments::cashRefunds()` gives what the cash refunds of a payment come to, in every session, and the
  difference between the cash given and what one refund of the whole would have given: several refunds round each on
  their own. Nothing is compensated.

### Changed

- Accepts `phil/api-contract-bundle` 0.4, the minor version its main branch opens, as well as 0.3.10.
- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.
- **Breaking** for a `CashSessionRepository` of your own: it gives every cash movement of a payment, with
  `cashMovementsFor()`.

### Fixed

- The approval of a recorded payment, and the cashier who holds or rings up a sale, are refused beyond 255 characters
  before anything is placed or paid: they reached the column, which the database refused with an error, or MySQL cut
  without a sign outside its strict mode.
- A note on a cash movement longer than 255 characters is refused, and the drawer stays as it was: its end was dropped
  without a sign.

## 0.6.0-alpha - 2026-12-29

It adds three columns: the [upgrade notes](UPGRADE.md) give the migration.

### Security

- With two processors of connected terminals, a notification signed by one could mark paid, failed, refunded or to
  review a payment taken on a terminal of the other: only the payment's reference was looked at. The payment's terminal
  must now name the adapter that verified the notification; any other is refused with `400`, and changes nothing. So is
  one for a payment whose terminal is gone, or changed its adapter; a retired terminal still settles what it took.
- A payment of the terminals' method that was never presented on a terminal is no longer settled by a notification: it
  is answered as unknown.
- **Migration.** On MySQL and MariaDB, the PIN of `Ann` no longer unlocks the register for `ann`, who has a PIN of
  their own: `BinaryKeysListener` gives the identifiers of people the `utf8mb4_bin` collation, and the repository
  tells apart two cashiers that differ by a trailing space. See [Upgrading to
  0.6](doc/installation.md#upgrading-to-06).
- **Migration.** On MySQL and MariaDB, the held sale, the layaway and the line notes of the order `A-1` are no longer
  found for `a-1`: `order_number` takes the same collation in the five tables that hold it, and so does the `line` of
  a note, in the same migration.
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.

### Added

- A register and a session may have a tax zone of their own: `Registers::create()` and `CashSessions::open()` take a
  `taxZone`, and `Register::sellIn()` changes a register's. A sale, online or offline, is taxed in the zone of its
  session, else of its register, else of the register's channel. A session keeps the zone it opens in, and an order
  the zone it was placed in. **Generate a migration**: the tables `phil_commerce_pos_register` and
  `phil_commerce_pos_session` have a new nullable column, `tax_zone`.
- `phil:commerce-pos:untaxed-sales` lists, by page, the offline sales imported without tax, and changes nothing. It says
  what it cannot tell: prices that included the taxes, and sales that really were exempt.
- An offline sale imported without any tax zone leaves a warning in the log, which names the register only.
- `ImportedSale::$shortLines` names the lines of an offline sale the stock no longer covered, with the units sold, and the
  answer of `OfflineSaleController` names them in `short`. **Generate a migration**: the table
  `phil_commerce_pos_imported_sale` has a new nullable column, `short_lines`.
- `RegisterCheckout::ringAlreadySold()` places a cart whose goods already left, whatever the stock says.
- The offline queue sends the sales the server refused again: `OfflineQueue.retry()`, and the action `retry` of the
  controller, for a button. Until now, a refused sale stayed in the browser with no way out of it.

### Changed

- Requires `doctrine/dbal` 4.6 by its name, which came with the ORM until now.
- Requires `ext-filter`, which PHP enables by default, for the options of `phil:commerce-pos:untaxed-sales`.
- **Break.** `OfflineSales` takes a `SaleTaxZones` before its optional gate and an optional logger after it, and
  `RegisterCheckout` a `SaleTaxZones` before its tip label and an optional `OrderLifecycle`, last. The container injects
  them; only an application that builds these services itself changes its call.
- `RegisterCheckout::start()` puts the cart in the tax zone of the session. A cart without a zone, which was sold without
  tax, is now taxed in the zone of its register's channel.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

### Fixed

- **An offline sale is taxed.** Imported without a tax zone, its order carried no tax at all: its total left them out,
  and so did its receipt and the reports. The order now takes the tax zone of the register, for prices with taxes
  added as for prices that include them, even when its channel closed since the sale. **The sales already imported are
  not corrected**: when taxes were added to the prices, their `discrepancy` is negative by the tax missing; when the
  prices included them, nothing on the imported sale shows it.
- An offline sale the stock no longer covers is imported instead of refused with `422`: the customer paid and left with
  the goods, and the sale stayed in the browser of the tablet.
- The notes of a cart's lines come in the same order on every database: MySQL sorted the punctuation of the references its
  own way.

## 0.5.0-alpha - 2026-12-26

### Changed

- **Break.** The errors of `OfflineSaleController` are RFC 9457 problems, `application/problem+json`, with a stable
  `type` (`urn:phil:problem:offline-sale:conflict`…) and fixed words, instead of `{"error": …}` with the message of
  the exception, which could name a session or come from `phil/commerce-bundle` or `phil/money`. The statuses are the
  same, and the queue of the register reads only them. The reason goes to the log, as a warning. The controller takes
  an optional `LoggerInterface`, last.
- Requires `phil/api-contract` 0.2, `phil/api-contract-bundle` 0.3 and `psr/log`. The class of the answers works
  without registering the bundle.
- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- Requires `phil/api-contract-bundle` 0.3.10-alpha; earlier versions are no longer accepted.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.4.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

### Security

- An offline sale already imported is answered to its own session only. Sent again with another session, its id is
  refused with the `409` of a number already taken, worded as for an order started elsewhere: before, the endpoint
  answered `200` with the discrepancy found when it was imported, which a cashier of another session could read by
  sending a sale's id.

## 0.3.1-alpha - 2026-12-16

### Security

- The thermal receipt prints every control character of a text as a space: an ESC or a GS in a product name, a
  label or a header line reached the printer as an ESC/POS command, opening the cash drawer or cutting the roll. A
  byte that is not UTF-8 is printed as a question mark.
- Requires `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`.
- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.0-alpha - 2026-12-15

`RegisterSaleRepository` has four new methods, and the table
`phil_commerce_pos_line_note` is new.

### Added

- A free note on a line of the cart — "gift wrap", "for Marie" —, printed under the line on the receipt:
  `LineNotes::write()` and `LineNotes::of()`, the entity `LineNote` (table `phil_commerce_pos_line_note`, 64 characters
  on one line at most), `RegisterSaleRepository::findLineNote()`, `addLineNote()`, `removeLineNote()` and
  `lineNotesOf()`.
- Payment by QR code: `QrPayments::present()` starts a payment by an online method of the core,
  `qr_payment_methods`, none by default, and gives its page to show as a QR code (`QrPayment`); `QrPayments::settle()`
  counts it in the session once captured, once only. A gateway that gives no page sees its payment given up.
- Discount labels read by the scanner: `discount_labels`, by barcode, an amount or a share off and a reason;
  `DiscountLabels::apply()` grants the core's manual discount, on the item the label is stuck on or on the whole cart,
  and leaves any other code to the till. The same label read twice on one line is refused.
- The thermal receipt, 32 or 48 columns (`ReceiptWidth`): `ThermalReceipt::lines()` and `text()` print each item with
  its options, discounts and note, the taxes added or included, the total, the payments, the cash rounding, the change
  and "You save", every amount whole on its item's first line. Its words and decimal separator are `receipt`'s.

### Changed

- Accepts `phil/ddd-bundle` 0.4, the minor version its main branch opens, as well as 0.3.
- Accepts `phil/money` 0.2, the minor version its main branch opens, as well as 0.1.

### Security

- Requires `phil/safe-http` 0.5.0-alpha, released beside this version with its security fixes (credentials kept on the
  first origin across redirects, host lookup bounded by the timeout); earlier versions are no longer accepted. A host
  that resolves to no address now fails as unreachable rather than refused.
- Requires `phil/commerce-bundle` 0.5.7-alpha, released beside this version, which requires the security release of
  `phil/safe-http`; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-11

`RegisterSaleRepository` has a new method, and four tables new columns.

### Security

- Requires Symfony UX 3.9 (`symfony/stimulus-bundle`), for its hardening of the requests the components answer; earlier
  versions are no longer accepted.

### Added

- The drawer counted note by note: `CashSessions::close()` takes a `DrawerCount` — how many of each denomination —
  as well as one amount, and the session keeps it (`CashSession::countDetail()`, column `count_detail`).
- The drawer counted blind, `closing.blind`, off by default: `CashSessions::report()` of an open session throws
  `PosRefused`, unless `reveal: true`.
- A cash difference approved beyond a threshold, `closing.approval_threshold`, none by default: a close over or short
  by more waits (`CashSession::awaitsApproval()`, `CashSessions::awaitingApproval()`) until someone other than the
  person who closed it approves it (`CashSessions::approve()`; columns `approval_required`, `approved_by`,
  `approved_at`).
- A terminal status the adapter does not know: an adapter throws `UnknownTerminalStatus` from `read()`, and
  `TerminalPayments::notify()` sets the payment aside for review, answered as refused, instead of guessing; a known
  status that moves it, or `TerminalPayments::resolveReview()`, takes it off the list. `TerminalPayments::toReview()`,
  `SessionReport::$toReview`, `RegisterSaleRepository::terminalPaymentsToReview()`; columns `needs_review`,
  `unknown_status` and `unknown_status_at` of `phil_commerce_pos_terminal_payment`. The fake terminal reads an event
  no `PaymentEvent` names as such a status, and `FakePaymentTerminal::notification()` takes one as a string.
- "You save": `RegisterCheckout::ring()` asks the new port `ReferencePrices` for the price struck through beside each
  line and keeps what the lines save with the sale (`RegisterSale::savings()`, column `savings`), the order unchanged.

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.5-alpha - 2026-12-08

### Security

- `TerminalNotificationController`, outside any login, reads a notification with `RequestBody::read()` of
  phil/safe-http: a `Content-Length` that declares more than `MAX_BODY` is answered `413` before a byte is read, where
  the body was read to one byte past the limit first; a body without a length, or longer than its length says, is still
  read to one byte past it and no further. Requires `phil/safe-http` 0.3.0-alpha.
- `OfflineSaleController` reads a sale with `RequestBody::read()` too, to `MAX_BODY`, 1 MiB, the default ceiling of
  phil/safe-http: a longer body is answered `413` — before a byte is read when its `Content-Length` says so, else once
  one byte past the ceiling is read —, where the whole body was read into memory first.
- Requires `phil/commerce-bundle` 0.5.5-alpha, whose payment webhook refuses a body declared too long before reading it,
  and whose messages no longer copy a client address; earlier versions are no longer accepted.

## 0.1.4-alpha - 2026-12-01

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.

### Security

- Requires `phil/commerce-bundle` 0.5.4-alpha, which bounds the body of a payment webhook it reads before the gateway
  verifies it, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.

## 0.1.3-alpha - 2026-11-29

### Security

- `TerminalNotificationController`, which anyone may post to, checked its limit of 64 KiB after reading the whole
  body. It reads the stream to one byte past `MAX_BODY` and no further, before any adapter verifies the signature.

## 0.1.2-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.1.1-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `symfony/polyfill-php86` 1.43), and of each
  development requirement (`doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2,
  `symfony/password-hasher` 8.2, …).
- It requires `phil/commerce-bundle` 0.5, the minor released the same evening.

### Fixed

- It requires `phil/commerce-bundle` 0.4, the version published on 2026-11-20, beside which its requirement of 0.2 or
  0.3 kept it from installing.

### Security

- The fake terminal signed its notifications with the HMAC under `%kernel.secret%` itself, which other bundles keyed
  their own hashes with. `FakePaymentTerminal` derives its key by HKDF-SHA256 under `phil_commerce_pos.fake_terminal`
  (`FakePaymentTerminal::USAGE`); a test that signs a notification by hand derives the same key.

## 0.1.0-alpha - 2026-11-20

### Added

- `Register` (with its `RegisterRole`, main or mobile, column `role`), `CashSession`, `CashMovement`, `RegisterSale`
  (with `tip()`, the `tip` and `currency` columns of `phil_commerce_pos_sale`, and the `preset` it was sold under),
  `SessionPayment`, `HeldSale`, `Layaway`, `ImportedSale`, `Terminal`, `TerminalPayment`, `SalePreset`, `CashierPin`;
  `SessionState`, `CashMovementKind`, `LayawayState`; `CashRounding`; `PosRefused`, `CashierPinRefused`. Every moment
  is a `datetime_utc_immutable` column, kept in UTC.
- `Registers`, with one main register per location and terminals that take PIN payments only at a main register;
  `CashSessions`, `SessionReport`, `RegisterCheckout`, `RegisterPayments`, `CashTender`, `Layaways`, `OfflineSale`,
  `OfflineSales`; `RegisterGateway`, the core's `PaymentGateway` for `cash` and the recorded methods.
  `RegisterCheckout::resume()` picks a held sale up at the register that held it or at the main register of its
  location, and `ring()` takes a `SalePreset`, refusing a cart without a customer under a preset that identifies one.
  `CashSessions::report()` reads the tips from the sales. `Layaways::open()` refuses an order that is not placed, or
  one already put aside, with `PosRefused`.
- Sessions at prices that include the taxes: `CashSessions::open(..., taxIncluded: true)`, column `tax_included`;
  `RegisterCheckout::start()` prices a cart as its session sells, `ring()` refuses a cart priced otherwise, offline
  sales follow their session, and a tip share leaves the included taxes out.
- Offline sales: `OfflineSale` bounds `total`, `tip` and the payments to 0 to 10^12 and a line to 100000 units, and
  reads `rung_at` as RFC 3339 with an optional fraction — `toISOString()` included —, refusing a date or time that
  does not exist. The port `Application\Contract\OfflineSaleGate` binds an offline sale's cashier and session to whoever
  sends it, and `OfflineSaleForbidden`.
- Connected terminals driven by the server: the port `Application\Contract\PaymentTerminal`, one adapter per
  processor, tagged `phil_commerce_pos.payment_terminal`; `TerminalPayments` (charge, cancel, notify), `TerminalGateway`,
  the core's `PaymentGateway` for the terminals' method, `TerminalAdapters`, `TerminalCharge`;
  `TerminalNotificationController`, which answers `200`, `400` or `413`; and `FakePaymentTerminal`, the `fake` adapter,
  reset by the kernel between requests.
- `SalePresets`; `CustomerDisplay` and `DisplayedCart`, which show nothing about the person; `TillDraws`, `PendingDraw`
  and the port `Application\Contract\TillDrawForm`, tagged `phil_commerce_pos.till_draw_form`, for draws entered at the
  counter once the order is paid; `CashDifferences` and `CashDifferenceReport`; `CashierSwitch`, the cashier switch by
  PIN — off by default, PINs hashed by Symfony PasswordHasher, weak PINs refused, attempts bounded by a rate limiter
  keyed by register and user.
- `RegisterRepository`, `CashSessionRepository`, `RegisterSaleRepository`, and `DoctrinePosRepository`, whose queries
  sort with PHP's `SortDirection`.
- `PhilCommercePosBundle`, extension alias `phil_commerce_pos` (`recorded_methods`, `tip_label`, `layaway_deposit`,
  `cash_difference_threshold`, `terminals.method`, `terminals.fake`, `cashier_pin.enabled`, `cashier_pin.limiter`),
  which refuses to load without `PhilCommerceBundle` and adds `assets/src` to AssetMapper's paths under
  `@phil/commerce-pos-bundle`.
- `OfflineSaleController` reads only a body sent as `application/json` (`415` otherwise), answers `403` for
  `OfflineSaleForbidden`, and answers `422` for a malformed sale, one whose amounts overflow once re-priced or one
  paid by a method the register does not take, without blocking the queue behind it.
- The Stimulus controller `offline-queue`, fetched lazily, with its queue and `IndexedDbStore`, in `assets/`: the main
  register's sales wait in an IndexedDB database. The queue never follows a redirect, so an expired session keeps the
  sale; it waits on no answer, 401, 408, 429 and 5xx, counts a 2xx as done only when its body names the sale, and
  removes a sale by its id, so two tabs flushing the same database drop nothing unsent. `OfflineSales` imports only
  into a main register's session, and never over an existing order.
- The Flex recipe in `recipe/0.1`: the bundle registered, its defaults needing no configuration file.
- The documentation in `doc/`, one file per topic, indexed by the README; the installation guide lists
  `ext-mbstring` among the requirements.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
- Refunds under an idempotency key, the one of the core's `PaymentGateway::refund()`: `RegisterGateway` records a
  refund under its key, so that one asked again is recorded once; `TerminalGateway` hands the key to the adapter, and
  `PaymentTerminal::refund()` takes it, for the processor; `FakePaymentTerminal::refunded()` lists it.
  `RegisterPayments::refundCash()` and `refundRecorded()` take the key: a cash refund asked again under its key gives
  nothing more and moves no cash.
