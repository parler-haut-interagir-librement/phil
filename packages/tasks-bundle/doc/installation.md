# Installation

```sh
composer require phil/tasks-bundle
```

Symfony Flex registers the bundle and copies `config/packages/phil_tasks.yaml`, its options commented. Without Flex,
register it in `config/bundles.php`:

```php
Phil\TasksBundle\PhilTasksBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later, Doctrine DBAL 4.6 or later and phil/recurrence.

## The tables

The bundle keeps its boards and tasks in four tables of a Doctrine DBAL connection, `default` unless
`phil_tasks.connection` names another: `phil_tasks_boards`, `phil_tasks_tasks`, `phil_tasks_assignees` and
`phil_tasks_links`. With Doctrine ORM installed, the bundle adds them to the schema the ORM generates for that
connection, so that a migration creates them:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Without the ORM, create them from `TaskTables::configure()`, which adds them to a DBAL schema.

## The policy

Every member belongs to every team and manages it until the application says otherwise. An application of several
teams writes its policy, as [Extension points](extension-points.md) shows, and names it in
[the configuration](configuration.md).
