# Installation

```sh
composer require phil/accounting-export-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\AccountingExportBundle\PhilAccountingExportBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and phil/commerce-bundle. It keeps nothing: it reads the
payouts from the application and writes their entries, so it has no table to migrate.
