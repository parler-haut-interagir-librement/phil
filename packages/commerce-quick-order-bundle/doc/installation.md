# Installation

```sh
composer require phil/commerce-quick-order-bundle
```

The package needs PHP 8.5 or later with `ext-mbstring` and `ext-sodium`, Symfony 8.2 or later, `phil/commerce-bundle`
and `phil/commerce-catalog-bundle` registered, and Doctrine DBAL.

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
the database. With `phil/rate-limit-bundle`, declare a limiter for each and name them:

```yaml
phil_rate_limit:
    limiters:
        quick_order_paste: { policy: sliding_window, limit: 30, interval: '1 minute', key: user_or_ip }
        quick_order_scan: { policy: token_bucket, limit: 120, rate: { interval: '1 minute', amount: 120 }, key: user_or_ip }

phil_commerce_quick_order:
    rate_limits: { paste: quick_order_paste, scan: quick_order_scan }
```

A paste counts once when previewed and once when applied, whatever its length, which `max_lines` bounds. A refusal is
the bundle's `TooManyRequests`, answered `429 Too Many Requests` with `Retry-After`. Outside a request — a command, a
worker — nothing is counted. Shopping lists and past orders are the buyer's own and bounded, and are not counted.

## Without the bundle

```php
use Phil\CommerceBundle\Application\SellableOffers;
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\CommerceQuickOrderBundle\Application\ShoppingLists;
use Phil\CommerceQuickOrderBundle\Infrastructure\Catalog\CatalogCodeLookup;
use Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine\DbalShoppingLists;

$quickOrder = new QuickOrder(new CatalogCodeLookup($products, $gtins), $orderModifier, $sellableResolvers, new SellableOffers($availabilities));
$lists = new ShoppingLists(new DbalShoppingLists($connection), $sellableResolvers);
```
