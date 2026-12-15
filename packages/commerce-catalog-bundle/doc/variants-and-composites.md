# Variants and composites

## Families and variants

A **family** names the axes its variants differ by — a T-shirt by size and colour —, in the order a buyer chooses
them. It is chosen through its variants and never sold itself: the core finds nothing for its reference. A
**variant** is a product of its own, with its SKU, price, channels and stock, that gives each axis of its family one
value.

```php
use Phil\CommerceCatalogBundle\Application\ProductVariants;

$shirt = Product::create('TEE01', ProductKind::Physical, 'T-shirt', Money::of(2_500, Currency::of('CAD')), 'goods');
$shirt->defineAxes(['size', 'colour']);
$products->add($shirt);

$variants->create($shirt, 'TEE01-M-BLACK', ['size' => 'M', 'colour' => 'black']);           // "T-shirt — M / black", 25.00
$variants->create($shirt, 'TEE01-XXL-BLACK', ['size' => 'XXL', 'colour' => 'black'], Money::of(2_800, Currency::of('CAD')));

$variants->find($shirt, ['colour' => 'black', 'size' => 'M']);   // the variant, whatever order the values come in
$variants->choices($shirt);                                      // ['size' => ['M', 'XXL'], 'colour' => ['black']]
```

| Rule | |
|---|---|
| Axes | Up to 5, each up to 64 lowercase letters, digits or `_`, starting with a letter; a variant or a composite names none |
| Values | One per axis, 1 to 64 characters, not blank; no other option |
| A variant takes | Its family's kind and offer; its name, price, tax category, channels and serial numbers are inherited, field by field — the name is the family's followed by its values: see below |
| `ProductVariants::create()` | Refuses a SKU already taken and a second variant of the family with the same values, withdrawn ones included |
| `ProductVariants::choices()` | The values of the variants still sold, axis by axis, each once, in the order of the variants' SKUs |
| `ProductVariants::missingCombinations()` | The combinations of values no variant has yet, withdrawn ones included: see below |

### The missing combinations

A form that creates variants in bulk offers only the combinations the family lacks:

```php
$variants->missingCombinations($shirt, ['size' => ['S', 'M', 'L'], 'colour' => ['black', 'white']]);
// [['size' => 'S', 'colour' => 'black'], ['size' => 'S', 'colour' => 'white'], ...], without M / black, which exists
$variants->missingCombinations($shirt, ['colour' => ['white']]);
// the sizes of the variants still sold, crossed with white
```

- The values given for each axis are crossed in the family's axis order, the last axis changing first, each value
  once in the order given. An axis left out takes the values of the variants still sold, as `choices()` gives them.
- A combination a variant already has is left out, withdrawn variants included: each one listed is one `create()`
  accepts.
- An axis the family does not name, a blank value or one longer than 64 characters, and values crossing into more
  than `ProductVariants::MAX_COMBINATIONS` (1,000) combinations are refused with `InvalidValue`. A product that is no
  family has none missing.
- It reads the family's variants and writes nothing.

### What a variant takes from its family

| What | How |
|---|---|
| Attributes | `ProductVariants::attributesOf($variant)`: the family's, then its sub-family's, with the variant's own over them; what a page and `ProductSchema` show |
| Name, price, tax category, channels, serial numbers | Inherited field by field from the product above it, until it keeps its own: see [Inheritance field by field](#inheritance-field-by-field) |
| Options | The variant's own values, one per axis |

`ProductVariants::priceRange($family)` gives the lowest and the highest base price of the variants still sold, or
`null` when none is, for a family shown with a range of prices.

A variant is stored as any product, with its family's SKU in `family` and its values in `options`.
`ProductFamilies::variantsOf()`, which the Doctrine adapter implements beside `ProductRepository`, lists the products
that name a family — its variants and its sub-families — by SKU; `ProductVariants` sorts them out. A catalogue
generated from templates — a T-shirt design crossed with its sizes and colours — creates its variants through
`ProductVariants`.

## Families on two levels

A T-shirt changes its mockup and the name of its colour from one colour to the next, and its SKU and EAN from one size
to the next. A family on **two levels** gives its first axes to **sub-families** — one per colour, holding what the
colour shares —, and the others to the variants of each sub-family:

```php
$shirt->defineAxes(['colour', 'size'], firstLevel: ['colour']);

$black = $variants->createSubFamily($shirt, 'TEE01-BLACK', ['colour' => 'black']);    // "T-shirt — black"
$black->describe('mockup', 'tee01-black.png');
$variants->create($shirt, 'TEE01-BLACK-M', ['colour' => 'black', 'size' => 'M']);     // "T-shirt — black / M"

$variants->subFamiliesOf($shirt);                     // [TEE01-BLACK]
$variants->subFamily($shirt, ['colour' => 'black']); // TEE01-BLACK
```

| Rule | |
|---|---|
| First level | The first axes of the family, in order, leaving one axis at least to the second level; none for a family on one level |
| A sub-family | Gives each first-level axis one value; is chosen through its variants and never sold, never a part of a composite, never listed — its variants are |
| `ProductVariants::createSubFamily()` | Refuses a SKU already taken and a second sub-family with the same values, withdrawn ones included |
| `ProductVariants::create()` | On two levels, places the variant below the sub-family of its first values, refused with `CatalogRefused::noSubFamily()` until it exists |
| Offers | A variant is offered at the stricter of its own offer, its sub-family's and its family's |

`variantsOf()`, `find()`, `choices()`, `missingCombinations()` and `priceRange()` read the variants only, with all their
values; the sub-families are read by `subFamiliesOf()`. A variant keeps its sub-family's SKU in `parent_sku`.

## Inheritance field by field

A variant or a sub-family inherits five fields from the product above it — its sub-family for a variant on two levels,
its family otherwise —, each until it keeps its own (`Domain\Product\InheritedField`):

| Field | Inherited as |
|---|---|
| `Name` | The name above followed by the values of its own level: "T-shirt — black", then "T-shirt — black / M" |
| `Price` | The base price above, with the moment it was set and its reference price, so that a struck price reads as its parent's |
| `TaxCategory`, `Channels`, `SerialNumbers` | The value above |

```php
$variant = $variants->create($shirt, 'TEE01-BLACK-XXL', ['colour' => 'black', 'size' => 'XXL'], Money::of(2_800, Currency::of('CAD')));
$variant->ownFields();                           // [InheritedField::Price]: given at creation, it is its own

$variant->keepOwn(InheritedField::TaxCategory);
$variant->classify('children');                  // a child size, taxed otherwise
$variant->inherit(InheritedField::Price);        // takes the price above again

$variants->cascade($shirt);                      // the sub-families, then the variants, that changed
```

- A name or a price given at creation is the product's own; any other field is inherited.
- Setting a field does not break its inheritance: `keepOwn()` does, and `inherit()` restores it. A field set without
  `keepOwn()` is put back to the value above by the next `cascade()`.
- `ProductVariants::cascade($family)` passes the inherited fields down, to the sub-families first, then to each
  variant from its sub-family or its family, and returns the products changed by SKU. `Product::takeFrom($parent)` does
  it for one product.
- A price is inherited only in its own currency, refused with `CatalogRefused::currency()` otherwise; nor above the
  suggested price or the maximum of a variant whose buyer chooses the price.
- Attributes are not fields: each one is read from the family, the sub-family and the variant, the lowest over the
  others, by `attributesOf()`. The offer is not either: it is made stricter by each level, never copied again.
- A variant stored before 0.1.6-alpha has no list of its own fields: it keeps its name and its price, as it did.

## Options and properties

The **options** of a family are its axes: they give each variant its SKU — size, colour, language, edition. Its
**properties** are the facts its variants share and a buyer filters by — the print technique, the cut —, among its
attributes:

```php
$shirt->defineProperties(['print', 'cut']);
$shirt->describe('print', 'screen');

$variants->propertiesOf($variant);   // ['cut' => 'boxy', 'print' => 'screen'], from every level
```

- An axis is never a property, nor an attribute: `defineAxes()` and `defineProperties()` refuse a name that is both, and
  `describe()` refuses an attribute named after an axis of the family or an option of the variant.
- A variant or a sub-family takes its family's properties, and declares none; a product of its own declares its own.
- 50 properties at most, each named as an attribute.
- A line's options that make no SKU — a text engraved, dice chosen — are the core's line options, not the catalogue's.

## Product types

A product's **type** names the attributes its products have, typed and checked: a book its pages and format, a set of
dice its faces. With `phil/custom-fields-bundle` registered, a type is a **kit** of the schema
`product_types.schema` — `product` by default —, and a product of that type has the schema's own fields and the kit's:

```yaml
phil_custom_fields:
    schemas:
        product:
            fields: '%kernel.project_dir%/config/custom_fields/product.json'       # gtin, required
            kits: '%kernel.project_dir%/config/custom_fields/product.kits.json'    # book: pages, format; dice: faces
```

```php
$book->assignType('book');
$checks->problemsOf($book);   // ['gtin' => 'required', 'pages' => 'invalid']: none when its attributes are accepted
```

- `Product::assignType()` takes a kit name — lowercase letters, digits, `_`, `-` and `.`, 64 at most — or `null`. A
  variant or a sub-family takes its family's type.
- `ProductTypeChecks::problemsOf()` checks the attributes a product shows, inherited ones included, and gives the
  reason of each refusal by attribute: `required`, `invalid`, `not_a_choice`, `too_long` and the other codes of
  `phil/custom-fields`. Attributes the type does not name are left to the product. An unknown type is refused with
  `CatalogRefused::unknownType()`.
- Each attribute is read as the text a form sends; a multiple choice holds its choices separated by commas. A formula
  is computed, never read from the attributes.
- It reads and writes nothing else: an application checks a product before saving it, or lists the products of a type
  that miss a field. A family is checked with its own attributes only.
- Without `phil/custom-fields-bundle`, `ProductTypes` is a port an application implements with its own types.

## Composite products

A **composite** product is made of others, each with a number of units — a starter box of a rulebook and two dice
sets. It is sold as one product, on one line, at its own price and in its own tax category: the whole of it is
taxed together, never part by part.

```php
use Phil\CommerceCatalogBundle\Application\CompositeProducts;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ProductComponent;

$composites->compose($box, [ProductComponent::of('RULEBOOK'), ProductComponent::of('DICE-SET', 2)]);
$composites->partsOf(SellableReference::of('product', 'BOX'));   // the parts one unit of a line holds
```

| Rule | |
|---|---|
| Parts | Up to 50, each a product of the catalogue named once, never the composite itself, 1 to 1 000 units |
| Depth | One level: a part is neither a family nor a composite |
| A family | Is never a composite |
| No parts | `compose($product, [])` makes it a product of its own again |

The parts are what the stock gives out and what a return takes back whole: `partsOf()` reads them from an order
line's reference, and finds none for a product of its own or another sellable. A special between two products sold
apart — two lines, each with its share of the discount — is a bundle of `phil/commerce-promotions-bundle` instead.

### The cost of a composite

`Application\Contract\ProductCosts` gives what one unit of a product costs the shop; a composite costs the sum of its
parts, each part's unit cost times its units.

```php
$costs->costOf('BOX');   // 1 × RULEBOOK at 12.50 + 2 × DICE-SET at 3.33 = 19.16 CAD
```

- `CompositeCosts`, the module's `ProductCosts`, reads each part's unit cost from `Application\Contract\UnitCosts`.
  With `phil/commerce-logistics-bundle` registered, `LogisticsUnitCosts` reads it from the logistics module's costing:
  the shop's own units, units left on consignment never counted. An application points the alias of `UnitCosts` at a
  service of its own otherwise.
- A composite whose part has no known cost has none either: `costOf()` gives null rather than a sum short of a part.
  The parts' costs are in one currency, refused with `CatalogRefused::currency()` otherwise.
- Any other SKU costs what `UnitCosts` says; a family, never sold itself, costs nothing known; without a `UnitCosts`,
  no cost is known.
- `costOf()` reads the product once, then one unit cost per part, and writes nothing.
