# Installation

## Requirements

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the module declares and is tested on |
| `ext-mbstring` | any | Counts the characters of names, as the database does |
| `phil/commerce-bundle` | ^0.2@dev or ^0.3@dev | The core the module plugs into: its orders, `OrderModifier` and `SellableResolver` |
| `phil/ddd-bundle` | ^0.1@dev | `InvalidValue` and `DomainError` |
| `phil/money` | ^0.1@dev | The price of an offer |
| `doctrine/orm` | ^3.7 | The mapping attributes of `Offer`, `Subscription`, `Gift` and `Seat`, and the repository adapters |
| `symfony/uid` | ^8.2 | The time-ordered UUID that names a subscription and a gift |
| `symfony/dependency-injection` | ^8.2 | The bundle class is an `AbstractBundle` |
| `symfony/config` | ^8.2 | The configuration tree |

## Installing

```sh
composer require phil/commerce-bundle phil/commerce-subscription-bundle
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
    Phil\CommerceSubscriptionBundle\PhilCommerceSubscriptionBundle::class => ['all' => true],
];
```

Registered without the core, the module fails the container build:

```text
PhilCommerceSubscriptionBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.
```

The module's keys are described in [configuration.md](configuration.md). With DoctrineBundle, generate a migration
for its four tables.

Every service of the module reads a repository: with DoctrineBundle, the module registers them with its Doctrine
adapters; without it, it registers nothing, and the application declares the services with its own adapters.

## Upgrading to 0.6

The migration adds the column `unpaid_since` to `phil_commerce_subscription` on every database; it is empty in the rows
already there. The payments they await start their delay at the first `sweep()` after the update, so nobody is cut off
at once: past due `unpaid_after_days` later, ended `end_past_due_after_days` after that. A subscription
already past due for longer than `end_past_due_after_days` ends at that first sweep.

On MySQL and MariaDB, these columns take the `utf8mb4_bin` collation, as the order numbers and the customers of
`phil/commerce-bundle` 0.8 do:

| Table | Columns |
|---|---|
| `phil_commerce_subscription` | `awaited_order`, `payer`, `subscriber` |
| `phil_commerce_subscription_gift` | `awaited_order`, `beneficiary`, `buyer` |
| `phil_commerce_subscription_order_address` | `order_number`, `subscriber` |
| `phil_commerce_subscription_seat` | `member` |

`doctrine:migrations:diff` writes one migration for this module and `phil/commerce-bundle`; run it with
`doctrine:migrations:migrate`. Every row is kept. The server rewrites the tables and holds the writes meanwhile:
choose a quiet moment for large ones. On PostgreSQL and SQLite the diff holds only `unpaid_since`.

The old collation took `a-1` for `A-1`: a row written under another case than its order's was found with it, and no
longer is after the migration. List those rows **before** the migration, and write the order's exact number in them.
Nothing listed, nothing to do:

```sql
SELECT 'phil_commerce_subscription.awaited_order' AS source, o.number, x.awaited_order FROM phil_commerce_order o
    JOIN phil_commerce_subscription x ON x.awaited_order = o.number AND CAST(x.awaited_order AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_subscription_gift.awaited_order' AS source, o.number, x.awaited_order FROM phil_commerce_order o
    JOIN phil_commerce_subscription_gift x ON x.awaited_order = o.number AND CAST(x.awaited_order AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_subscription_order_address.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_subscription_order_address x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

It also took `ann` for `Ann`. When the application wrote one person in two ways, what belongs to them is split after
the migration: list these people **before** it, and write the identifier the application uses today. Nothing to do for
two different people:

```sql
SELECT p.person, GROUP_CONCAT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) AS spellings FROM (
    SELECT payer AS person FROM phil_commerce_subscription WHERE payer IS NOT NULL
    UNION ALL SELECT subscriber AS person FROM phil_commerce_subscription WHERE subscriber IS NOT NULL
    UNION ALL SELECT beneficiary AS person FROM phil_commerce_subscription_gift WHERE beneficiary IS NOT NULL
    UNION ALL SELECT buyer AS person FROM phil_commerce_subscription_gift WHERE buyer IS NOT NULL
    UNION ALL SELECT subscriber AS person FROM phil_commerce_subscription_order_address WHERE subscriber IS NOT NULL
    UNION ALL SELECT member AS person FROM phil_commerce_subscription_seat WHERE member IS NOT NULL
) p GROUP BY p.person HAVING COUNT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

Until 0.5, MySQL refused the table of the offers, whose JSON column `dunning` had a default: only installs on MariaDB
have rows to migrate.
