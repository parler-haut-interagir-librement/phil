# Installation

```sh
composer require phil/user-lists-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\UserListsBundle\PhilUserListsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and Doctrine DBAL 4.6 or later.

## The tables

The Doctrine store keeps the lists in three tables of the configured connection, named after `table`
(`phil_user_list` by default): the lists, their members with their places (`_member`), and one row per owner
(`_owner`) that serialises the lists an owner makes. The library holds its bounds — 100 lists per member, 5,000
members per list — under a lock of that row or of the list's, so that two requests at once never pass them.

With `doctrine/orm`, the tables join the schema the ORM generates, and a migration creates them:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, `DbalUserListsStore::configureSchema()` adds them to a schema a migration builds.

## The membership rules

Until the application sets `membership.rules`, nobody who blocks the owner or whom the owner blocks goes on a list, as
soon as phil/user-blocks-bundle is installed. Named outright, the rule `not_blocked` stops the build of the container
without that bundle, saying which to install: a rule nobody reads would let anyone onto every list. `rules: []` lets
anyone on. The rule `followed`, and a rule of the application, are in the [extension points](extension-points.md).

The rules are read when a member is put on a list: a member blocked later stays on the lists they are on.
