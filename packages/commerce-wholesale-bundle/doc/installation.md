# Installation

## Requirements

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the module declares and is tested on |
| `ext-mbstring` | any | Counts the characters of a credit account's buyer name |
| `phil/commerce-bundle` | ^0.2@dev or ^0.3@dev | The core the module plugs into: its orders and `UnitPriceResolver` |
| `phil/ddd-bundle` | ^0.1@dev | `InvalidValue` and `DomainError` |
| `phil/money` | ^0.1@dev | Minimum orders and group prices |
| `doctrine/orm` | ^3.7 | The mapping attributes of the groups and memberships, and the repository adapter |
| `symfony/dependency-injection` | ^8.2 | The bundle class is an `AbstractBundle` |
| `symfony/config` | ^8.2 | Needed by `AbstractBundle` when the module is installed on its own |
| `symfony/uid` | ^8.2 | Receivable identifiers |
| `symfony/validator` | ^8.2 | The constraint `AllowedQuantity`, checked by the validator in forms and in the cart |

Optional: `phil/commerce-logistics-bundle` 0.3 or later, whose shipments a buyer on credit then receives before paying
them ([Sales on credit](credit.md#shipping-before-the-payment)).

## Installing

```sh
composer require phil/commerce-bundle phil/commerce-wholesale-bundle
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
    Phil\CommerceWholesaleBundle\PhilCommerceWholesaleBundle::class => ['all' => true],
];
```

Registered without the core, the module fails the container build:

```text
PhilCommerceWholesaleBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.
```

The module has no configuration key. Its services read a repository: with DoctrineBundle, the module registers them
with its Doctrine adapter — generate a migration for its five tables —; without it, the application declares them
with its own adapter. The quantity rules need FrameworkBundle's validator, and its translator for their messages in
the buyer's language.

## Upgrading to 0.3

On MySQL and MariaDB, these columns take the `utf8mb4_bin` collation, as the order numbers and the customers of
`phil/commerce-bundle` 0.8 do:

| Table | Columns |
|---|---|
| `phil_commerce_wholesale_credit_account` | `buyer` |
| `phil_commerce_wholesale_membership` | `buyer` |
| `phil_commerce_wholesale_receivable` | `buyer`, `order_number` |

`doctrine:migrations:diff` writes one migration for this module and `phil/commerce-bundle`; run it with
`doctrine:migrations:migrate`. Every row is kept. The server rewrites the tables and holds the writes meanwhile:
choose a quiet moment for large ones. On PostgreSQL and SQLite the diff is empty.

The old collation took `a-1` for `A-1`: a row written under another case than its order's was found with it, and no
longer is after the migration. List those rows **before** the migration, and write the order's exact number in them.
Nothing listed, nothing to do:

```sql
SELECT 'phil_commerce_wholesale_receivable.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_wholesale_receivable x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

It also took `ann` for `Ann`. When the application wrote one person in two ways, what belongs to them is split after
the migration: list these people **before** it, and write the identifier the application uses today. Nothing to do for
two different people:

```sql
SELECT p.person, GROUP_CONCAT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) AS spellings FROM (
    SELECT buyer AS person FROM phil_commerce_wholesale_credit_account WHERE buyer IS NOT NULL
    UNION ALL SELECT buyer AS person FROM phil_commerce_wholesale_membership WHERE buyer IS NOT NULL
    UNION ALL SELECT buyer AS person FROM phil_commerce_wholesale_receivable WHERE buyer IS NOT NULL
) p GROUP BY p.person HAVING COUNT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

A buyer who used another's account has receivables there, which stay under that account. List them **before** the
migration too, and settle with both buyers what is whose:

```sql
SELECT r.id, r.buyer, o.customer, r.order_number
FROM phil_commerce_wholesale_receivable r
    JOIN phil_commerce_order o ON o.number = r.order_number
WHERE r.buyer = o.customer AND CAST(r.buyer AS BINARY) <> CAST(o.customer AS BINARY);
```
