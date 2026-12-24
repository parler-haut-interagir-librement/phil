# Installation

```sh
composer require phil/roadmap-bundle
```

The Flex recipe registers the bundle and writes `config/packages/phil_roadmap.yaml`,
nobody editing until a member is named there. Without Flex, register the bundle in `config/bundles.php`,
after phil/ideas-bundle, whose ideas the roadmap links:

```php
Phil\IdeasBundle\PhilIdeasBundle::class => ['all' => true],
Phil\RoadmapBundle\PhilRoadmapBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with mbstring and the URI extension, Symfony 8.2 or later and Doctrine ORM 3.8 or
later. It installs `phil/ideas-bundle`, `phil/url`, `symfony/clock`, `symfony/config`,
`symfony/dependency-injection` and `symfony/uid`.

## The tables

With the default `doctrine` store, the bundle maps its entities on the entity manager named by `entity_manager`
(`default`), from attributes, in two tables:

| Table | What it holds |
|---|---|
| `phil_roadmap_item` | The items: board, title, summary, column, state, count of supports, author, release and its address, reason |
| `phil_roadmap_link` | One row per linked idea, keyed by the idea, with its item, who linked it and when |

The instants are stored in UTC (`datetime_utc_immutable`) and read back in UTC, whatever the timezone of PHP.

Generate the migration as for the application's own entities:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

## The counts

The count of an item is stored, so that a column sorts in SQL. With `listen_to_ideas` on, the default, it follows the
events of phil/ideas-bundle. Supports removed without their events — an erased member's, for one — leave a count
behind: `RoadmapMaintenance::recount()` reads the counts of a board again, from a schedule of the application or after
such an erasure.
