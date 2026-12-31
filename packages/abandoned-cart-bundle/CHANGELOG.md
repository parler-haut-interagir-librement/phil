# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/abandoned-cart-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.6-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.
- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.

## 0.1.5-alpha - 2026-12-29

### Security

- A withdrawal ends every open cart of the address, even when a new consent is given before the next sweep: those carts
  were reminded.
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.
- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

### Changed

- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.1.4-alpha - 2026-12-26

### Changed

- The development requirements take `phil/notifications-bundle` 0.8, the minor version released with it, and no earlier
  one.
- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Refuses `phil/notifications-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

## 0.1.3-alpha - 2026-12-22

### Fixed

- The delay before a reminder and the time to reopen a cart last the time set around a change of time, when the clock
  runs in a timezone that has one: it was an hour off.

## 0.1.2-alpha - 2026-12-18

### Changed

- Requires `phil/ddd-bundle` 0.5 and `phil/ddd` 0.1, the shared vocabulary of the bundles with a Domain layer.
  `InvalidAbandonedCart` implements `Phil\Ddd\Exception\DomainError`: an application catches it with the other errors of
  the domain in a single `catch`; `ReminderNotSent`, the failure of a sender, is not an error of the domain and stays as
  it was.
- The development requirements take `phil/notifications-bundle` 0.7, the minor version published on 2026-12-16, and no
  earlier one.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

### Security

- Refuses `symfony/routing` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.

## 0.1.1-alpha - 2026-12-16

### Changed

- The development requirements take `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/privacy-bundle` 0.6, the minor version published on 2026-12-11, and no earlier
  one.

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-11

### Added

- The package `phil/abandoned-cart-bundle`, under the namespace `Phil\AbandonedCartBundle\`, as its class
  `PhilAbandonedCartBundle` and its type `symfony-bundle` say; it was first written as `phil/abandoned-cart`, under
  which no version was published.
- `AbandonedCarts`, the service: `watch()` watches a cart of `phil/commerce-bundle` whose address expressly consented,
  and starts its delay again at each change; `sweep()` reminds once of each cart left untouched past the delay, the
  order and the consent read again first, a cart left past the window never reminded of, 10 000 carts at most per
  call, under a lock of its own taken from a `LockFactory`, a sweep started while another runs doing nothing and
  returning `SweepResult::busy()`; `end()`; `purge()` deletes the carts ended without a reminder and those reminded
  past the retention; `purgeConsents()` deletes the consent histories withdrawn longer ago than the prescription.
- `CustomerLanguage`: the language the customer chose, given to `watch()`, kept with the cart and handed to the sender
  in the `Reminder`, so that the reminder is written in it (Law 96).
- The two links of a reminder, of which only the SHA-256 is kept: `reopen()` gives back the cart without signing in
  until its expiry, `unsubscribe()` withdraws the consent at once and works for the whole retention, 60 days at least.
- `ReminderConsents`, `ConsentRecord` and `ConsentSource`: express consent only, given by the customer's own act and
  kept with the wording they agreed to; no consent assumed; every change kept as proof, until three years after its
  withdrawal (CASL, s. 13).
- `ReminderPolicy` (delay of 10 hours, window of 7 days, reopen link of 48 hours, retention of 90 days, proof of consent
  kept 3 years after its withdrawal by default),
  `SenderIdentity` (the name, mailing address and contact CASL asks for), `Reminder`, `SweepResult`, `WatchedCart`,
  `WatchEnd` and `EmailAddress`.
- `OrderEndListener`, which ends the watch on `OrderPurchased` and `OrderCancelled`.
- `Application\Port\ReminderSender`, `Domain\Contract\WatchedCarts` and `Domain\Contract\ConsentLedger`; stores in
  memory and through Doctrine DBAL, with `AbandonedCartTables` and the schema listener that adds them to the ORM's.
- `DbalWatchedCarts::save()` in one upsert on PostgreSQL, SQLite, MySQL and MariaDB, so that two requests racing to watch
  the same cart never abort the application's transaction on PostgreSQL; a save never takes back the reminder and its
  address, the end or a later activity another process stored first. Tested on PostgreSQL 17 and MySQL 8.4 too.
- `NotificationsReminderSender`, turned on by `notifications`: the reminder by the email channel of
  `phil/notifications-bundle`, its text in the `phil_abandoned_cart` domain, in English and French, in the language
  kept with the cart; an HTTPS unsubscribe link also goes in `List-Unsubscribe` and `List-Unsubscribe-Post` (RFC 8058).
- `AbandonedCartPrivacy`, with `phil/privacy-bundle` (Law 25): the module `abandoned_cart` exports a person's consents and
  watched carts; its erasure deletes the carts and withdraws a consent that still holds (`ConsentSource::Erasure`), the
  consent history reported as `Survives`; `Application\Port\SubjectAddresses` and its default `SubjectIsAddress` give
  the addresses of the person. `WatchedCarts::ofAddress()`, `ConsentLedger::forget()` and
  `ConsentLedger::withdrawnBefore()` serve them.
- The four delays by default written down as the package's choices, with the reason for each.
- `PhilAbandonedCartBundle`: the configuration `phil_abandoned_cart` (store, connection, the sender, required once
  enabled, the four delays, `consent_proof_years`, `lock_factory`, `privacy` and `notifications`), its services, the
  listener, and the commands
  `phil:abandoned-cart:sweep` and `phil:abandoned-cart:purge`.
- The fuzz target `abandoned-cart-links` and the benchmark `AbandonedCartsBench`.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/packages/phil_abandoned_cart.yaml`, turned off
  until the sender and the sending are given.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
