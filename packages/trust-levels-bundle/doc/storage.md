# Storage

The `doctrine` store keeps the levels and the pseudonyms in two tables of the configured DBAL connection, on any
platform Doctrine DBAL supports. `Infrastructure\Doctrine\TrustTables` describes them.

## The tables

`<prefix>member`, one row per member whose standing was saved:

| Column | Type | Content |
|---|---|---|
| `member` | string (191), primary key | The member's identifier |
| `level` | string (64) | The level the member stands at |
| `since` | datetime | When the member reached it |
| `failing_since` | datetime, null | Since when the level is no longer met, while its grace runs |
| `pin_kind` | string (16), null | `granted` or `restricted`, for a level set by hand |
| `pin_level` | string (64), null | The floor or the ceiling |
| `pin_by` | string (191), null | Who set it |
| `pin_reason` | string (500), null | Why |
| `pin_at` | datetime, null | When |

`<prefix>pseudonym`, one row per pseudonym worn in a context:

| Column | Type | Content |
|---|---|---|
| `context` | string (100), primary key | Where the pseudonym is worn, such as `course:intro-php` |
| `handle` | string (22), primary key | The pseudonym, `p-` and 20 hexadecimal digits |
| `member` | string (191), indexed | Who wears it |
| `since` | datetime | When it was first worn |

Instants are kept in UTC, to the second. On MySQL and MariaDB, the member, the context and the handle are stored in
`utf8mb4` with the `utf8mb4_bin` collation, so that `Member-7` and `member-7` stay two members; PostgreSQL's default
collations and SQLite already compare bytes. The integration suite checks both on MySQL 8.4 and PostgreSQL 17
([Testing](testing.md)).

A row the bundle did not write — an unknown kind of pin, an instant in another format — is refused with
`StoredTrustUnreadable`, never read as a guess.

## Saving

A save is an `UPDATE` of the member's row; when there is none, an `INSERT`, and when a concurrent request inserted it
first, the `UPDATE` again. A pseudonym is inserted once: the primary key refuses a second record, and the first stays.
Each `INSERT` runs in a transaction of its own, a save point when the application's transaction is open: PostgreSQL
aborts a whole transaction on a refused statement, and the save point keeps the application's alive.

The erasure of a member deletes their row and the rows of the pseudonyms they wear, and the pins they set on others
name `[erased]` (`DbalTrustStore::ERASED`) instead of them ([Moderation and other packages](integrations.md#export-and-erasure)).
The database role of the application needs `SELECT`, `INSERT` and `UPDATE` on both tables, and `DELETE` for the
erasure.

## Migrations

With doctrine/orm installed, `TrustSchemaListener` adds both tables to the schema the ORM generates for their
connection, so `doctrine:migrations:diff` writes them. Without the ORM, build them from DBAL:

```php
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\TrustTables;

$schema = TrustTables::configure($connection->createSchemaManager()->introspectSchema(), 'phil_trust_', $connection->getDatabasePlatform());
```

## In memory

The `memory` store keeps everything in the process, for tests: a worker would share it between requests, so never use
it in production.
