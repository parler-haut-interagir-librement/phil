# Installation

## Requirements

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the module declares and is tested on |
| `phil/commerce-bundle` | ^0.4@dev | The core the module plugs into: its orders, `OrderProcessor`, `StockCommitments` and register of document types |
| `phil/ddd-bundle` | ^0.1@dev | `InvalidValue` and `DomainError` |
| `phil/money` | ^0.1@dev | The prices of delivery methods, the costs of shipments and the value of the stock, shared by `Money::allocate()` |
| `phil/url` | ^0.1.6@dev | The links of a carrier's answers, read as a browser reads them |
| `ext-mbstring` | any | The length of an address's fields, in characters |
| `doctrine/orm` | ^3.7 | The mapping attributes of the logistics entities, and the repository adapter |
| `symfony/uid` | ^8.2 | The time-ordered UUIDs of movements and reservations |
| `symfony/event-dispatcher-contracts` | ^3.6 | `UnitsShipped`, dispatched when the application has an event dispatcher |
| `symfony/http-client-contracts` | ^3.6 | The HTTP client the Canada Post adapter asks through |
| `symfony/clock`, `psr/clock` | ^8.2, ^1.0 | When the carrier's access token expires |
| `symfony/service-contracts` | ^3.6 | The adapter forgets its token between the requests of a worker |
| `symfony/dependency-injection` | ^8.2 | The bundle class is an `AbstractBundle` |
| `symfony/config` | ^8.2 | The module's configuration tree |
| `symfony/polyfill-php86` | ^1.37 | PHP's `\SortDirection`, which the queries hand the ORM, on PHP 8.5 |

## Installing

```sh
composer require phil/commerce-bundle phil/commerce-logistics-bundle
```

## Registering

With Symfony Flex, the recipe of each package registers its bundle; the module's defaults need no configuration file.
Without Flex:

Register the core and the module; the order of the two lines does not matter.

```php
// config/bundles.php
return [
    // ...
    Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
    Phil\CommerceLogisticsBundle\PhilCommerceLogisticsBundle::class => ['all' => true],
];
```

Registered without the core, the module fails the container build:

```text
PhilCommerceLogisticsBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.
```

## Configuring

Every key has a default; none is required.

```yaml
# config/packages/phil_commerce_logistics.yaml
phil_commerce_logistics:
    documents:
        delivery_note_prefix: DN-   # the series of delivery notes in the core's register
        picking_slip_prefix: PS-    # the series of picking slips
        digits: 8                   # 1 to 18
    conventions:
        window_days: 30             # a convention within this many days is near: 0 to 366
        online_channels: [web]      # orders of these channels, and orders without one, are placed online
    costing:
        enabled: false              # the value of the stock at cost; see Costing
        method: weighted_average    # or fifo
        currency: ~                 # the ISO 4217 code of every cost, required once costing is on
    carriers: {}                    # none by default
```

See [Carriers](carriers.md) for Canada Post, whose adapter also needs FrameworkBundle's `http_client` service, and
[Conventions](conventions.md) for the stock of convention items, and [Costing](costing.md) for the value of the stock
at cost. The prefixes must differ from every other type of
the core's register — `R-` and `CN-` for its receipts and credit notes —, or the register refuses them both.

The services read repositories: with DoctrineBundle, the module registers them with its Doctrine adapter — generate a
migration for its eighteen tables —; without it, the application declares them with its own adapters. The core's
deferred sales and its register of document types need the core's own Doctrine adapters as well.

## Upgrading to 0.7

On MySQL and MariaDB, these columns take the `utf8mb4_bin` collation, as the order numbers and the customers of
`phil/commerce-bundle` 0.8 do:

| Table | Columns |
|---|---|
| `phil_commerce_logistics_cost_entry` | `owner`, `reference` |
| `phil_commerce_logistics_cost_layer` | `owner`, `reference` |
| `phil_commerce_logistics_document` | `order_number` |
| `phil_commerce_logistics_line_cancellation` | `order_number` |
| `phil_commerce_logistics_print_job` | `order_number` |
| `phil_commerce_logistics_reservation` | `order_number` |
| `phil_commerce_logistics_serial_number` | `order_number` |
| `phil_commerce_logistics_shipment` | `forced_by`, `order_number` |
| `phil_commerce_logistics_shipping_cost` | `order_number` |
| `phil_commerce_logistics_stock_movement` | `reference` |
| `phil_commerce_logistics_wave_order` | `order_number` |

`doctrine:migrations:diff` writes one migration for this module and `phil/commerce-bundle`; run it with
`doctrine:migrations:migrate`. Every row is kept. The server rewrites the tables and holds the writes meanwhile:
choose a quiet moment for large ones. On PostgreSQL and SQLite the diff is empty.

The old collation took `a-1` for `A-1`: a row written under another case than its order's was found with it, and no
longer is after the migration. List those rows **before** the migration, and write the order's exact number in them.
Nothing listed, nothing to do:

```sql
SELECT 'phil_commerce_logistics_cost_entry.reference' AS source, o.number, x.reference FROM phil_commerce_order o
    JOIN phil_commerce_logistics_cost_entry x ON x.reference = o.number AND CAST(x.reference AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_logistics_cost_layer.reference' AS source, o.number, x.reference FROM phil_commerce_order o
    JOIN phil_commerce_logistics_cost_layer x ON x.reference = o.number AND CAST(x.reference AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_logistics_document.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_logistics_document x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_logistics_line_cancellation.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_logistics_line_cancellation x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_logistics_print_job.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_logistics_print_job x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_logistics_reservation.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_logistics_reservation x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_logistics_serial_number.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_logistics_serial_number x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_logistics_shipment.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_logistics_shipment x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_logistics_shipping_cost.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_logistics_shipping_cost x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_logistics_stock_movement.reference' AS source, o.number, x.reference FROM phil_commerce_order o
    JOIN phil_commerce_logistics_stock_movement x ON x.reference = o.number AND CAST(x.reference AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_logistics_wave_order.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_logistics_wave_order x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

It also took `ann` for `Ann`. When the application wrote one person in two ways, what belongs to them is split after
the migration: list these people **before** it, and write the identifier the application uses today. Nothing to do for
two different people:

```sql
SELECT p.person, GROUP_CONCAT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) AS spellings FROM (
    SELECT owner AS person FROM phil_commerce_logistics_cost_entry WHERE owner IS NOT NULL
    UNION ALL SELECT owner AS person FROM phil_commerce_logistics_cost_layer WHERE owner IS NOT NULL
    UNION ALL SELECT forced_by AS person FROM phil_commerce_logistics_shipment WHERE forced_by IS NOT NULL
) p GROUP BY p.person HAVING COUNT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```
