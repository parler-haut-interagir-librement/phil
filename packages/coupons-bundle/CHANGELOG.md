# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/coupons-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

**When upgrading**: run the migration that the next `doctrine:migrations:diff` writes, which creates
`phil_coupons_deliveries`. A campaign begun before the update, sent again, sends each of its codes once more. See [The
tables](doc/installation.md#the-tables).

### Added

- The sending of a code is kept apart from its drawing, in `CouponDeliveries`. A campaign sent again sends only the codes
  not sent yet, and the coupon of the next order leaves once, even when its event is told again.
- `phil:coupons:send --resend`, and `resend: true` on `Distributions::distribute()`, send the codes already sent again.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- The development requirements accept `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as
  0.8.
- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.
- **Breaking**: `Distributions` takes a `CouponDeliveries` as its last argument, and `distribute()` returns only the
  coupons this call sent.

## 0.1.2-alpha - 2026-12-29

### Security

- Refuses `phil/commerce-bundle` before 0.8: on MySQL and MariaDB, those versions took two orders whose numbers differ by
  case for one. Run its migration on MySQL and MariaDB.
- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

### Changed

- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.1.1-alpha - 2026-12-26

### Changed

- The development requirements take `phil/notifications-bundle` 0.8, the minor version released with it, and no earlier
  one.
- The development requirements accept `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Security

- Refuses `phil/notifications-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

## 0.1.0-alpha - 2026-12-18

### Added

- Codes once per customer: `Terms::$oncePerCustomer`, public codes each customer uses once. A guest is asked to sign in
  (`Refusal::SignInRequired`), a customer who used the code already is told so (`Refusal::AlreadyUsed`), and two orders
  of the same customer placed at once count one use, kept by the primary key of a fourth table,
  `phil_coupons_customer_uses`.
- `Application\Imports` and `phil:coupons:import`: codes chosen elsewhere imported from a CSV file with their terms,
  every row checked before any code is added, the refused rows named by their number; `--dry-run`, `--delimiter`,
  `--label`. A fuzz target, `coupons-import`.
- `Application\Distributions` and `phil:coupons:send`: one code to each person of a list, sent to them; a campaign sent
  again sends the same codes and draws only the missing ones. `Application\Contract\CouponSender` sends them, and the
  option `sender` names the application's own.
- With `phil/notifications-bundle` registered, the codes are sent as notifications of the type `phil_coupons.code`,
  which the bundle declares, worded in English and French; `CouponSubjects` writes a code out, linked to
  `notifications.route` with the code applied.
- With `phil/commerce-bundle` installed and `next_order.offer` set, the coupon for the next order is issued at each
  `OrderPurchased` and sent to its customer (`next_order.send`); a coupon that cannot be issued or sent is logged and
  never fails the payment.
- Offers, kept apart from their codes: a percentage or a fixed amount off the items their scopes cover, or hidden items
  unlocked without a discount.
- Coupons and their terms: uses, customer, first purchase only, opening and closing dates, a budget of discount for all
  uses together, a label. A withdrawn code refuses every purchase and is never given again.
- `Coupons::check()`, which says what a code gives a purchase or why it gives nothing, with a reason translated in
  English and French; `redeem()`, which counts the use once the order is placed, in one atomic step, and `release()`,
  which gives it back when the order is cancelled.
- Codes read as a person types them, and generated in batches from an alphabet without confusable characters, never
  more than a hundredth of what the format allows; `phil:coupons:generate`.
- A link that keeps a code in the session until the checkout, through the sign-in; `PendingCoupon`.
- `NextOrderCoupons`, which issues the coupon for the next order once an order is confirmed, once per order.
- The store in Doctrine DBAL, three tables added to the ORM's schema, and in memory; unit and functional tests, a fuzz
  target for the reading of codes.
- The documentation in `doc/`, one file per topic, indexed by the README, with its French mirror.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- Requires `phil/ddd-bundle` 0.5 and `phil/ddd` 0.1, the shared vocabulary of the bundles with a Domain layer.
  `CouponRefused` and `InvalidCoupon` implement `Phil\Ddd\Exception\DomainError`: an application catches them with the
  other errors of the domain in a single `catch`; `CouponNotSent`, the failure of a sender, is not an error of the
  domain and stays as it was.
- `CouponStore` gains `usedBy()`, and its `claim()` refuses a second use of a code once per customer by the same
  customer, or any by a guest: a store of the application implements them. The terms kept before read as not once per
  customer.
- `redeem()` reads the reason again when a claim is lost between the check and the count: `BudgetSpent` or
  `AlreadyUsed` when it is the reason, `Exhausted` otherwise.
- The table `phil_coupons_customer_uses` is added to the schema: run `doctrine:migrations:diff` after the update.
- Requires `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

### Security

- Requires `symfony/http-foundation` and `symfony/http-kernel` 8.2.2: the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`.
- Refuses `symfony/routing` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.
