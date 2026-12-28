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

### Collation of the keys

On MySQL and MariaDB, whose default collations fold case and accents, the board, who planned an item and who linked an
idea take `utf8mb4_bin`, set on the mapping by `BinaryKeysListener`: the board `product` is not the board `Product`, and
what `Ann` planned is never of `ann`. The listener stays with `enabled: false` and `store: memory`, where the tables
stay mapped. PostgreSQL and SQLite compare these identifiers byte by byte already. `utf8mb4_bin` ignores the spaces that
end a text: the bundle compares the members with their length too.

### Upgrading from 0.1

Until 0.2, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for a large
one. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** The erasure of `ann` gave the items and the links of
`Ann` to the stand-in: only a backup tells whose they were. No key of a member or of a board is unique, so that the
migration never stops on a duplicate.

## The counts

The count of an item is stored, so that a column sorts in SQL. With `listen_to_ideas` on, the default, it follows the
events of phil/ideas-bundle. Supports removed without their events — an erased member's, for one — leave a count
behind: `RoadmapMaintenance::recount()` reads the counts of a board again, from a schedule of the application or after
such an erasure.
