# Installation

```sh
composer require phil/commerce-payment-plans-bundle
```

The Flex recipe registers the bundle and writes `config/packages/phil_commerce_payment_plans.yaml`,
no plan offered until its terms are written there. Without Flex, register the bundle in `config/bundles.php`, after `PhilCommerceBundle`:

```php
Phil\CommercePaymentPlansBundle\PhilCommercePaymentPlansBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, with the mbstring extension, Symfony 8.2 or later, `phil/commerce-bundle` and
Doctrine DBAL 4.6 or later.

## The tables

The plans live in two tables of the DBAL connection `phil_commerce_payment_plans.connection`, `default` unless
configured: `phil_commerce_payment_plan` and `phil_commerce_payment_plan_instalment`. With the ORM installed, the
bundle adds them to the schema it generates, so `doctrine:migrations:diff` writes the migration that creates them.
Without the ORM, create them from `PaymentPlanTables::configure()`:

```php
$platform = $connection->getDatabasePlatform();

foreach (PaymentPlanTables::configure(Schema::editor()->create(), $platform)->toSql($platform) as $sql) {
    $connection->executeStatement($sql);
}
```

The deferred sales the plans open live in the table of `phil/commerce-bundle`, `phil_commerce_deferred_sale`.

### Collation of the keys

**Order numbers compare byte by byte**, as PHP compares them: the plan of `A-1` is never found for `a-1`.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_commerce_payment_plan` | `order_number` |
| `phil_commerce_payment_plan_instalment` | `order_number` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default. `utf8mb4_bin` ignores the spaces that end a text: the numbers are compared with their length
too, so that `A-1` followed by a space never finds nor changes the plan of `A-1`, and opening a plan for it is refused
with `PaymentPlanRefused`.

### Upgrading from 0.1

Until 0.2, the tables that `doctrine:migrations:diff` created on MySQL and MariaDB kept the default collation of the
connection: the keys folded case and accents. `doctrine:migrations:diff` now writes the migration that brings the
columns above to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL 8.4 and MariaDB 11.8.
MySQL rewrites the tables and holds the writes meanwhile: choose a quiet moment for large ones. Every row is kept. On
PostgreSQL and SQLite the diff has nothing to write.

Without the ORM, bring each table to its new columns in a migration of the application:

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\PaymentPlanTables;

$manager = $connection->createSchemaManager();
$tables = PaymentPlanTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables();

foreach ($tables as $table) {
    $name = $table->getObjectName()->getUnqualifiedName()->getValue();
    $current = $manager->introspectTableByUnquotedName($name);
    $manager->alterTable($manager->createComparator()->compareTables($current, $table));
}
```

**What the collation had already confused.** Each plan kept its own order number and schedule: no row was mixed. An
order whose number differs from another's by case or accents only was refused as already paid in instalments, and
nothing was written for it: open its plan after the migration. Asked with the other case, `find()` failed on a plan
without instalments; it now returns null.
