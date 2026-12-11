# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/preorders-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `DeferredBilling::guaranteePrice()`: the price guarantee is handed to the deferred sale of phil/commerce-bundle when
  a pre-order is placed and after each change, so that the core itself never asks more than the guaranteed price
  (`DeferredSales::guaranteePrice()`, commerce-bundle 0.5.6-alpha). A port of your own implements it.
- `Preorders::DEFAULT_NOTICE_PERIOD`.

### Changed

- The balance is called a week after the release notice by default: `notice_period` is `P7D`, and so is the last
  argument of `Preorders`, instead of `PT0S`. Set `notice_period: PT0S` to bill at the next batch as before.
- The price guaranteed is the lowest total announced to the buyer: a change that raises the order's total keeps the
  announced total as it was (`Preorder::change()`, `announcedTotal()`).
- `Preorders::amountDue()` asks what the core asks, which applies the guarantee; the deposit, too, is never above the
  guaranteed price.
- `phil/commerce-bundle` ^0.5.6.

### Removed

- `Preorder::guaranteedAmountDue()`: the core caps what it asks.

## 0.1.0-alpha - 2026-12-09

### Added

- Releases announced with an estimated date and an optional lock time; `postpone()`, which moves the lock with the
  date when needed and dispatches `ReleasePostponed`; `lock()`; a release given up cancels its open pre-orders.
- Pre-orders: the lines of a placed order of phil/commerce-bundle, each delivered on purchase or on release, one
  release per order and 100 lines at most; the deferred sale of the order opened in the core with the pre-order policy
  and the deposit given; `change()` until the lock, `withdraw()` until billed, `mayDeliver()`.
- `Preorders::release()`, which brings the release out once and bills its open pre-orders in batches of 1 to 1,000, the
  earliest placed first: the balance called in the core, or the pre-order lapsed when its deposit was never paid;
  `phil:preorders:release`, with `--batch` and `--cancel`.
- The release notice: before any balance is called, every buyer of the release is told, through `ReleaseNoticeDue`
  (`Preorder::notice()`, `noticedAt()`); a pre-order is never billed without it, and the balance waits for the
  configured `notice_period` (ISO 8601, `PT0S` by default), during which the buyer may withdraw.
- The price guarantee: the order's total when placed or changed by the buyer is kept as the announced total
  (`announcedTotal()`); `Preorders::amountDue()` never asks, once billed, more than that total less what was paid;
  `DeferredBilling::amountDue()` reads what the core asks.
- The events `PreorderPlaced`, `PreorderWithdrawn`, `PreorderBilled`, `PreorderLapsed`, `PreorderCancelled`,
  `ReleaseOut` and `ReleasePostponed`, without personal data.
- The stores: Doctrine DBAL, in two tables added to the schema of the ORM, and in memory.
- The configuration `phil_preorders`: `store`, `connection`, `stock_commitment` and `notice_period`.
- The documentation in `doc/`, one file per topic, indexed by the README, with its French twin.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
