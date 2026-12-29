# Products

A product is named by its SKU and sold to the core under the reference type `product`: `product:DICE-D20` is one
unit at its base price — or at a price book's — in its tax category.

```php
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\Money\Currency;
use Phil\Money\Money;

$dice = Product::create('DICE-D20', ProductKind::Physical, 'Dé à 20 faces', Money::of(499, Currency::of('CAD')), 'goods');
$dice->describe('colour', 'rouge');
$products->add($dice); // ProductRepository; the application commits its unit of work
```

| Member | Rule |
|---|---|
| `sku` | Up to 64 letters, digits, `.`, `_` or `-`, starting with a letter or digit |
| `kind` | `Physical` (shipped; the logistics module counts its stock), `Digital`, `Service` (neither shipped nor counted in the state of an order's shipments) |
| `name()`, `rename()` | 1 to 255 characters, not blank: the description of the order line |
| `price`, `reprice()` | Zero or more, in the product's currency: the base price; a dated reprice records the price it replaces as the reference price — see [Struck prices](struck-prices.md) |
| `pricedSince()`, `referencePrice()`, `recordReferencePrice()`, `basePriceUntil()` | Since when the base price is charged, and the last price the shop actually charged before it — see [Struck prices](struck-prices.md) |
| `taxCategory()`, `classify()` | 1 to 64 characters: the category the core's tax rates read |
| `attributes()`, `attribute()`, `describe()` | Names of up to 64 lowercase letters, digits or `_`; values of 1 to 255 characters; `null` removes one |
| `channels()`, `sellThrough(list)`, `isSoldThrough(channel)` | The channels that sell it; every channel when empty; an order without a channel only gets what every channel sells |
| `offer()`, `changeOffer(Offer)`, `offerThrough(channel)` | What the channels that sell it offer of it: listed, orderable and priced by default; hidden where it is withdrawn or outside the selection; a variant starts with its family's |
| `withdraw()`, `restore()` | A withdrawn product is not sold: the core finds nothing for its reference |
| `defineAxes()`, `axes()`, `isFamily()` | A family, chosen through its variants and never sold itself — see [Variants and composites](variants-and-composites.md) |
| `family()`, `options()` | The family of a variant, and its value on each axis |
| `composeOf()`, `components()`, `isComposite()` | A composite product and its parts |
| `trackSerialNumbers(bool)`, `tracksSerialNumbers()` | Each unit sold carries a serial number; physical products only; a variant takes its family's |
| `payWhatYouWant()`, `fixPrice()`, `offerCommunityCopies()` | The price rules — see [Price rules](price-rules.md) |
| `suggestRetailPrice(?Money)`, `suggestedRetailPrice()` | The retail price its maker or distributor suggests, more than zero, in the product's currency; `null` forgets it. It never prices a line |

**The suggested retail price** is the one a maker or distributor suggests; it is kept beside the base price and read
back, and neither the core nor the price books price a line with it. It is never struck through as a price the shop
charged: a struck price compares with a reference price ([Struck prices](struck-prices.md)). A variant has its own,
never its family's.

**Serial numbers** are kept with the stock of the logistics module, which registers each unit's number; the
catalogue says which products carry one, so that the application asks for it at a sale or a reception.

## Offers

A product is offered through the core's `Offer`: a `Visibility`, then whether the cart takes it and whether its price
is shown.

| Offer | Its page | The lists and search | Its price | The cart |
|---|---|---|---|---|
| `Offer::full()`, the default | Shown | Listed | Shown | Takes it |
| `Offer::of(Visibility::Unlisted)` | Shown by its direct link: a convention edition, a presale | Absent | Shown | Takes it |
| `Offer::of(Visibility::Listed, orderable: false)` | Shown: sold out for good | Listed | Shown | Refuses it |
| `Offer::of(Visibility::Listed, orderable: false, priceShown: false)` | Shown: an announcement | Listed | Hidden | Refuses it |
| `Offer::hidden()` | Absent | Absent | Hidden | Refuses it |

```php
use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;

$dice->changeOffer(Offer::of(Visibility::Listed, orderable: false)); // its page stays, without a button to buy it
$preview->changeOffer(Offer::of(Visibility::Unlisted));             // sold to whoever has the link
```

In a channel, the offer is the product's own, unless the product is withdrawn or outside the channel's selection —
then it is hidden there. A variant is offered at the stricter of its own offer and its family's: a hidden family hides
its variants, a family left to its direct link leaves them there, a family not orderable makes them not orderable. A
new variant starts with its family's offer.

`ProductAvailability` answers the core's `SellableAvailability` with that offer, for the product, its chosen price
— `pay_what_you_want:<sku>` — and its community copies. The pages read it through the core's
`SellableOffers::of($reference, $channel)` — or `ProductAvailability::of($product, $channel)` for a product they
already hold —: they list a product `isListed()`,
show the page of one `isReachable()`, its price when `priceShown`, the button that buys it when `orderable`, and
answer a hidden one as not found. The cart refuses what is not `orderable` with `NotSoldThere`, through
`OrderModifier`.

A product's sale may be reserved to an audience, and its offer then depends on who looks: `ProductAccess::offerTo()`
gives it for a shopper — see [Reserved sales and withdrawn products](reserved-sales.md).

## Lists of products

`ProductListing` lists the products a channel lists — never one left to its direct link —, page by page, for a catalogue
page or a feed of any length. `DbalProductListing` reads them on DBAL, without entities, by SKU: the cursor of a page
names where the next starts.

```php
$page = $listing->page('web', after: null, limit: 50, locale: 'fr');

foreach ($page->products as $product) { // ListedProduct
    // $product->sku, ->name, ->price, ->offer, ->value('colour')
    $struck = $struckPrices->of($product, $product->price, $clock->now()); // a price actually charged, or null
}

$next = $listing->page('web', after: $page->next, limit: 50, locale: 'fr'); // none once $page->next is null
```

| Argument | Rule |
|---|---|
| `channel` | The channel whose selection is listed; `null` lists what every channel sells |
| `after` | The cursor of the page before, `ProductPage::$next` |
| `limit` | 1 to 500 products |
| `locale` | The names in that locale, along the chain of `translations.locales`; each product's own name otherwise |
| `families` | Whether families are listed beside their variants; `true` by default |
| `direction` | `\SortDirection::Ascending` by SKU by default, or `Descending` |

A product is listed when it is active, in the channel's selection, and neither it nor its family is hidden; it comes
with the stricter of the two levels. Active products that are not hidden are read in batches of the page's size and
the selection, kept as JSON, is checked on each row; a page reads ten batches at most, so a channel that sells few of
many products may get a short page, whose cursor still reads on. The names of a page come in one query. Each product
carries, from its row, since when its base price is charged and its reference price: `StruckPrices` strikes through
beside it the price it would beside the entity ([struck-prices.md](struck-prices.md)).

A product is withdrawn rather than deleted, so that the orders and receipts that name it keep their meaning; withdrawn
for good, it names where its former page sends — see [Reserved sales and withdrawn products](reserved-sales.md#a-product-withdrawn-for-good).

A reserved product is listed as a guest sees it — only when its audience is announced, then not orderable —, and
carries `reserved`; `ShopperListing::pageFor()` lists what one shopper sees.

## Storage

With DoctrineBundle, a product is one row of `phil_commerce_catalog_product`.

| Column | Type | Holds |
|---|---|---|
| `sku` | `VARCHAR(64)`, primary key | The SKU |
| `kind` | `VARCHAR(16)` | `physical`, `digital` or `service` |
| `name` | `VARCHAR(255)` | The name |
| `price`, `currency` | `BIGINT`, `CHAR(3)` | The base price, in minor units |
| `tax_category` | `VARCHAR(64)` | The tax category |
| `attributes` | JSON | Attribute → value |
| `channels` | JSON | The channels that sell it |
| `visibility` | `VARCHAR(16)`, default `listed` | `listed`, `unlisted` or `hidden` |
| `orderable`, `price_shown` | `BOOLEAN`, default `true` | Whether the cart takes it, whether its price is shown |
| `active` | `BOOLEAN`, indexed | `false` once withdrawn |
| `family` | `VARCHAR(64)`, nullable, indexed | The SKU of a variant's family |
| `axes` | JSON | A family's axes, in order |
| `options` | JSON | A variant's axis → value |
| `first_level` | JSON, nullable | The axes a family on two levels gives its sub-families |
| `sub_family` | `BOOLEAN`, default `false` | Whether it is a sub-family |
| `parent_sku` | `VARCHAR(64)`, nullable | The SKU of a variant's sub-family |
| `own_fields` | JSON, nullable | The inherited fields a variant or a sub-family keeps its own; none for a variant stored before 0.2.0-alpha, which keeps its name and price |
| `properties` | JSON, nullable | The attributes that are its properties |
| `product_type` | `VARCHAR(64)`, nullable | Its type, a kit of custom fields |
| `components` | JSON | A composite's parts: SKU and units |
| `serial_numbers` | `BOOLEAN` | Whether each unit carries a serial number |
| `pay_what_you_want` | `BOOLEAN` | Whether the buyer chooses the price |
| `suggested_price`, `maximum_price` | `BIGINT`, nullable | The price shown first and the highest one, in minor units; without a maximum, the configuration's `pay_what_you_want.default_maximum` bounds the price |
| `community_copy_price` | `BIGINT`, nullable | The price of a community copy, in minor units |
| `suggested_retail_price` | `BIGINT`, nullable | The suggested retail price, in minor units, in the product's currency |
| `priced_since` | `DATETIME`, nullable | Since when the base price is charged, in UTC |
| `reference_price` | `BIGINT`, nullable | The last price charged before the base price, in minor units |
| `reference_charged_from`, `reference_charged_until` | `DATETIME`, nullable | The period it was charged, in UTC |
| `audience` | JSON, nullable | The audience its sale is reserved to; `null` for a sale open to all |
| `successor` | `VARCHAR(300)`, nullable | Where its former page sends once withdrawn for good |
| `codes` | JSON, nullable | Its EAN, UPC and ISBN, by kind |
| `safety` | JSON, nullable | Its safety information for the European Union |

A table created for 0.1.0-alpha gains the column `suggested_retail_price`, and one created before 0.1.4-alpha the
columns `priced_since`, `reference_price`, `reference_charged_from` and `reference_charged_until`, and one created before
0.2.0-alpha the columns `audience`, `successor`, `first_level`, `sub_family`, `parent_sku`, `own_fields`, `properties`,
`product_type`, `codes` and `safety`, null or `false` for the existing rows. Nothing else changes: generate the migration with Doctrine's
`doctrine:migrations:diff`, or read it first with `doctrine:schema:update --dump-sql`.

A product's name in other locales is one row of `phil_commerce_catalog_product_translation` per locale: see
[Names and classification](names-and-classification.md).

## Finding a product by its barcode

With `phil/commerce-quick-order-bundle` registered, a buyer pastes or scans the GTIN, the UPC, the EAN or the ISBN
printed on a product. `DbalGtinIndex` keeps those of the attributes `quick_order.gtin_attributes` names — `gtin` by
default — in `phil_commerce_catalog_gtin`, one row per code and product:

| Column | Type | Holds |
|---|---|---|
| `gtin` | `CHAR(14)`, primary key with `sku` | The code as fourteen digits, so that an EAN-13, its UPC-A and the ISBN printed as it are one code |
| `sku` | `VARCHAR(64)`, indexed, `utf8mb4_bin` on MySQL | The product's SKU |

Its codes are indexed as well, whatever the attributes. `GtinIndexListener` rewrites a product's rows in the flush that persists or updates it, and removes them with the
product; a value that is no GTIN nor ISBN is left out, and one code may name several products, which the buyer then
chooses among. The listener adds the table to the ORM's schema: generate the migration with
`doctrine:migrations:diff`, then fill it once from the products already stored, and again after changing the
attributes:

```bash
php bin/console phil:commerce-catalog:rebuild-gtin-index
```

A product written to the table without the ORM — an import in SQL — is indexed by the same command.

## Trade codes

Besides its SKU, a product is known by one EAN, one UPC and one ISBN at most, each a `ProductCode` read and checked by
`phil/barcode` 0.2.0-alpha or later. The catalogue keeps the form people see — the 13 or 8 digits of an EAN, the UPC-A
of a UPC-E, the ISBN-13 of an ISBN-10 — and compares by the fourteen digits of the GTIN, so that the EAN-13 and the
UPC-A of one article are one code. A variant has codes of its own, never its family's.

```php
use Phil\CommerceCatalogBundle\Domain\Product\ProductCodeKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ProductCode;

$product->identifyBy(ProductCode::isbn('0-306-40615-2'), ProductCode::upc('0 36000 29145 2'));

$product->code(ProductCodeKind::Isbn)?->text;   // "9780306406157"
$product->codes();                              // the UPC, then the ISBN
$product->identifyBy();                         // none any more
```

A wrong check digit, a code of the wrong length or two codes of one kind raise `InvalidValue`. The GTIN index of the
quick order reads the codes beside the attributes.

## Safety information (GPSR)

A product sold at a distance in the European Union shows what the General Product Safety Regulation asks (EU
2023/988, art. 19): its manufacturer, the person responsible for it in the Union when the manufacturer is established
outside it, and its warnings or safety information in the languages of the countries it is sold to. Each person is an
`EconomicOperator` — a name or trademark, a postal address, and an email address or an `https://` page —; everything
is entered by hand, no public register answering these questions.

```php
use Phil\CommerceCatalogBundle\Domain\ValueObject\EconomicOperator;
use Phil\CommerceCatalogBundle\Domain\ValueObject\SafetyInformation;

$product->informOnSafety(new SafetyInformation(
    manufacturer: new EconomicOperator('Dés inc.', "1 rue des Dés\nMontréal QC H2X 1Y1\nCanada", 'info@example.ca'),
    responsiblePerson: new EconomicOperator('Représentant UE SARL', "2 rue de l'Europe\n75001 Paris\nFrance", 'https://example.eu/contact'),
    warnings: ['fr' => 'Petites pièces : ne convient pas aux enfants de moins de 3 ans.', 'en' => 'Small parts: not for children under 3.'],
));

$product->safetyInformation()?->warningsIn('fr-BE');   // the French warnings, fr-BE falling back on fr
```

A variant does not inherit its family's information: the page reads the family's when the variant has none. A stored
information no longer readable reads as none.

## schema.org

```php
$data = ProductSchema::of($product, $productUrl, $priceForTheVisitor, $nameInThePagesLocale, $variants->attributesOf($product), $struck, $access->offerTo($product, $channel, $shopper));
// all optional but the product
```

A `Product` — name, SKU, page, each attribute given (its own by default) and each option of a variant as a
`PropertyValue`, the family of a variant as `inProductGroupWithID` — with its `Offer`: the price given (from a price
book or after a promotion), else the base price, as `price` and `priceCurrency` from `phil/money`, and `availability`
`InStock`, `OutOfStock` when it cannot be ordered, or `Discontinued` once the product is withdrawn, and the price struck
through, from `StruckPrices`, as a `StrikethroughPrice` ([Struck prices](struck-prices.md#schemaorg)). Pass the channel's
offer as `offer`; without it, the product's own is read. The application prints it as JSON-LD with `JSON_HEX_TAG`.
