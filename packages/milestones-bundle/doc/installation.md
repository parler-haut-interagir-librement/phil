# Installation

```sh
composer require phil/milestones-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\MilestonesBundle\PhilMilestonesBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and Doctrine DBAL 4.6 or later. The bundle reads and writes
through the connection `doctrine.dbal.default_connection`, and takes the time from the service `clock`.

Two packages are optional:

- `symfony/messenger` registers the handler of the `CountTowardGoal` message;
- `symfony/twig-bundle` registers the Twig functions and the template `@PhilMilestones/progress.html.twig`.

## The table

The goals live in one table, `phil_milestones_goal`, one row per goal, inserted at the goal's first change. With
DoctrineBundle and the ORM, the bundle adds its mapping, and `doctrine:migrations:diff` writes the migration:

| Column | Type | Holds |
|---|---|---|
| `id` | `VARCHAR(64)`, primary key | The goal's identifier. |
| `counter_value` | `BIGINT` | The counter: for a goal that counts days, the day of its last refresh. |
| `unlocks` | `TEXT` | The unlock dates and the close date, in the JSON form `phil/milestones` reads and writes. |
| `claims` | `INTEGER` | How many changes took the goal's lock: the update that takes the lock adds 1. |
| `updated_at` | `DATETIME`, UTC | When the counter or the unlocks last changed. |

Without the ORM, create the table from this description.
