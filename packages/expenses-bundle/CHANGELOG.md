# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/expenses-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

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
