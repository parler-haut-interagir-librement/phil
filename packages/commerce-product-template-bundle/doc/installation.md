# Installation

## Requirements

| Requirement | Why |
|---|---|
| PHP 8.5 or later | Readonly classes, typed constants, `new` without parentheses |
| `ext-sodium` | The random name of the temporary file a mockup is written to |
| `phil/commerce-bundle` | The core: orders, their configured lines and the `SellableOptions` port |
| `phil/commerce-catalog-bundle` | The catalogue the products are generated in |
| `phil/commerce-product-template` | Templates, designs and the planner |
| `phil/print-compositor` | Mockups, drawn with GD |
| `phil/ddd-bundle`, `phil/money` | Domain errors and amounts |
| Doctrine ORM 3.7, DoctrineBundle | Storage of templates, designs and groups |

## Installing

```sh
composer require phil/commerce-bundle phil/commerce-catalog-bundle phil/commerce-product-template-bundle
```

With Symfony Flex, the recipe of each package registers its bundle; the module's defaults need no configuration file.
Without Flex:

Register the three bundles; the module refuses to load without the core and the catalogue:

```php
// config/bundles.php
return [
    Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
    Phil\CommerceCatalogBundle\PhilCommerceCatalogBundle::class => ['all' => true],
    Phil\CommerceProductTemplateBundle\PhilCommerceProductTemplateBundle::class => ['all' => true],
];
```

With DoctrineBundle, the module maps its four entities; create their tables with the application's migrations
([Storage](storage.md)). Without DoctrineBundle, only the planner is registered, and the application declares the
other services with its own repositories ([Extension points](extension-points.md)).

## Upgrading to 0.2.2

On MySQL and MariaDB, these columns take the `utf8mb4_bin` collation, as the order numbers of `phil/commerce-bundle` 0.8
do:

| Table | Columns |
|---|---|
| `phil_commerce_product_design` | `code` |
| `phil_commerce_product_group` | `design`, `id`, `template` |
| `phil_commerce_product_group_member` | `group_id`, `sku` |
| `phil_commerce_product_template` | `code` |

`doctrine:migrations:diff` writes one migration for this module, `phil/commerce-bundle` and
`phil/commerce-catalog-bundle`; run it with `doctrine:migrations:migrate`. Every row is kept. On PostgreSQL and SQLite
the diff is empty.

Until 0.2.1, MySQL refused the table of the designs, whose JSON column `print_layout` had a default: only installs on
MariaDB have rows to migrate. The old collation took `naq001` for `NAQ001`: a group or a member written under another
case than its design, its template or its group was found with it, and no longer is after the migration. List those rows
**before** the migration, and write the exact code in them. Nothing listed, nothing to do:

```sql
SELECT 'design' AS source, d.code, g.design AS written FROM phil_commerce_product_design d
    JOIN phil_commerce_product_group g ON g.design = d.code AND CAST(g.design AS BINARY) <> CAST(d.code AS BINARY)
UNION ALL SELECT 'template' AS source, t.code, g.template AS written FROM phil_commerce_product_template t
    JOIN phil_commerce_product_group g ON g.template = t.code AND CAST(g.template AS BINARY) <> CAST(t.code AS BINARY)
UNION ALL SELECT 'group' AS source, g.id, m.group_id AS written FROM phil_commerce_product_group g
    JOIN phil_commerce_product_group_member m ON m.group_id = g.id AND CAST(m.group_id AS BINARY) <> CAST(g.id AS BINARY);
```
