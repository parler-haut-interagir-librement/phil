# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/expenses-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.

## 0.2.0-alpha - 2026-12-29

**When upgrading**: run the migration that the next `doctrine:migrations:diff` writes **before** the new code answers.
It adds two columns to `phil_expense_claim`, brings the keys to `utf8mb4_bin` on MySQL and MariaDB, and keeps every row.
See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- `doctrine/dbal` moves from the development requirements to the requirements: the listener of the keys reads its
  platforms. The ORM already installs it.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

### Security

- **Migration.** A line added, or a receipt detached, while the claim was being submitted no longer escapes the policy:
  a claim of 50 $ could be submitted at 5,050 $ with one approval, no receipt and nothing in its journal. `ExpenseClaim`
  has a version, which its lines and receipts move: the second flush throws Doctrine's `OptimisticLockException`. See
  [Two requests at once](doc/expenses.md#two-requests-at-once).
- On MySQL and MariaDB, the export of the data of `ann` no longer holds the claims of `Ann`: these columns set no
  collation, so that they folded case and accents. `BinaryKeysListener` gives them `utf8mb4_bin`.
- The claims of a person are never read under an identifier that differs by final spaces only, which `utf8mb4_bin`
  ignores.

## 0.1.0-alpha - 2026-12-18

### Added

- The policy configured under `phil_expenses`: its text, shown to every requester and kept by its SHA-256 on each
  claim submitted, the currency, categories with a label, an account of the chart of accounts, recoverable taxes and a
  limit by line, the threshold of a receipt, the threshold of a second approval, and the mileage rate by kilometre or
  mile; a wrong policy fails when the container is built.
- Claims of reimbursement or invoice, written as drafts by their requester: lines spent, from which the recoverable
  taxes are taken out with phil/tax, or driven, at the published rate rounded half up to the cent; positions never
  reused; receipts and invoices referred to by their key in the application's storage, with a name and a type checked.
- The policy checked at submission: no line, a category no longer in the policy, a receipt missing, a line above its
  category's limit, an invoice missing; every violation given at once.
- Reviews: approval by someone other than the requester, two approvals by two different people above the threshold,
  rejection and return to the draft with a reason, withdrawal by the requester, payment by someone other than the
  requester with its reference.
- Repetition every 1 to 12 months, counted from its first day so that the 31st stays the end of each month; the daily
  command `phil:expenses:repeat` drafts the next claim, dated on the occurrence, without receipts.
- The public ledger of a period: title, total and the share of each category of the approved claims, without people
  nor receipts.
- The journal of every step with who took it; the events `ExpenseSubmitted`, `ApprovalRecorded`, `ExpenseApproved`
  with the amounts net of taxes by account and the taxes to recover, `ExpenseRejected`, `ExpenseReturned`,
  `ExpenseWithdrawn`, `ExpensePaid` and `RepeatDrafted`.
- Storage on the Doctrine ORM, mapped on the domain models; the claims in an access request of phil/privacy-bundle.
- The fuzz targets `expense-distance` and `expense-receipt-name`.
- The package skeleton, its documentation in `doc/`, and `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`,
  each with its French twin beside it.
