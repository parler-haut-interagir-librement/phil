# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-catalog-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.1-alpha.

### Changed

- Accepts `phil/doctrine-behaviours` 0.5, the minor version its main branch opens, as well as 0.4.
- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.
- The development requirements accept `phil/commerce-quick-order-bundle` 0.3, the minor version its main branch opens,
  as well as 0.2.

### Fixed

- A price book's name longer than 255 characters is refused when the book is created, as is a customer group or a
  channel longer than 64: they reached the column, which the database refused with an error, or MySQL cut without a sign
  outside its strict mode.

## 0.4.0-alpha - 2026-12-29

### Security

- **Migration.** On MySQL and MariaDB, `ann` claims a community copy when `Ann` already has hers, and the order `a-1`
  funds copies beside `A-1`: `BinaryKeysListener` gives `claimant` and `order_number` the `utf8mb4_bin` collation. See
  [Upgrading to 0.4](doc/installation.md#upgrading-to-04).
- A sale reserved on a sub-family now reserves its variants: only the product's own audience and its family's were read,
  so that the variants of a reserved sub-family were listed, published in the product feeds and sold to everyone.
  `ProductAccess`, `ReservedSales`, both listings and the feeds read the three. Nothing to change in the application.
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-logistics-bundle` before 0.7: on MySQL and MariaDB, the reservations and shipments of the
  order `A-1` were taken for those of `a-1`. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-quick-order-bundle` before 0.2: its paste and its scan found the products reserved to others
  and put them in the cart.
- Refuses `phil/commerce-promotions-bundle` before 0.4: on MySQL and MariaDB, the uses of a promotion by `Ann` counted
  against `ann`. Run its migration on MySQL and MariaDB.

### Changed

- The development requirements take `phil/custom-fields` 0.2 and `phil/custom-fields-bundle` 0.2, the minor versions
  their main branches open.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- Requires `phil/barcode` 0.2; 0.1 is no longer accepted.

### Fixed

- On MySQL, a variant is accepted under its sub-family whatever the order the server keeps the options in: it was
  refused when two options of the first level came back reordered.
- The schema.org data of a product that cannot be ordered says `OutOfStock`, as the merchant feed does: it said
  `InStock`. `ProductSchema::of()` takes the channel's `offer`; without it, the product's own is read.
- Two feeds of the same size published within one second have different `ETag`s: a reader kept the first.

## 0.3.2-alpha - 2026-12-26

### Security

- Refuses `phil/redirects-bundle` before 0.2.4-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

### Changed

- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.3.1-alpha - 2026-12-22

### Changed

- The entities `CommunityCopyClaim` and `CommunityCopyFunding`, which never change once written, are read-only for the
  ORM: it no longer compares them at each flush.
- A test holds a page of the product listing to its number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

## 0.3.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 instead of `phil/ddd-bundle`: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`. The bundle still requires `phil/ddd-bundle`
  0.5, the shared vocabulary of the bundles with a Domain layer, which requires `phil/ddd`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.
- The development requirements take `phil/commerce-logistics-bundle` 0.6, the minor version released with it, and no
  earlier one.
- The development requirements accept `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` before 8.2.2 when installed: the
  package runs them when the application has them, and the security releases of Symfony of 2026-12-16 fix the advisories
  on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/doctrine-behaviours` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-16

### Changed

- The development requirements take `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-15

### Added

- Sale rules on `phil/rules`: `PriceBook::restrictTo()` stores a condition a sale meets besides the group, the channel
  and the period, in the new nullable column `sale_rule` (an application's migration adds it); a book whose rule fails
  is passed over. `SaleFacts` names the facts of a sale — moment, customer group, channel, customer, groups, quantity,
  subtotal with its currency, country — the same for price books, promotions, payment and delivery methods, leaving
  out what the sale does not know. `SaleConditions` reads them once, writes them canonically and checks a submitted
  one. `rules.payment_methods` and `rules.delivery_methods` give a payment or delivery method a condition, answered by
  the `RuledChoices` services `phil_commerce_catalog.payment_choices` and `.delivery_choices`, with the trace of why.
- `PriceRulePreview` shows the unit prices of lines before and after a price book is added, edited, restricted or
  withdrawn, through `PriceBookPrices::withBook()`, so that the preview never differs from what the cart charges.
- Reserved sales: `Product::reserveFor()` reserves a product's sale to an `Audience` of customer groups and customers
  named one by one, never empty, 50 groups and 500 customers at most; a variant answers to its family's audience as
  well. Anyone else is not offered it — its page answers 404 and the lists leave it out —, or, when the audience is
  `announced`, is shown it without being able to order it. `ProductAccess` answers what a `Shopper` is offered
  (`offerTo()`, `admits()`) and whether the page varies by shopper (`isReserved()`), so that a shared cache never keeps
  it. `ReservedSales`, a `SellableStock` of the core, keeps an `Unavailable` issue on a reserved line, at the cart's
  review and before it is placed, for an order whose customer and customer group the audience does not admit. A stored
  audience no longer readable admits nobody.
- A customer group opened by an invitation link: the groups of the grant of `phil/invitations` join the shopper
  (`Shopper::joining()`), and `OrderModifier::changeAudience()` gives the order the group, priced for it.
- `ShopperListing::pageFor()`, implemented by `DbalProductListing`: the products a channel lists to one shopper. A
  `ListedProduct` carries `reserved`; `ProductListing::page()` lists as a guest of no group sees, and the product feeds
  leave reserved products out.
- Products withdrawn for good: `Product::withdraw()` takes a `Successor` — the product that replaces it, a path of the
  site, or none — and `restore()` forgets it. With `phil/redirects-bundle` registered and `redirects.product_path`
  given, `WithdrawnProductRedirects` gives its table a `301` from the former page to the successor's, following a
  successor withdrawn in turn ten times at most, or a `410 Gone`; `WithdrawalListener` drops the table when a withdrawal
  changes.
- The fuzz target `successor`, on the successor of a withdrawn product as a row keeps it.
- Two nullable columns of `phil_commerce_catalog_product`, null for the existing rows: `audience` and `successor`;
  generate the migration with `doctrine:migrations:diff`.
- Families on two levels: `Product::defineAxes()` takes the first axes a family gives its sub-families — the colour,
  holding the mockup —, the others going to their variants — the size, holding the SKU and the EAN.
  `ProductVariants::createSubFamily()`, `subFamiliesOf()` and `subFamily()`; `create()` places a variant below the
  sub-family of its first values, refused with `CatalogRefused::noSubFamily()` until it exists. A sub-family is never
  sold, costed, made a part, nor listed, and makes its variants' offer stricter.
- Inheritance field by field: a variant or a sub-family inherits its name, price — with its moment and its reference
  price —, tax category, channels and serial numbers from the product above it until it keeps its own
  (`InheritedField`, `Product::keepOwn()`, `inherit()`, `ownFields()`, `inherits()`, `takeFrom()`); its attributes are
  read from each level by `attributesOf()`.
- Options apart from properties: `Product::defineProperties()` names the attributes a family's variants share and a
  buyer filters by, never an axis; `ProductVariants::propertiesOf()` reads them from each level.
- Product types: `Product::assignType()`, the port `ProductTypes` and `ProductTypeChecks`, which checks the attributes a
  product shows against its type. With `phil/custom-fields-bundle` registered, `CustomFieldsProductTypes` reads each
  type as a kit of the schema `product_types.schema`, `product` by default, and checks the attributes with its
  validator.
- Six columns of `phil_commerce_catalog_product`, null or `false` for the existing rows: `first_level`, `sub_family`,
  `parent_sku`, `own_fields`, `properties` and `product_type`; generate the migration with `doctrine:migrations:diff`.

- Trade codes: `Product::identifyBy()` gives a product one EAN, one UPC and one ISBN at most, each a `ProductCode`
  read and checked by `phil/barcode` and compared by its GTIN; `codes()` and `code()` read them, and the GTIN index of
  the quick order indexes them beside the attributes. New nullable column `codes`.
- Safety information for the European Union (GPSR, EU 2023/988, art. 19): `Product::informOnSafety()` stores a
  `SafetyInformation` — the manufacturer and the responsible person in the Union, each an `EconomicOperator` with a
  name, a postal address and an electronic address, and the warnings by locale, `warningsIn()` falling back on the
  language —, entered by hand. New nullable column `safety`.

### Changed

- `phil/barcode` is required, no longer only suggested through the quick order: the product codes are read with it.
- Accepts `phil/redirects-bundle` 0.2, the minor version its main branch opens, as well as 0.1.
- A variant created without a name or a price now inherits them: `ProductVariants::cascade()` passes a family's new
  name and price down to it, as it already passed the tax category, the channels and the serial numbers, and returns
  the sub-families changed too. A variant stored before keeps its name and price.
- `Product::describe()` refuses an attribute named after an axis of the family or an option of the variant; removing
  one is still accepted.
- `DbalProductListing` leaves the sub-families out, and lists a variant on two levels at the strictest offer of the
  variant, its sub-family and its family.
- `DbalProductListing` gives the options of a variant in the order of its family's axes; MySQL kept them shorter axis
  first.
- Accepts `phil/ddd-bundle` 0.4, the minor version its main branch opens, as well as 0.3.
- Accepts `phil/barcode` 0.2, the minor version its main branch opens, as well as 0.1.
- Accepts `phil/money` 0.2, the minor version its main branch opens, as well as 0.1.

### Security

- Requires `phil/commerce-bundle` 0.5.7-alpha, released beside this version, which requires the security release of
  `phil/safe-http`; earlier versions are no longer accepted.

## 0.1.5-alpha - 2026-12-11

### Added

- The GTIN index of `phil/commerce-quick-order-bundle`, when the application registers it: `DbalGtinIndex` keeps the
  GTINs, UPCs, EANs and ISBNs of the products' attributes by their fourteen digits in the table
  `phil_commerce_catalog_gtin`, so that a code printed any of those ways finds the same products with one indexed read,
  and is the quick order's `GtinIndex` service. `GtinIndexListener` keeps it in step with the products the ORM persists,
  updates and removes, and adds the table to the ORM's schema: generate the migration with `doctrine:migrations:diff`.
  The command `phil:commerce-catalog:rebuild-gtin-index` fills it from the products already stored. The option
  `quick_order.gtin_attributes` names the attributes read, `gtin` by default; a value that is no GTIN nor ISBN is left
  out. The index is tested on SQLite, MySQL 8 and PostgreSQL 17, SKUs that differ only by case told apart on each.
- Struck prices in lists: `ListedProduct` carries `pricedSince` and `referencePrice`, which `DbalProductListing` reads
  from the same row, and `basePriceUntil()`; `StruckPrices::of()` takes a `ListedProduct` as well as a `Product`, and
  strikes through beside it the price it would beside the product, without loading the entity.
  `ReferencePrice::baseUntil()` is the rule both share.
- `ProductVariants::missingCombinations()`: the combinations of values no variant of a family has yet, withdrawn ones
  included, for a form that creates only the missing variants. It crosses the values given for each axis, or those of
  the variants still sold for an axis left out, and lists 1,000 combinations at most (`MAX_COMBINATIONS`).

### Changed

- Requires `phil/doctrine-behaviours` 0.4.0-alpha, released beside this version; earlier versions are no longer
  accepted.

## 0.1.4-alpha - 2026-12-08

### Security

- Requires `phil/commerce-bundle` 0.5.5-alpha, whose payment webhook refuses a body declared too long before reading it,
  and whose messages no longer copy a client address; earlier versions are no longer accepted.
- Requires `phil/doctrine-behaviours` 0.3.2-alpha, whose `Tree::children()` and `Tree::descendants()` escape the
  wildcards of the path they read under; earlier versions are no longer accepted.

### Added

- Struck prices that hold to the Consumer Protection Act and the Competition Act: `StruckPrices` strikes a price through
  beside the price a page shows only when the shop actually charged it — higher, in the same currency, charged until
  now, and for `struck_prices.minimum_days` at least (180) within the `struck_prices.window_days` before (365), the time
  test of the Competition Bureau's guidelines on ordinary selling prices: six months within the twelve before —, never a
  suggested retail price. `ReferencePrice` is such a price with the period it was charged.
- `Product::reprice()` takes the moment of the new price: dated, it records the price it replaces as the product's
  reference price, from `pricedSince()` until that moment. `Product::create()` takes since when the price is charged;
  `referencePrice()`, `recordReferencePrice()` and `basePriceUntil()` read and keep the reference.
- `ProductSchema::of()` takes the price struck through and writes it as a `StrikethroughPrice` of the `Offer`.
- Four nullable columns of `phil_commerce_catalog_product`: `priced_since`, `reference_price`,
  `reference_charged_from` and `reference_charged_until`; generate the migration with `doctrine:migrations:diff`.
- `Infrastructure\Logistics\LogisticsLineShipping`, the `LineShipping` of `phil/commerce-logistics-bundle` 0.4,
  registered when its bundle is: a digital product or a service no longer ships, nor counts in the state of an
  order's shipments, so an order of two games and a workshop is shipped once the games left. A line of another module,
  or of a product no longer in the catalogue, ships.

### Changed

- The development requirements take `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer
  accepted.

## 0.1.3-alpha - 2026-12-01

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.
- `ProductFeeds` given no clock prices a feed at the moment of the global clock of `symfony/clock`, `Clock::get()`,
  which `ClockSensitiveTrait::mockTime()` freezes in a test. Requires `symfony/clock` 8.2.

### Security

- Requires `phil/commerce-bundle` 0.5.4-alpha, which bounds the body of a payment webhook it reads before the gateway
  verifies it, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.

## 0.1.2-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.1.1-alpha - 2026-11-24

### Added

- The suggested retail price of a product: `Product::suggestRetailPrice()` and `suggestedRetailPrice()`, more than zero
  and in the product's currency, kept beside the base price and never pricing a line; the column
  `suggested_retail_price`, null by default. A table of 0.1.0-alpha gains that column and nothing else changes.
- The cost of a product: `ProductCosts`, a public alias of `CompositeCosts`, which gives a composite the sum of its
  parts' unit costs times their units, and any other product the unit cost of `UnitCosts`; `LogisticsUnitCosts`, the
  `UnitCosts` of `phil/commerce-logistics-bundle` 0.2 or later, registered when its bundle is, which the package
  suggests and which conflicts below 0.1.1.

### Fixed

- It requires `phil/commerce-bundle` 0.4, the version published on 2026-11-20, beside which its requirement of 0.2 or
  0.3 kept it from installing.

### Changed

- It requires `phil/commerce-bundle` 0.5, the minor released the same evening.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `phil/doctrine-behaviours`
  0.3, `symfony/polyfill-php86` 1.43, …), and of each development requirement (`doctrine/doctrine-bundle` 3.4,
  `doctrine/persistence` 4.2, `symfony/event-dispatcher-contracts` 3.8).

## 0.1.0-alpha - 2026-11-20

### Added

- `Product` and `ProductKind`, with attributes and serial numbers on physical products; `ProductSellables`, the core's
  `SellableResolver` for the type `product`, which describes a line in the buyer's locale and never sells a family;
  `ProductSchema`: a product as a schema.org `Product` with its `Offer`, a variant with its family and its options.
- Families and variants: `Product::defineAxes()` and `Product::variant()`; `ProductVariants`, which creates a
  family's variants, finds one by its values, lists the choices of those still sold, shows a variant's attributes
  over its family's, passes a family's tax category, channels and serial numbers down to its variants
  (`cascade()`), and gives the range of their prices (`priceRange()`); `ProductFamilies`, which lists a family's
  variants. `ProductSchema` takes the attributes to show.
- Composite products, sold as one line and taxed whole: `ProductComponent`, `Product::composeOf()`;
  `CompositeProducts`, which checks the parts against the catalogue, one level deep, and reads them from an order
  line.
- `ProductTranslation`, the name in one locale, on the translations of `phil/doctrine-behaviours`; `ProductTexts` and
  `ProductTextSet`, which read a list of names in one query along a fallback chain, and the configuration
  `phil_commerce_catalog.translations.locales`.
- `ProductClassification`, products filed in categories and tags, and `TaxonomyProductClassification`, its adapter on
  `phil/taxonomy-bundle`, registered when its taxonomy is.
- The channels that sell a product, and its offer in them — `Product::offer()`, `changeOffer()`, `offerThrough()`, the
  columns `visibility`, `orderable` and `price_shown`, a variant starting at its family's —; `ProductAvailability`, the
  core's `SellableAvailability`, which answers the stricter of a product's and its family's `Offer` in the channel, for
  a product at its price, at a chosen price and as a community copy, and `of()` for a product a page holds.
- `ProductListing`, `ListedProduct` and `ProductPage`: the products a channel lists, never one left to its direct link,
  page by page by a cursor on the SKU, ascending or descending, with their names in a locale; `DbalProductListing`, its
  adapter on DBAL, which reads ten batches per page at most, tested on SQLite, MySQL and PostgreSQL.
- Product feeds through `phil/product-feeds`, suggested: the configuration `phil_commerce_catalog.product_feeds`;
  `FeedDefinition`; `CatalogProductSource`, which reads the products a channel lists, leaves out one whose price is
  hidden, writes one no order may hold out of stock, and gives the price books' lower price as the sale price, an item
  the feed cannot carry left out and logged; `ProductFeeds`, which publishes a feed by name; the command
  `phil:commerce-catalog:publish-feeds`; the message `PublishProductFeed` and its handler for Symfony Messenger, which
  a schedule of Symfony Scheduler sends; `ProductFeedController` and the route `/product-feeds/{feed}` of
  `config/routes.php`, which serve a feed's file with its media type, `Last-Modified`, an entity tag of its time and
  size, `304 Not Modified`, and the feed's `max_age`.
- `PriceBook` and `PriceTier`, per customer group, channel, period and quantity; `PriceBook::setPrice()` finds the
  tier's place by binary search in the tiers, sorted by SKU in byte order, then quantity. A book is tried after the
  books its `after` list names (`after()`, `placeAfter()`, the column `after_books`); `PriceBookOrder` sorts them
  with Symfony's `BeforeAfterSorter`, by code otherwise. `PriceBookPrices`, the core's `UnitPriceResolver`, which
  reads and orders the active books once, with their tiers indexed by SKU, until `reset()`; the `kernel.reset` tag
  on the service. `PriceBookOrderMigration`, which moves a table of books ordered by a numeric `priority` to `after`
  lists, keeping their order, tested on SQLite, MySQL and PostgreSQL. `starts_at` and `ends_at` have the DBAL type
  `datetime_utc_immutable`: a period given in any time zone is written and read back in UTC; the SQL is that of a
  `DATETIME`, so a table created before needs no migration, but periods written in another time zone than UTC are
  converted once to UTC.
- Price rules: `Product::payWhatYouWant()`, `fixPrice()`, `chosenPrices()`, and `PriceRuleSellables`, the core's
  `SellableResolver` for `pay_what_you_want:<sku>` and `community_copy:<sku>`, and its `SellableOptions` for
  `pay_what_you_want`: one required amount option, `price`, from the base price up to the product's maximum or the
  configuration's `pay_what_you_want.default_maximum`, the line priced at zero and the price chosen charged as the
  option's supplement; `reference()`, `configuration()` and `chosenPriceOf()`; a product without a maximum, or whose
  buyer no longer chooses the price, refused with `CatalogRefused`; the fuzz target `chosen-price`, on the option's
  value; community copies
  (`Product::offerCommunityCopies()`, `CommunityCopies`, `CommunityCopyFunding`, `CommunityCopyClaim`,
  `CommunityCopyLedger` and `DoctrineCommunityCopyLedger`), funded once per order through the core's
  `OrderPurchased` and claimed one per person under the product's lock; the translations of the domain
  `phil_commerce_catalog` in English and French. `funded_at` and `claimed_at` have the DBAL type
  `datetime_utc_immutable`, written and read back in UTC.
- `CatalogRefused`.
- `ProductRepository`, `PriceBookRepository` and their Doctrine adapters, sorted by `\SortDirection`;
  `DoctrineProductRepository` implements `ProductFamilies` too.
- `PhilCommerceCatalogBundle`, extension alias `phil_commerce_catalog`, which refuses to load without
  `PhilCommerceBundle`.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/routes/phil_commerce_catalog.yaml`, the routes of
  the product feeds.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
