# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-wholesale-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

### Changed

- Requires `phil/commerce-bundle` 0.8.1, whose `SmallestQuantity` and `AllowedQuantities` ports it
  implements: a quick order says the minimum, the maximum and the increment of a rule in its preview.
- `QuantityRefused` implements the core's `QuantityRefusal`, by which the other modules recognize it.
- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.

### Fixed

- The page of a product with a minimum quantity answered with an error in `phil/commerce-storefront-bundle`, which asked
  for the price of one unit: `SmallestAllowedQuantity` tells the pages the smallest quantity allowed. Update the
  storefront to 0.4.1 too.
- A quick order of `phil/commerce-quick-order-bundle` stopped on a quantity a rule refuses: update it to 0.2.1 too.
- A customer group's name longer than 255 characters is refused: it reached the column, which the database refused with
  an error, or MySQL cut without a sign outside its strict mode.
- A buyer's name in a group is counted in characters, as the column counts it: 200 accented letters were refused.

## 0.3.0-alpha - 2026-12-29

### Security

- **Migration.** On MySQL and MariaDB, `ann` no longer buys on the credit of `Ann`, nor at the prices of her group,
  nor sees her receivables: `BinaryKeysListener` gives `buyer` and `order_number` the `utf8mb4_bin` collation, and the
  repository tells apart two buyers that differ by a trailing space. See [Upgrading to
  0.3](doc/installation.md#upgrading-to-03).
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-logistics-bundle` before 0.7: on MySQL and MariaDB, the reservations and shipments of the
  order `A-1` were taken for those of `a-1`. Run its migration on MySQL and MariaDB.

### Changed

- Requires `doctrine/dbal` 4.6 by its name, which came with the ORM until now.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.2.1-alpha - 2026-12-26

### Changed

- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.2.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.
- The development requirements take `phil/commerce-logistics-bundle` 0.6, the minor version released with it, and no
  earlier one.

## 0.1.6-alpha - 2026-12-16

### Changed

- Requires `phil/ddd-bundle` 0.4 and `phil/money` 0.2, the minor versions published on 2026-12-15, and no earlier ones.
- The development requirements take `phil/commerce-logistics-bundle` 0.5, the minor version published on 2026-12-11, and
  no earlier one.

### Security

- Requires `symfony/validator` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/validator` `CVE-2026-151738` (high).
- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.5-alpha - 2026-12-08

### Security

- Requires `phil/commerce-bundle` 0.5.5-alpha, whose payment webhook refuses a body declared too long before reading it,
  and whose messages no longer copy a client address; earlier versions are no longer accepted.

## 0.1.4-alpha - 2026-12-01

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.

### Security

- Requires `phil/commerce-bundle` 0.5.4-alpha, which bounds the body of a payment webhook it reads before the gateway
  verifies it, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.

## 0.1.3-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.1.2-alpha - 2026-11-25

### Added

- `CreditShipmentAuthorization`: with `phil/commerce-logistics-bundle`, an order whose buyer — its customer — has an
  active credit account in its currency, whose available credit covers what is left to pay, may leave before it is paid;
  registered as an authorization of the logistics, and only an answer: the purchase is owed once `CreditSales::charge()`
  puts it on the account.

## 0.1.1-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8), and of each development requirement
  (`doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

### Fixed

- It requires `phil/commerce-bundle` 0.4, the version published on 2026-11-20, beside which its requirement of 0.2 or
  0.3 kept it from installing.

### Changed

- It requires `phil/commerce-bundle` 0.5, the minor released the same evening.

## 0.1.0-alpha - 2026-11-20

### Added

- `CustomerGroup` and `Membership`, `WholesaleRefused`; `CustomerGroups`; `GroupPrices`, the core's
  `UnitPriceResolver`, asked after the catalogue's price books.
- Quantity rules: `QuantityRule`, a minimum, a maximum and an increment per SKU for every group or one, `QuantityBreach`,
  `QuantityRuleRepository` and `QuantityRules`; the Validator's constraint `AllowedQuantity` on a `RequestedQuantity`,
  with `AllowedQuantityValidator` and its messages in English and French in `translations/`; `QuantityGuard`, the
  core's `UnitPriceResolver` asked before every price, which refuses with `QuantityRefused` a line its rule does not
  allow; the bundle requires `symfony/validator`.
- Sales on credit: `CreditAccount`, `Receivable`, `CreditRepository`, `CreditSales`, and `AccountGateway`, the
  core's `PaymentGateway` for `on_account`, whose `refund()` keeps on the receivable what the buyer already paid of a
  refunded amount; the bundle requires `symfony/uid`. A refund of a purchase on account beyond what is outstanding is
  owed back to the buyer: `Receivable::refundDue()`, `refund()` and `settleRefund()`, and its `refund_due` column;
  `CreditSales::refundsDue()` lists it and `CreditSales::settleRefund()` records it given back.
- `CustomerGroupRepository` and `DoctrineWholesaleRepository`, which also stores the quantity rules.
- `PhilCommerceWholesaleBundle`, extension alias `phil_commerce_wholesale`, which refuses to load without
  `PhilCommerceBundle`.
- The Flex recipe in `recipe/0.1`: the bundle registered, its defaults needing no configuration file.
- The documentation in `doc/`, one file per topic, indexed by the README; the installation guide lists
  `ext-mbstring` among the requirements.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
- Refunds under an idempotency key, the one of the core's `PaymentGateway::refund()`: `AccountGateway` records the
  refund on the payment under its key before it credits the receivable, so that a refund asked again credits nothing
  more.
