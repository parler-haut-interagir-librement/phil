# Installation

```sh
composer require phil/user-blocks-bundle
```

The Flex recipe registers the bundle and writes `config/packages/phil_user_blocks.yaml`, with the purge of the ended
measures each day at 04:00 UTC. Without Flex, register the bundle in `config/bundles.php`:

```php
Phil\UserBlocksBundle\PhilUserBlocksBundle::class => ['all' => true],
```

## Requirements

PHP 8.5 or later with mbstring, Symfony 8.2 or later and Doctrine DBAL 4.6 or later, with phil/user-blocks. Each optional package
adds a part when it is installed:

| Package | Adds |
|---|---|
| doctrine/orm | The two tables in the schema the ORM generates, so that `doctrine:migrations:diff` writes them |
| symfony/messenger | The handler of `PurgeExpiredRestrictions` |
| symfony/scheduler | The schedule `phil_user_blocks`, when `purge.schedule` is on |
| symfony/console | The command `phil:user-blocks:purge` |
| phil/privacy-bundle | The export and the erasure of a member's measures and filters |

## The tables

The `doctrine` store reads and writes `phil_user_blocks_restriction` and `phil_user_blocks_filter` on the `default`
connection. With doctrine/orm, generate and run the migration:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

[Storage](storage.md) describes the columns, the indexes and how to create the tables without the ORM.

## The purge

With the recipe's configuration, run the scheduler's transport in a worker:

```sh
php bin/console messenger:consume scheduler_phil_user_blocks
```

Without Symfony Scheduler, run `php bin/console phil:user-blocks:purge` from cron ([Purge](purge.md)).
