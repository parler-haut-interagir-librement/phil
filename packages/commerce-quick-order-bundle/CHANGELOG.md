# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-quick-order-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Added

- A line that would bring the cart above the units an order may hold of a sellable, `Sellable::$maxQuantity`, is
  `QuantityRefused`, in the preview and when the paste is applied.
- `$minimum`, `$maximum` and `$step` on `QuickOrderLine` and `AppliedLine`: the quantities a line may hold of the
  sellable, which the preview says before anything is added to the cart. A `QuickOrder` you build yourself takes the
  core's `AllowedQuantities` as its last argument.
- `AppliedLine::$asked`, the units the line asked for, and `AppliedLine::$messages`, what the rule tells the buyer.

### Changed

- Requires `phil/commerce-bundle` 0.9, which sets that limit.
- Refuses `phil/commerce-wholesale-bundle` before 0.3.1, whose refusals stopped a quick order.
- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- **Breaking**: the `$choices` of `QuickOrder::apply()` are keyed by `QuickOrderLine::$key`, new, instead of the line
  number. A line added or taken away between the preview and the apply gave the edition chosen for one line to
  another.

### Fixed

- A quantity refused by the rules of `phil/commerce-wholesale-bundle` — under the minimum, above the maximum, between two
  steps — stopped a paste, a scan, a list or a past order with an exception, after the lines before it had changed the
  cart: the line is `QuantityRefused` and the others go through. The preview already refuses each of these quantities.

## 0.2.0-alpha - 2026-12-29

### Security

- A product whose sale is reserved to others is refused as soon as its SKU or its barcode is looked up, with exactly the
  answer of an unknown code: a paste, a scan, a list and a past order found it, showed its description and put it in the
  cart, and only the review of the cart refused it. `BuyerAdmission` asks the catalogue's reserved sales for the
  customer and the customer group of the cart. See [Reserved products](doc/quick-order.md#reserved-products).
- `ShoppingLists::copy()` reports a product whose sale is reserved to others as `NotFound`, exactly as one the catalogue
  does not sell: `Added` and `AlreadyPresent` told a buyer that it exists. See [Copying lines between
  lists](doc/shopping-lists.md#copying-lines-between-lists).
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.
- Requires `phil/commerce-catalog-bundle` 0.4, and no longer accepts the versions before it, where, on MySQL and
  MariaDB, the community copy of `Ann` was taken for one of `ann`. Run its migration on MySQL and MariaDB.

### Changed

- `CodeLookup::candidatesFor()` receives the cart as its second argument, and `CatalogCodeLookup` a `BuyerAdmission`
  before its `GtinIndex`: an application with its own lookup adds the parameter, and one that builds the services by
  hand gives them a `CatalogAdmission`.
- `ShoppingLists::copy()` receives the cart of the buyer asking before the date, and `ShoppingLists` a `BuyerAdmission`
  as its last argument: every call to `copy()` adds the cart, and an application that builds the service by hand gives it
  the same `CatalogAdmission` as `QuickOrder`; without one, nothing is reserved.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.1.1-alpha - 2026-12-26

### Changed

- Accepts `phil/rate-limit-bundle` 0.4, the minor version its main branch opens, as well as 0.3.3.
- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.
- Requires `phil/commerce-catalog-bundle` 0.3.2-alpha, its latest security release, at least; earlier versions, which
  accept a `phil/redirects-bundle` whose CSV export could run a cell as a formula, are no longer accepted.

## 0.1.0-alpha - 2026-12-22

### Added

- Pastes and scans held to each buyer's rate: `QuickOrder` takes an `Application\Port\QuickOrderThrottle`, which counts
  each paste, previewed or applied, and each scan, as a `Domain\ThrottledAction`, before anything is looked up; shopping
  lists and past orders are not counted. A paste weighs its non-blank lines, one at least, and is read before it is
  counted, so that a paste too long is refused without counting. `Infrastructure\RateLimit\RateLimitThrottle` counts
  against the limiters of `phil/rate-limit-bundle` for the main request, its refusal that bundle's `TooManyRequests`
  (429 with `Retry-After`); nothing is counted outside a request.
- The bundle declares two limiters in the configuration of `phil/rate-limit-bundle`, over a sliding minute, per
  signed-in buyer or else per address: `phil_commerce_quick_order.paste`, 15 000 lines — 30 pastes of 500 lines —, and
  `phil_commerce_quick_order.scan`, 120 scans. The configuration's `rate_limits.paste` and `rate_limits.scan` name
  them by default; another limiter, or `~` for none, can be named instead, and a limiter of the same name declared by
  the application is merged over the bundle's. A limiter named must be one `PhilRateLimitBundle` declares, or the build
  stops (`QuickOrderRateLimitPass`).
- `QuickOrder`, the service: `preview()` reads a paste — one `code` or `code quantity` per line, separated by a tab,
  a semicolon, a comma or spaces — and says, line by line, what it would do to the cart, writing nothing; `apply()`
  looks everything up again and changes the cart through the core's `OrderModifier`, the prices those its resolvers
  give, one refused line never stopping the others; a choice among the candidates of an ambiguous code must be one of
  them.
- `PasteMode`: "set to", where pasting the same list twice leaves the cart as the first paste did, or "add"; lines of
  the same sellable count together.
- `QuickOrder::scan()`, one unit of a scanned code; `previewReorder()` and `reorder()`, a placed or cancelled order of
  the customer bought again at today's prices; `previewList()` and `load()`, a shopping list loaded into the cart,
  its collisions with the cart shown first and the cart's other lines kept.
- `PastedText` and `PastedLine`: a paste refused whole past 500 lines or 64 KiB by default, blank lines skipped but
  counted, unreadable lines reported by their number without their text.
- `LineStatus`, `LineOutcome`, `QuickOrderPreview`, `QuickOrderLine`, `AppliedLine` and `Quantity` (1 to 9 999 units).
- `ShoppingLists`: named lists per owner, a customer or an account, 100 per owner and 500 lines per list by default;
  made empty, from the cart, from a past order or from a preview, with what was left out (`CreatedList`); renamed,
  changed, duplicated, removed; lines copied from one list to another with what became of each (`CopiedLine`,
  `CopyOutcome`), the source left intact. A list is reached by its identifier and its owner, never by its name.
- `ShoppingList` and `ShoppingListLine`, versioned so that a save over a newer copy is refused.
- `Application\Port\CodeLookup` and `CatalogCodeLookup`: a product's SKU as typed, then in capitals, then a GTIN or an
  ISBN through `Application\Port\GtinIndex`, of which `InMemoryGtinIndex` holds the codes in memory.
- `Domain\Contract\ShoppingListRepository`; stores in memory and through Doctrine DBAL, with `QuickOrderTables` and the
  schema listener that adds the table to the ORM's.
- `QuickOrderRefused` and `QuickOrderExceptionInterface`.
- `PhilCommerceQuickOrderBundle`: the configuration `phil_commerce_quick_order` (store, connection, code lookup, GTIN
  index, the limits of a paste and of an owner's lists) and its services.
- The fuzz target `quick-order-paste` and the benchmark `QuickOrderBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- `phil/rate-limit-bundle` and `symfony/http-foundation` are required: pastes and scans are limited by default, and
  without `PhilRateLimitBundle` registered the container build stops unless `rate_limits.paste` and `rate_limits.scan`
  are both `~`.

- Without `gtin_index`, the catalogue lookup reads the `GtinIndex` service when there is one: the `DbalGtinIndex` that
  `phil/commerce-catalog-bundle` 0.1.5-alpha declares, so that GTINs and ISBNs are found with no configuration.
- Accepts `phil/rate-limit-bundle` 0.3, the minor version its main branch opens, as well as 0.2.
- Requires `phil/barcode` 0.2 and `phil/commerce-catalog-bundle` 0.2, the minor versions published on 2026-12-15, and no
  earlier ones.
- The development requirements take `phil/ddd-bundle` 0.4 and `phil/money` 0.2, the minor versions published on
  2026-12-15, and no earlier ones.
- The tests require `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors they use come from `Phil\Ddd\…`
  instead of `Phil\DddBundle\Domain\…`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

### Security

- Requires `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`.
