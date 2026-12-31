# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-promotions-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.1-alpha.

### Changed

- Accepts `phil/doctrine-behaviours` 0.5, the minor version its main branch opens, as well as 0.4.
- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

## 0.4.0-alpha - 2026-12-29

### Security

- **Migration.** On MySQL and MariaDB, the uses of a promotion by `Ann` no longer count against `ann`, and the order
  `a-1` redeems a promotion that `A-1` redeemed: `BinaryKeysListener` gives `customer` and `order_number` the
  `utf8mb4_bin` collation in both tables. See [Upgrading to 0.4](doc/installation.md#upgrading-to-04).
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-logistics-bundle` before 0.7: on MySQL and MariaDB, the reservations and shipments of the
  order `A-1` were taken for those of `a-1`. Run its migration on MySQL and MariaDB.
- Requires `phil/commerce-catalog-bundle` 0.4, and no longer accepts the versions before it, where, on MySQL and
  MariaDB, the community copy of `Ann` was taken for one of `ann`. Run its migration on MySQL and MariaDB.

### Changed

- Requires `doctrine/dbal` 4.6 by its name, which came with the ORM until now.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.3.1-alpha - 2026-12-26

### Changed

- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.
- Requires `phil/commerce-catalog-bundle` 0.3.2-alpha, its latest security release, at least; earlier versions, which
  accept a `phil/redirects-bundle` whose CSV export could run a cell as a formula, are no longer accepted.

## 0.3.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 instead of `phil/ddd-bundle`: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`. The bundle still requires `phil/ddd-bundle`
  0.5, the shared vocabulary of the bundles with a Domain layer, which requires `phil/ddd`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

### Security

- Requires `phil/commerce-catalog-bundle` 0.3.0-alpha, its latest security release; earlier versions are no longer
  accepted.
- Requires `phil/doctrine-behaviours` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-16

### Added

- Buy X, get Y on two lists: `Promotion::buyXGetY()` gives Y units of its second list for every X units bought from
  the first, at a share off (free by default), the cheapest units first, up to `maximumGifts` an order. No product is
  on both lists.
- Gift lines capped by the stock: `PromotionGifts::offers()` says, for each product of the second list, the units a
  cart is still owed beyond those it holds, and those every `SellableStock` of the core covers. A short offer is
  for the buyer to be told; the order is never held back. `PromotionEvaluator::owedGifts()` gives the units owed,
  weighed in the order and with the exclusions of `evaluate()`.
- A fixed unit price: `Promotion::fixedUnitPrice()` sells each eligible unit at that price; a line already cheaper
  keeps its own.
- A share off with a maximum: `Promotion::percentOff()` takes a `Money` maximum, spread over the lines in proportion
  to what is left of them once the shares add up past it.
- Products on sale left out: `when(excludesOnSale: true)` neither discounts nor counts a product sold below its base
  price in the catalogue, nor one the catalogue cannot price.

### Changed

- `PromotionEvaluator` takes the catalogue's `ProductRepository`, as its last argument and optional; without it, a
  promotion that leaves the products on sale out discounts none.
- The table `phil_commerce_promotion` gains the columns `excludes_on_sale`, `maximum_discount` and `maximum_gifts`: an
  application's Doctrine migration adds them (`doctrine:migrations:diff`); the promotions stored keep their behaviour.
- Requires `phil/commerce-catalog-bundle` 0.2, `phil/ddd-bundle` 0.4 and `phil/money` 0.2, the minor versions published
  on 2026-12-15, and no earlier ones.

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/commerce-catalog-bundle` 0.2.1-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.1.5-alpha - 2026-12-11

### Added

- A margin floor (LS-08): `margin_floor`, off by default, sets the least margin a line keeps once its promotions are
  stacked, on the discounted price and read from the catalogue's `ProductCosts`. `refuse` cuts the discounts back to
  the floor, the last promotion first; `warn` keeps them, and `MarginFloor::breaches()` names the lines below it, with
  what each comes to, its floor and its cost, for the till or the back office to warn. A line whose cost is unknown,
  or in another currency, has no floor.

### Changed

- `PromotionProcessor` takes an optional `MarginFloor`, as its last argument.

- Requires `phil/doctrine-behaviours` 0.4.0-alpha, released beside this version; earlier versions are no longer
  accepted.

## 0.1.4-alpha - 2026-12-08

### Security

- Requires `phil/commerce-bundle` 0.5.5-alpha, whose payment webhook refuses a body declared too long before reading it,
  and whose messages no longer copy a client address; earlier versions are no longer accepted.
- Requires `phil/doctrine-behaviours` 0.3.2-alpha, whose `Tree::children()` and `Tree::descendants()` escape the
  wildcards of the path they read under; earlier versions are no longer accepted.
- Requires `phil/commerce-catalog-bundle` 0.1.4-alpha, which no longer accepts the versions of `phil/commerce-bundle`
  before its security fix; earlier versions are no longer accepted.

### Fixed

- An exclusive promotion that gives something is now the only one the order gets: it stopped the promotions after it,
  but kept those tried before it, and was weighed on what they left. A member discount of 10 % tried before an
  exclusive 15.00 off from 100.00 gave an order of 110.00 its 11.00 alone, the exclusive one falling under its
  minimum; the order now gets the 15.00 alone. The exclusive promotion is weighed on the lines before any promotion,
  and none set aside clashes with it.

## 0.1.3-alpha - 2026-12-01

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.

### Security

- Requires `phil/commerce-catalog-bundle` 0.1.3-alpha, which no longer accepts the vulnerable versions of its own
  dependencies; earlier versions are no longer accepted.
- Requires `phil/commerce-bundle` 0.5.4-alpha, which bounds the body of a payment webhook it reads before the gateway
  verifies it, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.

## 0.1.2-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.1.1-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `phil/doctrine-behaviours` 0.3,
  `symfony/translation-contracts` 3.8), and of each development requirement (`doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

### Fixed

- It requires `phil/commerce-bundle` 0.4, the version published on 2026-11-20, beside which its requirement of 0.2 or
  0.3 kept it from installing.

### Changed

- It requires `phil/commerce-bundle` 0.5, the minor released the same evening.

## 0.1.0-alpha - 2026-11-20

### Added

- `Promotion`, `PromotionAction` and `PromotionCode`: a share off, an amount off, N for X, a price for each complete
  bundle of `BundleGroup`s, free shipping; conditions of products and excluded products, channels, customer groups,
  delivery methods, products owned, code, period, uses in all and per customer, minimum, `after` and
  `incompatibleWith`; `claim()`, which counts only under the limit, and `Promotion::release()`; `relabel()`. The period,
  `starts_at` and `ends_at`, has the DBAL type `datetime_utc_immutable`: given in any time zone, written and read back
  in UTC; the SQL is that of a `DATETIME`, so a table created before needs no migration, but periods written in
  another time zone than UTC are converted once to UTC.
- `PromotionTranslation`, the label in one locale, on the translations of `phil/doctrine-behaviours`;
  `PromotionTexts` and `PromotionTextSet`, which read a list of labels in one query along a fallback chain, and the
  configuration `phil_commerce_promotions.translations.locales`.
- `PromotionRedemption`, with the customer, and `PromotionCustomerUse`; `PromotionRefused`.
- `PromotionOrder`, which sorts promotions by code and then by their `after` lists with Symfony's
  `BeforeAfterSorter`, and sets a loop aside.
- `PromotionEvaluator`, which reads the order's lines, channel, customer group, customer, delivery method and currency
  once per evaluation, matches promotion codes whatever the case the buyer typed, each looked up once, keeps each
  bundle's discount on each product's own line, and labels the discounts in the buyer's locale;
  `PromotionEvaluator::originOf()` and the origin of each discount, `promotion:<code>[:<promotion code>]`.
- `CustomerOwnership`, the port an application implements for the promotions of the owners of a product.
- `PromotionProcessor`, the core's `OrderProcessor`, before its `TaxOrderProcessor`, its `ManualDiscountProcessor`
  and the logistics module's `ShippingProcessor`; `FreeShippingProcessor`, after that one, which waives the delivery
  charge under the promotion's label and origin.
- `Promotions`, for batches of codes and counting uses: `redeem()` counts what the placed order got, from the origins
  of its discounts, once per order, a retried call included, even for a promotion withdrawn since placement, for the
  customer too, and returns the redemptions it added.
- `PromotionRepository`, with `claimUse()`, `customerUses()`, `claimCustomerUse()`, `findRedemption()` and
  `addRedemption()`, and its Doctrine adapter. Uses of promotions, codes and customers are claimed with an atomic
  `UPDATE` against their limits, inside the placing transaction.
- `PhilCommercePromotionsBundle`, extension alias `phil_commerce_promotions`, which refuses to load without
  `PhilCommerceBundle` and `PhilCommerceCatalogBundle`.
- The Flex recipe in `recipe/0.1`: the bundle registered, its defaults needing no configuration file.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
