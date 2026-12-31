# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/preorders-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.1-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

## 0.5.0-alpha - 2026-12-29

### Security

- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.

### Added

- `PreorderFailures`: given to every call of `Preorders::release()` or `cancel()` of a run, it collects what failed
  instead of throwing it.
- Each pre-order that fails is logged, on the channel `phil_preorders`.

### Changed

- The documentation charges the balance through `OffSessionCharges` of `phil/commerce-bundle`, once per key, instead of
  a row of your own.
- `phil:preorders:release` lists the pre-orders that failed and exits with an error at the end of the run, instead of
  letting the first exception through.
- A release notice that fails holds back the balance of its own pre-order only.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

### Fixed

- A pre-order whose balance could not be called, because a listener of `BalanceCalled` threw for instance, stopped the
  command at the same place at every run: the next ones were never billed, and the pre-orders not confirmed never told
  again. The run now goes on, and resets the entity manager Doctrine closed. `--cancel` does the same.

## 0.4.0-alpha - 2026-12-26

[Upgrade](UPGRADE.md) says what an application changes.

### Added

- `Preorders::confirmNotice()`: the application confirms that a buyer is told the release is out, which starts the
  notice period. `Preorder::noticeRequestedAt()`, `requestNotice()` and `awaitsNotice()`.
- `Preorders::confirmCancellation()`: the application confirms that it took charge of a cancelled pre-order, its refund
  included. `Preorder::cancellationDueAt()`, `awaitsCancellationNotice()`, `retryCancellationNotice()` and
  `confirmCancellation()`.
- `Preorders::confirmBilling()`: the application confirms that it took charge of a pre-order billed, its charge included,
  or lapsed. `Preorder::billingDueAt()`, `awaitsBillingNotice()`, `retryBillingNotice()` and `confirmBilling()`.
- The configuration `notice_retry`, an hour by default: how long a notice, or a pre-order billed, lapsed or cancelled,
  waits to be confirmed before its event is dispatched again.
- The port `Application\Port\UnitOfWork`, with `DoctrineUnitOfWork`.

### Changed

- **Break.** A pre-order is billed only once its notice is confirmed: an application that does not call
  `confirmNotice()` bills no one, and is asked for the same notices again.
- **Break.** The table `phil_preorders_preorders` gains the columns `notice_requested_at`,
  `cancellation_due_at` and `billing_due_at`: generate a migration (`doctrine:migrations:diff`).
- **Break.** `PreorderCancelled` is dispatched again until `confirmCancellation()` is called: a listener refunds once per
  payment, then confirms.
- **Break.** `PreorderBilled` and `PreorderLapsed` are dispatched again until `confirmBilling()` is called: a listener
  charges once per order number, then confirms. The pre-orders billed or lapsed before the upgrade are not told again.
- **Break.** `PreorderStore` gains `unconfirmedCancellations()` and `unconfirmedBillings()`: a store of your own
  implements them.
- **Break.** `Preorders` takes a `UnitOfWork` as its third argument, and `PreorderStore::unnoticedPreorders()` the time
  of the last request as its second.
- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.

### Fixed

- A cancellation whose listener failed, or whose process stopped before its event left, is told again: the pre-order was
  already cancelled, a second `Preorders::cancel()` skipped it, and its buyer was never refunded. One failure no longer
  stops the other pre-orders of the batch.
- A pre-order billed or lapsed whose listener failed, or whose process stopped before its event left, is told again: the
  balance was called, but its buyer was never charged. One failure no longer stops the other pre-orders of the batch.

### Security

- `phil:preorders:release` writes the balance it calls. The deferred sale was changed in memory only while the pre-order
  was written as billed: the balance was never asked, and the goods could leave for the price of the deposit. With
  `--cancel`, or a deposit never paid, the sale stayed open and kept its stock. Each pre-order is now written with its
  sale in one transaction.
- A buyer whose release notice failed is no longer charged without it: the pre-order was marked noticed before the
  notice was handed over, and a second run skipped it. One failure no longer stops the other notices of the batch.

## 0.3.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd-bundle` 0.5 and `phil/ddd` 0.1, the shared vocabulary of the bundles with a Domain layer.
  `PreorderRefused` and `InvalidPreorder` implement `Phil\Ddd\Exception\DomainError`: an application catches them with
  the other errors of the domain in a single `catch`.
- The events of the bundle implement `Phil\Ddd\Event\DomainEvent`: `occurredAt()` returns the time of the change, `$at`.
  `ReleaseLockMoved` and `ReleasePostponed`, which had no time, take `$at` as their last constructor argument; a
  listener that builds them in its tests passes it.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

## 0.2.1-alpha - 2026-12-16

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-15

### Added

- The soft close: `Preorders::scheduleLock()` sets, moves or clears the lock time of a release still open and dispatches
  `ReleaseLockMoved`; `Preorders::reopen()` undoes a lock, by hand or by time, until the release comes out, and
  dispatches `ReleaseReopened` (`Release::scheduleLock()`, `Release::reopen()`).
- The reminders before the lock: `Preorders::remind()` dispatches `LockReminderDue` for the open pre-orders of a release
  from `reminder_lead` before its lock time, two weeks by default, at most once per `reminder_interval`, a week by
  default, counted from the placement; `Preorders::stopReminders()` unsubscribes a buyer (`Preorder::remindedAt()`,
  `remindersStopped()`); `phil:preorders:remind`, with `--batch`.
- The configuration `reminder_interval` and `reminder_lead`.

### Changed

- `PreorderStore` gains `remindablePreorders()`: a store of your own implements it.
- The table `phil_preorders_preorders` gains the columns `reminded_at` and `reminders_stopped`: generate a migration
  (`doctrine:migrations:diff`).
- Accepts `phil/money` 0.2, the minor version its main branch opens, as well as 0.1.

### Security

- Requires `phil/commerce-bundle` 0.5.7-alpha, released beside this version, which requires the security release of
  `phil/safe-http`; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-11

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
  configured `notice_period`, an ISO 8601 duration, a week by default (`Preorders::DEFAULT_NOTICE_PERIOD`, `P7D`),
  during which the buyer may withdraw; `PT0S` bills at the next batch.
- The price guarantee: the order's total when placed is the price guaranteed (`announcedTotal()`). The lowest total
  holds only for what was already ordered: a change before the lock lowers the price guaranteed when what was ordered
  costs less, and what the buyer adds, a new line or more units, is added to it at its price then, its share of the new
  total (`Preorder::addedUnits()`).
- `DeferredBilling::guaranteePrice()`: the price guaranteed is handed to the deferred sale of phil/commerce-bundle when
  a pre-order is placed and after each change, so that the core itself never asks more than it
  (`DeferredSales::guaranteePrice()`); `Preorders::amountDue()` and `DeferredBilling::amountDue()` ask what the core
  asks, and the deposit, too, is never above the price guaranteed. A port of your own implements it.
- The events `PreorderPlaced`, `PreorderWithdrawn`, `PreorderBilled`, `PreorderLapsed`, `PreorderCancelled`,
  `ReleaseOut` and `ReleasePostponed`, without personal data.
- The stores: Doctrine DBAL, in two tables added to the schema of the ORM, and in memory.
- The configuration `phil_preorders`: `store`, `connection`, `stock_commitment` and `notice_period`.
- `phil/commerce-bundle` ^0.5.6.
- The documentation in `doc/`, one file per topic, indexed by the README, with its French twin.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
