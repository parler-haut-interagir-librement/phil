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
ISBN —, give a service implementing `Application\Port\GtinIndex`, from wherever the catalogue keeps the codes, and
name it in the configuration:

```yaml
phil_commerce_quick_order:
    gtin_index: App\Catalogue\GtinIndex
```

`Infrastructure\Memory\InMemoryGtinIndex` keeps the codes in memory, for a small catalogue or a test.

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
