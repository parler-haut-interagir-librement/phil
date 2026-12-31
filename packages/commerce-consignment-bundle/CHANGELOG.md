# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-consignment-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.1-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.
- The development requirements take `phil/commerce-returns-bundle` 0.7, its latest security release, and no earlier one.
- Refuses `phil/commerce-returns-bundle` before 0.7, its latest security release, when installed.

## 0.5.0-alpha - 2026-12-29

### Security

- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-returns-bundle` before 0.6: on MySQL and MariaDB, the returns of the order `A-1` were counted
  against the order `a-1`. Run its migration on MySQL and MariaDB.
- Requires `phil/commerce-logistics-bundle` 0.7, and no longer accepts the versions before it, where, on MySQL and
  MariaDB, the reservations and shipments of the order `A-1` were taken for those of `a-1`. Run its migration on MySQL
  and MariaDB.

### Changed

- **Break.** A consignor's share, and the margin of a sale `ShippedOrders` writes, are computed on the price paid for
  the line, its options, promotions and discounts included, before added tax: they were computed on the unit price
  before them. Sales already written keep their amounts. Pay what is owed first when the former share was promised.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- Tested with `phil/invoicing-bundle` 0.3; the bridge still works with 0.2.

## 0.4.0-alpha - 2026-12-26

### Changed

- **Break.** Two tables are added, `phil_commerce_consignment_payout_lock` and `phil_commerce_consignment_receipt`:
  write their migration, and fill the second from the ledger's entries, as
  [Upgrading from 0.3](doc/installation.md#upgrading-from-03) shows.
- **Break.** A receipt is written once at a location: a second one of the same reference is refused with
  `ConsignmentRefused`. An application that receives several deliveries under one reference gives each a key, the new
  last argument of `Receipt::of()`.
- **Break.** The port `LedgerRepository` gains `hasReceipt()` and `addReceipt()`, and `ConsignorRepository` gains
  `lockPayouts()`. An application with its own adapter keeps the key of a receipt unique at its location, and refuses
  the second commit of two that took the lock of the same consignor and currency.
- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- The development requirements take `phil/commerce-returns-bundle` 0.5, the minor version its main branch opens, and no
  earlier one.

### Security

- Two payouts to one consignor written at once no longer pass the balance together: each read the balance before the
  other was written, and only the same key was refused. The second flush now throws `OptimisticLockException`, or
  `UniqueConstraintViolationException` for the first payout to that consignor; try again with a new entity manager.
- A receipt sent twice no longer opens its layers again nor adds its units to stock a second time, even from two
  requests at once.
- A CSV cell that starts with one of the signs `=`, `+`, `-` and `@` in full width, which some spreadsheets read as
  the ASCII ones, is written after an apostrophe too: it could run as a formula.

## 0.3.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/commerce-returns-bundle` 0.4, the minor version released with it, and no
  earlier one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.3.0-alpha - 2026-12-18

### Added

- `ConsignorPayouts::correctShare()` (and `Ledger::correctShare()`): what a sale owes its consignor, corrected after the
  fact with an entry of its own, of the new kind `corrected`, under the sale's reference. The payouts and the statements
  already issued never change; the next statement carries the difference, and a statement issued again for its period
  lists the same lines. A return of a corrected sale gives back the correction's part of its units.
- `SaleInvoiceLines`, for `phil/invoicing-bundle` 0.2.0-alpha or later (suggested, and in conflict below it): one
  invoice line per layer a sale took units from, with the consignor who owned them and the terms of their layer as its
  beneficiary; the shop's own units have none.
- `ConsignmentTerms::describe()`: the terms in words, as an invoice line repeats them.

### Changed

- `SaleLine` holds the unit price of its units and the terms of their layer (`null` for the shop's own): its
  constructor takes them after the margin.

- Requires `phil/ddd-bundle` 0.5 and `phil/ddd` 0.1, the shared vocabulary of the bundles with a Domain layer.
  `ConsignmentRefused` implements `Phil\Ddd\Exception\DomainError`, and the values the ledger refuses throw
  `Phil\Ddd\Exception\InvalidValue` instead of the bundle's own `Domain\Exception\InvalidValue`, removed with no alias:
  an application that catches it changes its `use`. Its checks of an identifier and of a quantity move to
  `Domain\Service\LedgerInput`.
- The development requirements take `phil/invoicing-bundle` 0.2 and `phil/tax` 0.1, for the tests of `SaleInvoiceLines`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.
- Requires `phil/commerce-logistics-bundle` 0.6, the minor version released with it, and no earlier one.
- The development requirements take `phil/commerce-returns-bundle` 0.3, the minor version released with it, and no
  earlier one.

## 0.2.0-alpha - 2026-12-16

### Added

- `ReturnsRestocking`, the `Restocking` of `phil/commerce-returns-bundle`, registered with that bundle under the
  option `returns_restocking` (on by default, with an optional `location`): the resellable units of a received return
  go back to the owners the ledger sold them from, at the price they sold at, then on the shelf under the order's
  number, where they left from or at the returns area.
- `ConsignmentStock::takeBack()`, which takes back what a customer returns under a reference: the units the ledger sold
  under it go back to their owners, the others — shipped before the ledger was installed — only on the shelf; and
  `Ledger::returnable()`, the units of a sale not returned yet.
- `SingleRestockingPass`, which stops the container when the returns module's `logistics_restocking` is on beside
  `returns_restocking`: each returned unit would go back on the shelf twice.

### Changed

- Requires `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.
- Requires `phil/commerce-logistics-bundle` 0.5, the minor version published on 2026-12-11, and no earlier one.

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/commerce-logistics-bundle` 0.5.1-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.1.3-alpha - 2026-12-08

### Security

- Requires `phil/commerce-bundle` 0.5.5-alpha, whose payment webhook refuses a body declared too long before reading it,
  and whose messages no longer copy a client address; earlier versions are no longer accepted.
- Requires `phil/commerce-logistics-bundle` 0.4.0-alpha, which no longer counts the units of two returns, or two
  receipts, taken at once twice; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-01

### Security

- Requires `phil/commerce-bundle` 0.5.4-alpha, which bounds the body of a payment webhook it reads before the gateway
  verifies it, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.
- Requires `phil/commerce-logistics-bundle` 0.3.2-alpha, which ships an order only once it is paid or otherwise
  authorized, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.

## 0.1.1-alpha - 2026-11-29

### Fixed

- Accepts `phil/commerce-logistics-bundle` 0.3 beside 0.2: the constraint `^0.2@dev` refused its current line.

## 0.1.0-alpha - 2026-11-24

### Added

- `Owner`, the shop or a consignor; `ConsignmentTerms`, a share per unit in `Money` or a commission in parts per
  million; `ReceiptLine`, bought at a unit cost or consigned on terms, and `Receipt`, up to 500 lines at one location,
  optionally against a purchase order.
- `StockLayer`, units of one SKU at one location of one owner on the same terms, versioned, with its origin receipt;
  `LedgerEntry`, every movement — received, adopted, sold, returned, transferred, counted —, with the unit price,
  revenue and cost of a sale or a return, instants in UTC.
- `IssueOrder`: owned first, consigned first or oldest first, the oldest receipt first within each group.
- `Ledger`: receipts, the split by owner, sales in the issue order, returns to the layers they left at the price they
  were sold at, transfers that keep owner, terms and instant, counts of every owner or of one; every operation checked
  before a unit moves.
- `Margin` and the `MarginCalculator` port, with `StandardMargins`: the price less the cost for the shop's units, the
  commission for consigned ones, a rate split with `Money::allocate()`; `Sale`, with what each consignor is owed.
- `ConsignmentStock`, which writes the ledger then moves the stock through the `StockMovements` port, adopts stock
  already on hand without exceeding it, and `ConfiguredIssueOrder` behind the `IssueOrderPolicy` port.
- `ConsignmentAgreement` and `ConsignorAgreements`: the versions of each consignor's agreement — term, `UnsoldPolicy`
  (`ReturnToConsignor`, `Extend` with its extensions, `BuyOut`) and `StatementFrequency` —, the first from any instant,
  each next one never before it is written, so that a change never rewrites the units received before it.
- `ConsignorStatement` and `ConsignorStatements`: statements of a consignor over a `StatementPeriod` in UTC, half-open,
  in one currency, read from the ledger's entries — units sold, returned by customers, bought out and given back, with
  revenue, share and commission summed and checked, and the units held with their age —, numbered by the
  `StatementNumbering` port and frozen once issued; `StatementLine` and `HeldUnits`; `StatementFrequency::lastClosedPeriod()`.
- `StatementCsv`, a statement as CSV with formulas made plain text, and `StatementView`, its data for the template
  `@PhilCommerceConsignment/statement.html.twig`, which an application overrides.
- `ConsignorPayout` and `ConsignorPayouts`: payouts written, never made, partial or whole and at most the balance,
  refused twice by a caller's idempotency key and a unique constraint, cancelled once by a reversal; `ConsignorBalance`
  with its `PayoutState`: due, partly paid, paid.
- `UnsoldStock`: the units due as the agreement at their receipt says (`DueUnits`); return slips that give units back,
  the oldest receipt first, off the ledger and off the shelf, refused whole before a unit moves; buy-outs at the agreed
  cost or the consignor's share, which change the owner of the units without moving them (`ReturnSlip`, `SlipLine`);
  the entry kinds `given_back`, `bought_out` and `bought_in`; `StockMovements::giveBack()`.
- `ShippedOrders`, which writes to the ledger what an order of `phil/commerce-bundle` shipped, once, at the price of
  its lines, through the `ShippedUnits` port; `UnitsShippedListener`, which writes them when the logistics module
  announces `UnitsShipped`, in the transaction of the shipment; `RecordShipment` and its handler for a worker.
- The adapters of `phil/commerce-logistics-bundle` 0.1.1: `LogisticsStockMovements` on `Stock` and `Purchasing` —
  count differences and units given back as adjustments, never below zero, returns of shipped orders as customer
  returns, receipts refused when a line disagrees with the owner or the unit cost of its purchase order line —, and
  `LogisticsShippedUnits` on its reservations.
- `DoctrineLedgerRepository` on two tables, which reads what is not flushed yet, with a consignor's entries, units held
  and what they are owed; `DoctrineConsignorRepository` on the tables of agreements, statements and payouts, and
  `DoctrineStatementNumbering`; `BinaryKeysListener` for the keys on MySQL and MariaDB; `InMemoryLedgerRepository`,
  `InMemoryConsignorRepository` and `InMemoryStatementNumbering`.
- `PhilCommerceConsignmentBundle` and its configuration `phil_commerce_consignment`: `issue_order`,
  `issue_order_by_sku`, `statement_number_prefix` and `record_shipments`; the Doctrine mapping; the Flex recipe.
- The documentation in `doc/`, one file per topic, indexed by the README; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`.
