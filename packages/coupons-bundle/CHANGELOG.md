# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/coupons-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-09

### Added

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
