# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/invoicing-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Security

- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.

### Changed

- The installation guide says to give the platform of the connection to `InvoicingTables::configure()`, without which
  the numbers and the references keep the default collation of MySQL and MariaDB.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

### Fixed

- With the `doctrine` store, the second invoice and those after it are issued: each was given the number of the first,
  refused by the unique index, and stayed a draft. The counter is stored by `phil/commerce-bundle` 0.8.0-alpha: update
  both. A series whose counter was left behind goes on after the invoices already issued, without a migration.

## 0.2.1-alpha - 2026-12-26

### Changed

- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.

## 0.2.0-alpha - 2026-12-18

### Added

- `Beneficiary`: who a line is sold for when not the seller alone — a consignor, an agent — and the rule agreed with
  them for that line, given to `InvoiceLine::of()` and kept in the stored invoice. A line without one is stored as
  before.

### Changed

- The tests require `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors they use come from `Phil\Ddd\…`
  instead of `Phil\DddBundle\Domain\…`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/ddd-bundle` 0.4, the minor version published on 2026-12-15, and no earlier
  one.

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-11

### Added

- `Invoice`: drafted for a `Customer` in one currency; lines added and removed while it is a draft; issued under a
  number, a day and `PaymentTerms`, then never edited; payments recorded up to the balance, each reference once, the
  last one settling it; the early payment discount taken by the payment of the balance less the discount within its
  period; voided while nothing was paid on it; reminders recorded by day; subtotal, taxes by code, total, paid,
  balance and days overdue.
- `InvoiceLine`: a description, a quantity of 1 to 1 000 000, a unit price before taxes, negative for a discount, and
  its rates of phil/tax, rounded on the line.
- `Customer`, copied onto the invoice; `Payment`, received on a day by a method; `PaymentTerms`, net days and an
  optional discount with its period; `ReminderPolicy`, the days past due of each reminder, 1, 7 and 30 by default.
- `InvoiceDesk`: draft, lines, issue under the next number, send, payments, void and the reminder run, each change in
  one transaction of the store.
- `InvoiceNumbers`, with `RegisterInvoiceNumbers` on the document register of phil/commerce-bundle, where
  `InvoiceDocumentTypes` declares the series `invoice`, unlisted; `SequentialInvoiceNumbers` in memory.
- `InvoiceSender`, which the application implements; `InvoiceTransactions`, with `DbalTransactions` and
  `ImmediateTransactions`.
- `InvoiceRepository`, with `DbalInvoiceRepository` on the table `phil_invoicing_invoices`, added to the schema the ORM
  generates by `InvoicingSchemaListener`, and `InMemoryInvoiceRepository`; `InvoiceDocument`, the JSON of a stored
  invoice, read strictly.
- The command `phil:invoicing:remind`.
- `InvoicingExceptionInterface`, `InvalidInvoice`, `InvoiceNotFound` and `InvoiceNotSent`.
- The configuration `store`, `connection`, `number_prefix`, `number_digits`, `terms`, `reminder_days` and `sender`.
- The fuzz target `invoicing-document`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
