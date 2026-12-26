# Installation

```sh
composer require phil/donations-bundle
```

Symfony Flex registers the bundle and writes `config/packages/phil_donations.yaml`. Without Flex, register it in
`config/bundles.php`, after `PhilCommerceBundle`:

```php
Phil\DonationsBundle\PhilDonationsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, with the filter and mbstring extensions, Symfony 8.2 or later,
`phil/commerce-bundle` with its Doctrine repositories, the `translator` service of FrameworkBundle, and Doctrine DBAL
4.6 or later. The mails also need the intl extension.

## The tables

The gifts and the pledges live in two tables of the DBAL connection `phil_donations.connection`, `default` unless
configured: `phil_donation` and `phil_donation_pledge`. With the ORM installed, the bundle adds them to the schema it
generates, so `doctrine:migrations:diff` writes the migration that creates them. Without the ORM, create them from
`DonationTables::configure()`, given the platform so that MySQL and MariaDB compare the identifiers byte by byte:

```php
foreach (DonationTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->toSql($connection->getDatabasePlatform()) as $sql) {
    $connection->executeStatement($sql);
}
```

## Taxes

A gift is sold under the tax category `donation`, and a tip under `platform_tip`, unless configured. Map `donation` to
no tax in the tax rate resolver of commerce: a gift is not a supply. A tip is the platform's sale of a service; tax it
as the platform's own sales are taxed.
