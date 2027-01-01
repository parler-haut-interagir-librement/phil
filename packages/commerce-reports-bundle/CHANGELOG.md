# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-reports-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.6-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.
- Accepts `phil/commerce-pos-bundle` 0.7, the minor version its main branch opens, as well as 0.6.

## 0.2.5-alpha - 2026-12-29

### Security

- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-pos-bundle` before 0.6: on MySQL and MariaDB, the PIN of `Ann` opened the register for `ann`.
  Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-logistics-bundle` before 0.7: on MySQL and MariaDB, the reservations and shipments of the
  order `A-1` were taken for those of `a-1`. Run its migration on MySQL and MariaDB.

### Changed

- The development requirements take `phil/commerce-pos-bundle` 0.6, the minor version its main branch opens, and no
  earlier one.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.2.4-alpha - 2026-12-26

### Changed

- The development requirements take `phil/commerce-pos-bundle` 0.5, the minor version its main branch opens, and no
  earlier one.
- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.

### Security

- Requires `phil/reporting-bundle` 0.4.5-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.3-alpha - 2026-12-22

### Security

- Requires `phil/reporting-bundle` 0.4.4-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.2-alpha - 2026-12-18

### Changed

- Requires `phil/ddd-bundle` 0.5 and `phil/ddd` 0.1, the shared vocabulary of the bundles with a Domain layer.
  `InvalidFigure` implements `Phil\Ddd\Exception\DomainError`: an application catches it with the other errors of the
  domain in a single `catch`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.
- The development requirements take `phil/commerce-logistics-bundle` 0.6, the minor version released with it, and no
  earlier one.
- The development requirements take `phil/commerce-pos-bundle` 0.4, the minor version released with it, and no earlier
  one.

### Security

- Requires `phil/reporting-bundle` 0.4.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-16

### Changed

- The development requirements take `phil/commerce-pos-bundle` 0.3, the minor version published on 2026-12-15, and no
  earlier one.

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/reporting-bundle` 0.4.2-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-15

### Added

- The report `commerce_products_added`: the SKUs whose catalogue records were created in the period, the first and the
  last day of the period included, apart from the stock on hand when it closes.
- The port `AddedProducts`, its value object `AddedProduct` and its memory adapter `InMemoryAddedProducts`, the
  default until the application dates the products it adds.

### Changed

- Accepts `phil/money` 0.2, the minor version its main branch opens, as well as 0.1.

### Security

- Requires `phil/commerce-bundle` 0.5.7-alpha and `phil/reporting-bundle` 0.4.1-alpha, their security releases; earlier
  versions are no longer accepted.

## 0.1.2-alpha - 2026-12-08

### Security

- Requires `phil/commerce-bundle` 0.5.5-alpha, whose payment webhook refuses a body declared too long before reading it,
  and whose messages no longer copy a client address; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/reporting-bundle` 0.3, the minor version published on 2026-12-01: 0.2.0-alpha and earlier, which
  accepted an EasyAdmin open to GHSA-f7rw-7wx5-3c54 and a vulnerable `symfony/ux-live-component` until 0.2.1-alpha, are
  no longer accepted.
- Requires `phil/commerce-bundle` 0.5.4-alpha, which bounds the body of a payment webhook it reads before the gateway
  verifies it, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.

## 0.1.0-alpha - 2026-11-24

### Added

- The ports `SoldLines`, `ReturnedLines`, `StockFigures` and `StockedSkus`, and the value objects `SoldLine`,
  `ReturnedLine`, `StockFigure` and `StockedSku`, each bounded, with `InvalidFigure`.
- `SellThrough::ppm()`: units sold × 1 000 000 / (starting stock + units received), a half rounded up, null with
  nothing to sell from; `Dormancy`: dead stock after a number of days without a sale, 90 by default, counted from the
  clock.
- `SalesLedger` and `SalesTotals`: the lines sold and returned in a period, totalled by product, category, channel,
  location or cashier and by currency with `phil/money`, at most 50 000 totals.
- The reports `commerce_sales`, `commerce_sell_through` and `commerce_dead_stock`, tagged among the reports of
  `phil/reporting-bundle`, with the parameters `by` and `days`.
- `PosSoldLines`, the lines sold at the point of sale, read from the cash sessions closed in the period and the orders
  of the commerce core; `LogisticsStockFigures`, the stock figures read from the stock journal of the logistics module.
- The memory adapters of the four ports, and `PortsPass`, which aliases each port the application leaves alone.
- The option `dead_stock_days`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- The Flex recipe, in `recipe/0.1`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
