# Installation

```sh
composer require phil/invoicing-bundle
```

Then register the bundle in `config/bundles.php`, after phil/commerce-bundle, whose document register numbers the
invoices:

```php
Phil\InvoicingBundle\PhilInvoicingBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-filter`, `ext-json` and `ext-mbstring`, Symfony 8.2 or later, Doctrine
DBAL 4.6 and phil/commerce-bundle 0.8 or 0.9.

## The table

The invoices are kept in one table, `phil_invoicing_invoices`, on the connection of the entity manager of
phil/commerce-bundle. The bundle adds it to the schema the ORM generates for that connection, so that Doctrine
Migrations writes its migration:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, `InvoicingTables::configure()` adds it to a schema of your own. Give it the platform of the
connection: on MySQL and MariaDB, it is what compares the numbers and the references byte by byte.

## The reminders

Run the reminders once a day, with the scheduler or cron:

```sh
bin/console phil:invoicing:remind
```
