# Reference

Every public type of the module.

| Type | Kind | Role |
|---|---|---|
| `PhilCommerceCatalogBundle` | `final class`, `AbstractBundle` | Alias `phil_commerce_catalog`, with `translations.locales`, `struck_prices`, `product_feeds`, `quick_order`, `redirects` and `product_types`; refuses to load without `PhilCommerceBundle` |
| `Domain\Model\Product` | `final class`, Doctrine entity, `Translatable` | A product: SKU, kind, name, base price, tax category, attributes, offer; a family and its axes on one level or two, a sub-family, a variant and its values, the fields it inherits or keeps its own, its properties and type, a composite and its parts; serial numbers; its price rules; its suggested retail price; since when its base price is charged and its reference price; the audience its sale is reserved to; its successor once withdrawn for good |
| `Domain\ValueObject\ReferencePrice` | `final readonly class` | A price the shop actually charged, from a moment until another; `baseUntil()`, a base price until a reduction started |
| `Domain\ValueObject\Audience` | `final readonly class` | The customer groups and customers a sale is reserved to, announced to the others or not; `admits()`, `restrict()` |
| `Domain\ValueObject\Shopper` | `final readonly class` | Who looks: a customer or a guest, and their customer groups; `joining()` the groups an invitation opened |
| `Domain\ValueObject\ProductCode` | `final readonly class` | An EAN, a UPC or an ISBN, checked by `phil/barcode`: its kind, its text and its GTIN |
| `Domain\Product\ProductCodeKind` | `enum` | `Ean`, `Upc`, `Isbn` |
| `Domain\ValueObject\SafetyInformation` | `final readonly class` | The manufacturer, the responsible person and the warnings by locale the GPSR asks a product to show; `warningsIn()` |
| `Domain\ValueObject\EconomicOperator` | `final readonly class` | A manufacturer or responsible person: name, postal address, electronic address |
| `Domain\ValueObject\Successor` | `final readonly class` | Where the page of a product withdrawn for good sends: a product, a path, or none for `410 Gone` |
| `Domain\Model\ProductTranslation` | `final class`, Doctrine entity, `Translation` | A product's name in one locale |
| `Domain\ValueObject\ProductComponent` | `final readonly class` | A part of a composite product: a SKU and its units |
| `Domain\Product\ProductKind` | string-backed enum | Physical, digital, service |
| `Domain\Product\InheritedField` | string-backed enum | The fields a variant or a sub-family inherits: name, price, tax category, channels, serial numbers |
| `Domain\Model\PriceBook` | `final class`, Doctrine entity | Unit prices per group, channel, period and quantity; the books it is tried after |
| `Domain\Model\CommunityCopyFunding` | `final class`, Doctrine entity | What one order gave towards one product's community copies |
| `Domain\Model\CommunityCopyClaim` | `final class`, Doctrine entity | A community copy claimed by one person |
| `Domain\ValueObject\PriceTier` | `final readonly class` | The unit price of a SKU from a quantity |
| `Domain\Exception\CatalogRefused` | `final class`, `DomainError` | A price in another currency, a SKU taken, a variant's values taken, a sub-family missing, a product type unknown, a part unknown or nested, a category unknown, a community copy not offered, none left or already claimed |
| `Domain\Repository\ProductRepository` | interface | Finds and stores products |
| `Application\Contract\ProductFamilies` | interface | Lists a family's variants and sub-families |
| `Domain\Repository\PriceBookRepository` | interface | Finds and stores price books; the active ones by code |
| `Application\Contract\CommunityCopyLedger` | interface | Keeps the funding and the claims of community copies, and locks a product for a claim |
| `Application\ProductSellables` | `final readonly class`, the core's `SellableResolver` | Products sold under the type `product`, described in the buyer's locale; families and sub-families never |
| `Application\ProductVariants` | `final readonly class` | A family's sub-families and variants: created, found by their values, the choices they offer, their attributes and properties with those above them, the fields passed down, their range of prices, the combinations still missing |
| `Application\Contract\ProductTypes` | interface | The product types, and what each refuses in a product's attributes |
| `Application\ProductTypeChecks` | `final readonly class` | A product's type, its family's for a variant, and what it refuses in the attributes the product shows |
| `Application\PriceRuleSellables` | `final readonly class`, the core's `SellableResolver` and `SellableOptions` | A price the buyer chose, under `pay_what_you_want`, as the amount option `price`, and a community copy, under `community_copy` |
| `Application\CommunityCopies` | `final readonly class`, a listener of the core's `OrderPurchased` | Community copies funded by paid orders, counted and claimed |
| `Application\CompositeProducts` | `final readonly class` | Composite products: their parts checked, and read from an order line |
| `Application\CompositeCosts` | `final readonly class`, `ProductCosts` | The cost of a product, a composite's the sum of its parts' |
| `Application\ProductTexts` | `final readonly class` | Product names in a locale, from stored translations; writes a translation |
| `Application\ProductTextSet` | `final readonly class` | The names read for a list of products |
| `Application\Contract\ProductClassification` | interface | Products filed in categories and tags |
| `Application\ProductAvailability` | `final readonly class`, the core's `SellableAvailability` | The channels' selections and the offers of products, a variant's made stricter by its family's and its sub-family's; `of()` |
| `Application\Contract\ProductListing` | interface | The products a channel shows, page by page |
| `Application\Contract\ShopperListing` | interface | The products a channel shows to one shopper, page by page |
| `Application\ProductAccess` | `final readonly class` | What a shopper is offered of a product, its audiences, its family's and its sub-family's included; `offerTo()`, `admits()`, `isReserved()` |
| `Application\ReservedSales` | `final readonly class`, the core's `SellableStock` | A reserved line no longer sold, at the cart's review, to an order whose customer and group its audience does not admit |
| `Application\Contract\ProductCosts` | interface | What one unit of a product costs the shop |
| `Application\Contract\UnitCosts` | interface | What one unit of a SKU costs, from whatever values the stock |
| `Application\ListedProduct` | `final readonly class` | A product as a list shows it, read without its entity, with what a struck price reads (`pricedSince`, `referencePrice`) and whether its sale is `reserved`; `isFamily()`, `value()`, `named()`, `basePriceUntil()` |
| `Application\ProductPage` | `final readonly class` | A page of products and the cursor of the next |
| `Application\PriceBookPrices` | `final class`, the core's `UnitPriceResolver`, tagged `kernel.reset` | The price books' prices, the active books read and ordered once until `reset()` |
| `Application\PriceRulePreview` | `final readonly class` | The unit prices of lines before and after a price book is changed, nothing written; `compare()` |
| `Application\Rules\SaleFacts` | `final class` | The facts of a sale a rule reads, by constant; `of()`, `ofPricing()` |
| `Application\Rules\SaleConditions` | `final class` | Reads and writes the stored conditions with the allowed types; `read()`, `canonical()`, `write()`, `reset()` |
| `Application\Rules\RuledChoices` | `final class` | The payment or delivery methods a sale may choose; `eligible()`, `allows()`, `why()` |
| `Application\PriceBookOrder` | `final class` | The order price books are tried in, from their `after` lists |
| `Application\ProductSchema` | `final class` | A product as a schema.org `Product` with its `Offer`, a variant with its family, the attributes given, the price struck through |
| `Application\StruckPrices` | `final readonly class` | The price a page strikes through beside the price it shows: a reference price charged long enough and recently enough, or none |
| `Infrastructure\Taxonomy\TaxonomyProductClassification` | `final readonly class` | `ProductClassification` on `phil/taxonomy-bundle`, a product being the resource `phil_commerce_product` |
| `Infrastructure\Doctrine\BinaryKeysListener` | `final readonly class` | The claimants of community copies and the orders that fund them in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata` |
| `Infrastructure\Doctrine\DoctrineProductRepository` | `final readonly class` | Products and the variants of a family through the entity manager |
| `Infrastructure\Doctrine\DoctrinePriceBookRepository` | `final readonly class` | Price books through the entity manager |
| `Infrastructure\Doctrine\DoctrineCommunityCopyLedger` | `final readonly class` | Community copies through the entity manager, summed and counted in SQL |
| `Infrastructure\Doctrine\PriceBookOrderMigration` | `final class` | Moves a table of books ordered by `priority` to `after` lists, from an application's migration |
| `Infrastructure\Doctrine\DbalProductListing` | `final readonly class` | `ProductListing` and `ShopperListing` on DBAL, by a cursor on the SKU; sub-families left out |
| `Infrastructure\Redirects\WithdrawnProductRedirects` | `final readonly class`, `RedirectProvider` of `phil/redirects-bundle` | A `301` from the page of a product withdrawn for good to its successor's, or a `410 Gone` |
| `Infrastructure\Redirects\WithdrawalListener` | `final readonly class`, a Doctrine listener | Drops the table of redirects when a withdrawal changes |
| `Infrastructure\CustomFields\CustomFieldsProductTypes` | `final readonly class`, `ProductTypes` | The product types as the kits of a schema of `phil/custom-fields-bundle`, checked by its validator |
| `Infrastructure\Logistics\LogisticsLineShipping` | `final readonly class`, `LineShipping` of `phil/commerce-logistics-bundle` | Only a physical product ships; a line of another module, or of a product no longer in the catalogue, ships |
| `Infrastructure\Logistics\LogisticsUnitCosts` | `final readonly class`, `UnitCosts` | The unit costs of `phil/commerce-logistics-bundle`'s costing |
| `Infrastructure\QuickOrder\DbalGtinIndex` | `final readonly class`, `GtinIndex` of `phil/commerce-quick-order-bundle` | The products by the GTINs of their attributes, in `phil_commerce_catalog_gtin`; `index()`, `forget()`, `rebuild()` |
| `Infrastructure\QuickOrder\GtinIndexListener` | `final readonly class`, a Doctrine listener | Keeps the index in step with the products the ORM writes, and adds its table to the schema |
| `Infrastructure\QuickOrder\RebuildGtinIndexCommand` | `final readonly class`, an invokable command | `phil:commerce-catalog:rebuild-gtin-index` |
| `Infrastructure\ProductFeeds\FeedDefinition` | `final readonly class` | One feed of the configuration; `address()` fills a template |
| `Infrastructure\ProductFeeds\CatalogProductSource` | `final readonly class`, the `ProductSource` of `phil/product-feeds` | The products a channel lists with their price, as the items of a feed |
| `Infrastructure\ProductFeeds\ProductFeeds` | `final readonly class` | Publishes the feeds of the configuration by name; `names()`, `definition()`, `publish()` |
| `Infrastructure\ProductFeeds\PublishProductFeed` | `final readonly class` | The message that asks for a feed, by its name |
| `Infrastructure\ProductFeeds\PublishProductFeedHandler` | `final readonly class` | Publishes the feed a message names |
| `Infrastructure\ProductFeeds\PublishProductFeedCommand` | `final readonly class`, an invokable command | `phil:commerce-catalog:publish-feeds [feed…]` |
| `Infrastructure\Http\ProductFeedController` | `final readonly class`, a controller | Serves a feed's file at `/product-feeds/{feed}`, with its cache headers |

See [scope.md](scope.md) for what is not started.
