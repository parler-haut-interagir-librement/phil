# Storage

A `UsageStore` keeps the counters: one per subject, meter and counter start — a period, or a bucket of a rolling
window —, with when it stops counting in any window. A store makes three promises: an increment under a ceiling is
atomic, so two at the same moment are both counted or one is refused, never lost; a key recorded once is never counted
twice; a refused increment leaves neither its amount nor its key behind. A refund gives back at most what its key
counted, however often it is asked.

## In memory

`InMemoryUsageStore` keeps the counters in an array, for tests and for a single process — a command, a worker that
meters what it does in one run. They are lost with the object.

## In a database

`Dbal\DbalUsageStore` keeps them in two tables of a Doctrine DBAL connection, on PostgreSQL, MySQL, MariaDB or SQLite;
any other platform is refused at the first increment.

| Table | Key | Columns |
|---|---|---|
| `phil_usage_counter` | `subject`, `meter`, `starts_at` | `used`, `expires_at` (indexed) |
| `phil_usage_key` | `subject`, `meter`, `idempotency_key` | `starts_at`, `amount`, `refunded`, `expires_at` (indexed) |

Instants are Unix timestamps in `BIGINT` columns: no time zone is stored, and comparisons are integer comparisons. The
names are the constructor's second and third arguments: up to 63 lowercase letters, digits or `_`, not starting with
a digit.

**An increment is one transaction**: the key's row is inserted unless it is there, then the counter's row at zero
unless it is there — `ON CONFLICT DO NOTHING` on PostgreSQL, `INSERT IGNORE` on MySQL and MariaDB, `INSERT OR IGNORE`
on SQLite, so that a conflict never aborts the transaction —, then one statement adds the amount:

```sql
UPDATE phil_usage_counter SET used = used + ?
 WHERE subject = ? AND LENGTH(subject) = LENGTH(?) AND meter = ? AND starts_at = ? AND used + ? <= ?
```

That statement is the atomic step: the database locks the row while it checks and writes it, so a second request
waits for the first and sees its count. No row changed means refused; the transaction is rolled back. A key already
there means a duplicate; the transaction is rolled back before anything is counted. Inside a transaction of the
application, the increment nests in it and is undone with it.

**A refund is one transaction too.** The key's row — which keeps the start of the counter it went to, the amount it
counted and what was given back of it — is read and locked, `SELECT … FOR UPDATE` on PostgreSQL, MySQL and MariaDB;
SQLite has a single writer and takes the database's lock at the first write. What is left to give is computed from
that row, then the counter goes down by it where it still holds that much, and the key's `refunded` goes up by it. A
second refund of the same key waits for the first and finds nothing left; nothing to give, or a counter already
purged, rolls the transaction back. Inside a transaction of the application, the refund nests in it.

**Rolling windows** take what the earlier buckets hold off the limit before the conditional update of the current
bucket. Earlier buckets no longer change, so the check stays exact, except for two requests that straddle a bucket
boundary within the same instant — the window may then pass its limit by the amount of one of them.

## Creating the tables

`configureSchema()` adds both tables to a schema that lacks them. With the ORM, `Dbal\UsageSchemaListener` does it on
the `postGenerateSchema` event for the store's connection, so that `doctrine:migrations:diff` writes the migration and
`doctrine:schema:validate` keeps the tables:

```php
$store = new DbalUsageStore($connection);
$eventManager->addEventListener('postGenerateSchema', new UsageSchemaListener($connection, $store));
```

Without the ORM, a migration calls `$store->configureSchema($schema)` on the schema it builds.

### Collation of the keys

**Subjects, meters and keys compare byte by byte**, as PHP compares them: what `ann` uses is never counted on `Ann`.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_usage_counter` | `subject`, `meter` |
| `phil_usage_key` | `subject`, `meter`, `idempotency_key` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

`utf8mb4_bin` ignores the spaces that end a text. The store compares the lengths too: a subject or a key that differs
from another by these spaces only is never counted on it nor taken for its duplicate, and `consume()` and `record()`
throw `InvalidUsage` for the second of the two.

### Upgrading from 0.1

Until 0.2, the tables that `doctrine:migrations:diff` created on MySQL and MariaDB kept the default collation of the
connection: the keys folded case and accents. `doctrine:migrations:diff` now writes the migration that brings the
columns above to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL 8.4 and MariaDB 11.8.
MySQL rewrites the tables and holds the writes meanwhile: choose a quiet moment for large ones. Every row is kept. On
PostgreSQL and SQLite the diff has nothing to write.

Without the ORM, bring each table to its new columns in a migration of the application:

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\UsageMeter\Dbal\DbalUsageStore;

$manager = $connection->createSchemaManager();
$tables = new DbalUsageStore($connection)->configureSchema(Schema::editor()->create())->getTables();

foreach ($tables as $table) {
    $name = $table->getObjectName()->getUnqualifiedName()->getValue();
    $current = $manager->introspectTableByUnquotedName($name);
    $manager->alterTable($manager->createComparator()->compareTables($current, $table));
}
```

**What the collation had already confused stays to be repaired.** The uses of `ann` went to the counter of `Ann`, the
first of the two that was counted, and one quota served both; a use of `ann` under an idempotency key that `Ann` had
used was taken for a duplicate, and not counted. The tables keep nothing of the second subject: look among the subjects
of the application, such as its accounts, for those that differ by case or accents only. After the migration, the second
starts the current window at zero, and the first keeps the uses of both until the window ends: give back with `refund()`
what was counted under a key, or let the window end.

If the tables already hold two subjects or keys that differ by final spaces only, the migration stops on `Duplicate
entry` without losing a row of the table; find them before it, delete the ones with the spaces, then run it again:

```sql
SELECT RTRIM(subject), meter, starts_at FROM phil_usage_counter
GROUP BY BINARY RTRIM(subject), RTRIM(subject), meter, starts_at HAVING COUNT(*) > 1;

SELECT RTRIM(subject), meter, RTRIM(idempotency_key) FROM phil_usage_key
GROUP BY BINARY RTRIM(subject), RTRIM(subject), meter, BINARY RTRIM(idempotency_key), RTRIM(idempotency_key)
HAVING COUNT(*) > 1;
```

## The purge

`UsageMeter::purge()` — or the store's `purge($now)` — forgets the counters, and their keys, that stopped counting:
the end of a period, or the end of the window of a bucket. It returns how many rows went. Nothing breaks without it,
but the tables grow by one row per subject, meter and period; a daily task keeps them small.

## Erasing a subject

The rows name their subject, often a person's account. Two calls erase them, keys included, on every meter or on
the one a second argument names; each returns how many rows went:

```php
$meter->forget('account-1');        // everything: the account is closed
$meter->forgetEnded('account-1');   // what no longer counts: the account may stay open
```

`forget()` leaves the subject a whole quota, which a person could ask for by an erasure if their account stays open:
call it once the account can count nothing more. Otherwise `forgetEnded()` keeps the counters of the current windows;
they name the subject until those windows end, and the daily purge then removes them.
