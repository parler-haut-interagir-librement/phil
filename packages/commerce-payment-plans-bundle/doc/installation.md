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
foreach (PaymentPlanTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
    $connection->executeStatement($sql);
}
```

The deferred sales the plans open live in the table of `phil/commerce-bundle`, `phil_commerce_deferred_sale`.
