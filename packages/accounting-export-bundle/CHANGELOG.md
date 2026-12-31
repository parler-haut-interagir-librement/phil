# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/accounting-export-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.5-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

## 0.1.4-alpha - 2026-12-29

### Security

- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- `JournalEntry::of()` refuses a reference that is empty or holds a control character: a line break would have broken
  the Ledger and Beancount journals.

### Fixed

- A payout given twice by its source is refused, naming its reference: it was written twice.
- The Ledger and Beancount journals write each entry's reference, as `entry` metadata. The text they export changes: an
  import that compares it sees one more line per entry.

## 0.1.3-alpha - 2026-12-26

### Security

- A CSV cell that starts with a line feed, or with one of the signs `=`, `+`, `-` and `@` in full width, which some
  spreadsheets read as the ASCII ones, is written after an apostrophe too: it could run as a formula.

### Changed

- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.

## 0.1.2-alpha - 2026-12-18

### Changed

- Requires `phil/ddd-bundle` 0.5 and `phil/ddd` 0.1, the shared vocabulary of the bundles with a Domain layer.
  `InvalidEntry` implements `Phil\Ddd\Exception\DomainError`: an application catches it with the other errors of the
  domain in a single `catch`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-11

### Added

- The package is named `phil/accounting-export-bundle`, under the namespace `Phil\AccountingExportBundle\`: it depends
  on phil/commerce-bundle and is a Symfony bundle. Its skeleton was named `phil/accounting-export`, never published.
- `Payout`: a deposit of the payment processor, its day and its amount, with the `Activity` it settles — sales and
  refunds before their taxes, with each tax by rate code, fees, gift cards sold —; `expected()`, what the activity adds
  up to.
- `PayoutJournal`: one balanced entry per payout — the deposit, the sales, the refunds, each tax net of its refunds,
  the fees, the gift cards, and the difference between the deposit and its activity —, one posting per account, none
  at zero.
- `ChartOfAccounts`, `Account`, `JournalEntry`, which never holds an entry that does not balance, and `Posting`.
- `AccountingExporter`: the entries of the payouts of a period, in a format by its name; `PayoutSource`, which the
  application implements; `JournalFormat`, with `CsvJournalFormat`, defused against formulas, `BeancountJournalFormat`
  and `LedgerJournalFormat`.
- `ReceiptActivity`: a receipt of phil/commerce-bundle as a sale, a credit note as a refund.
- The command `phil:accounting:export`.
- `AccountingExportExceptionInterface` and `InvalidEntry`.
- The configuration `source` and `accounts`.
- The fuzz target `accounting-csv`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
