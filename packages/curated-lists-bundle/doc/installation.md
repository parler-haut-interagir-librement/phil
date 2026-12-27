# Installation

```sh
composer require phil/curated-lists-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\CuratedListsBundle\PhilCuratedListsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and Doctrine DBAL 4.6 or later.

## The tables

The Doctrine store keeps the lists in four tables of the configured connection, named after `table` (`phil_curated_list`
by default): the lists, their collaborators and the members invited (`_collaborator`), their entries with a unique key
per list and item (`_entry`), and one row per owner (`_owner`). The library holds its bounds — 200 lists per member,
1,000 entries and 20 collaborators per list — under a lock of the list's or the owner's row, and never puts an item
twice on a list.

With `doctrine/orm`, the tables join the schema the ORM generates, and a migration creates them:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, `DbalCuratedListsStore::configureSchema()` adds them to a schema a migration builds.

An upgrade that adds a column asks for a migration too: see [Upgrade](../UPGRADE.md).

## A content deleted

When the application deletes a content, `CuratedLists::forgetItem()` takes it off every list.
