# Installation

```sh
composer require phil/commerce-quick-order-bundle
```

The package needs PHP 8.5 or later with `ext-mbstring` and `ext-sodium`, Symfony 8.2.2 or later, `phil/commerce-bundle`,
`phil/commerce-catalog-bundle` and `phil/rate-limit-bundle` registered, and Doctrine DBAL.

## The bundle

Register it in `config/bundles.php`, after the two commerce bundles:

```php
Phil\CommerceQuickOrderBundle\PhilCommerceQuickOrderBundle::class => ['all' => true],
```

It registers `QuickOrder` and `ShoppingLists`, both public. Every option is on the
[configuration](configuration.md) page.

## The table

The shopping lists live in one table, `phil_quick_order_lists`, on the connection the configuration names. The
bundle adds it to the schema the ORM generates for that connection: `doctrine:migrations:diff` writes the migration
that creates it, and `doctrine:schema:validate` keeps it. An application without the ORM creates it from
`QuickOrderTables::configure()`:

```php
use Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine\QuickOrderTables;

$schema = QuickOrderTables::configure($schema, $connection->getDatabasePlatform());
```

## The GTIN index

The catalogue finds a product by its SKU. To find one by the barcode printed on it — an EAN, a UPC, the EAN-13 of an
ISBN —, the lookup reads the `GtinIndex` service. With this bundle registered, `phil/commerce-catalog-bundle` declares
it: `DbalGtinIndex` keeps the GTINs of the products' `gtin` attribute in the table `phil_commerce_catalog_gtin`, in step
with the products the ORM writes. Generate its migration with `doctrine:migrations:diff`, then index the products
already stored once:

```bash
php bin/console phil:commerce-catalog:rebuild-gtin-index
```

The catalogue's `quick_order.gtin_attributes` names other attributes. An application that keeps the codes elsewhere
gives its own service implementing `Application\Port\GtinIndex` and names it in the configuration:

```yaml
phil_commerce_quick_order:
    gtin_index: App\Catalogue\GtinIndex
```

`Infrastructure\Memory\InMemoryGtinIndex` keeps the codes in memory, for a small catalogue or a test.

## Rate limits

Each line of a paste or a scan is a lookup in the catalogue, which a script could repeat to read the catalogue or load
the database. The bundle counts both by default, against two limiters it declares in the configuration of
`phil/rate-limit-bundle`, each over a sliding minute, per signed-in buyer or else per address:

| Limiter | Capacity | What consumes it |
|---|---|---|
| `phil_commerce_quick_order.paste` | 15 000 lines: 30 pastes of 500 lines | A paste, previewed or applied: one per non-blank line, one at least |
| `phil_commerce_quick_order.scan` | 120 scans | A scan: one |

A paste of 500 lines thus counts as one of the 30 a minute, and one of 10 lines as a fiftieth of one: each line costs
the same lookup. A refusal is that bundle's `TooManyRequests`, answered `429 Too Many Requests` with `Retry-After`.
Outside a request — a command, a worker — nothing is counted. Shopping lists and past orders are the buyer's own and
bounded, and are not counted.

Declaring a limiter of the same name tunes it; its options are merged over the bundle's. Here the scans get a larger
rate, and the pastes are measured on real traffic first, never refused:

```yaml
phil_rate_limit:
    limiters:
        phil_commerce_quick_order.scan: { limit: 300 }
        phil_commerce_quick_order.paste: { observe: true }
```

Or name other limiters, or `~` to count nothing:

```yaml
phil_commerce_quick_order:
    rate_limits: { paste: app_paste, scan: ~ }
```

A limiter of the pastes holds at least `max_lines`, the weight of the longest paste: a smaller one refuses that paste
with symfony/rate-limiter's own error. Without `PhilRateLimitBundle` registered, the container build stops unless both
are `~`.

## Without the bundle

```php
use Phil\CommerceBundle\Application\SellableOffers;
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\CommerceQuickOrderBundle\Application\ShoppingLists;
use Phil\CommerceQuickOrderBundle\Infrastructure\Catalog\CatalogAdmission;
use Phil\CommerceQuickOrderBundle\Infrastructure\Catalog\CatalogCodeLookup;
use Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine\DbalShoppingLists;

$admission = new CatalogAdmission($reservedSales);   // Phil\CommerceCatalogBundle\Application\ReservedSales
$quickOrder = new QuickOrder(new CatalogCodeLookup($products, $admission, $gtins), $orderModifier, $sellableResolvers, new SellableOffers($availabilities), admission: $admission);
$lists = new ShoppingLists(new DbalShoppingLists($connection), $sellableResolvers, admission: $admission);
```
