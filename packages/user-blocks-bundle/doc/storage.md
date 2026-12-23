# Storage

The `doctrine` store keeps the measures and the keyword filters in two tables of the configured DBAL connection, on any
platform Doctrine DBAL supports. `Infrastructure\Doctrine\UserBlocksTables` describes them, and
`Infrastructure\Doctrine\DbalUserBlocksStore` implements `UserBlocksStoreInterface` of phil/user-blocks on them.

## The tables

`<prefix>restriction`, one row per measure a member holds on a target:

| Column | Type | Content |
|---|---|---|
| `id` | big integer, primary key | The order the measures were first saved in |
| `owner` | string (191) | The member who holds the measure |
| `target` | string (260) | Its kind, `:`, then its value: `member:member-7`, `group:forum/intro`, `domain:example.com` |
| `level` | string (16) | `mute`, `ignore` or `block` |
| `since` | datetime | When the measure was taken |
| `ends_at` | datetime, null | When it ends; null for good |

`<prefix>filter`, one row per keyword filter:

| Column | Type | Content |
|---|---|---|
| `id` | big integer, primary key | The order the filters were first saved in |
| `owner` | string (191) | The member who saved it |
| `filter_id` | string (26) | Its ULID, in base 32 |
| `definition` | text | Its definition in JSON, as `FilterDefinition::toArray()` writes it |
| `since` | datetime | When it was saved |
| `ends_at` | datetime, null | When it ends; null for good |

| Index | Columns | For |
|---|---|---|
| `<prefix>restriction_unique` | `owner`, `target`, unique | One measure per owner and target; a member's measures; a mention |
| `<prefix>restriction_target` | `target` | The recipients the author blocks; the erasure of a member |
| `<prefix>restriction_ends_at` | `ends_at` | The purge |
| `<prefix>filter_unique` | `owner`, `filter_id`, unique | One filter per owner and identifier; a member's filters |
| `<prefix>filter_ends_at` | `ends_at` | The purge |

Instants are kept in UTC, to the second: an end of `10:00:00.5` is kept as `10:00:00`, and the measure ends half a
second earlier. On MySQL and MariaDB, the owner, the target and the identifier of a filter are stored in `utf8mb4` with
the `utf8mb4_bin` collation, so that `Member-7` and `member-7` stay two members; PostgreSQL's default collations and
SQLite already compare bytes. The integration suite checks both on MySQL 8.4 and PostgreSQL 17 ([Testing](testing.md)).

A row the bundle did not write — an unknown level, a target of an unknown kind or one the library refuses, a
definition that is not JSON or that `FilterDefinition::fromArray()` refuses, an instant in another format — is refused
with `StoredBlockUnreadable`, never read as a guess. The library's own exception, when there is one, is its previous
exception.

## Reading

| Question of the library | Statement |
|---|---|
| `canInteract()` | One `SELECT` of at most two rows: the measures each member holds on the other |
| `recipientsToNotify()` | Three: the recipients' measures on the author, the groups and the domains; their filters; the author's blocks on them |
| `viewerFilter()` | Two: the member's measures and their filters |
| `restrictionsOf()`, `filtersOf()` | One each, in the order the rows were first saved |

The library reads the end of each measure itself: the store gives back what it holds, ended or not, until the purge.

## Saving

A save is an `UPDATE` of the row of the owner and the target, or of the owner and the filter; when there is none, an
`INSERT`, and when a concurrent request inserted it first — the unique index refuses the second —, the `UPDATE`
again. A measure or a filter replaced keeps its row, and its place in the member's list. Each `INSERT` runs in a
transaction of its own, a save point when the application's transaction is open: PostgreSQL aborts a whole
transaction on a refused statement, and the save point keeps the application's alive.

The database role of the application needs `SELECT`, `INSERT`, `UPDATE` and `DELETE` on both tables: lifting a measure,
removing a filter, the purge and the erasure delete rows.

## Migrations

With doctrine/orm installed, `UserBlocksSchemaListener` adds both tables to the schema the ORM generates for their
connection, so `doctrine:migrations:diff` writes them. Without the ORM, build them from DBAL:

```php
use Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksTables;

$schema = UserBlocksTables::configure($connection->createSchemaManager()->introspectSchema(), 'phil_user_blocks_', $connection->getDatabasePlatform());
```

## Speed

Over SQLite in memory, among 1,000 members who each hold eleven measures and five filters: a mention checked in about
15 µs, a member's page compiled and a content judged in about 130 µs, a notification checked for 1,000 recipients in
about 130 ms, most of it reading back their 5,000 filters. The benchmark is `tests/Benchmark/UserBlocksBundleBench.php`.

## Measures of the instance

Two more tables keep the [measures of the instance](instance.md): `<prefix>instance_block` (id, target `kind:value`,
level, since; unique target) and `<prefix>instance_lift` (id, member, target; unique member and target, index on
target). Keys compare byte by byte on MySQL and MariaDB, as above. A lift is kept once; removing a measure deletes its
lifts in the same transaction. A migration generated after this version creates them.
