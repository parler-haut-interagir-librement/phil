# Installation

```sh
composer require phil/series-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\SeriesBundle\PhilSeriesBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and Doctrine ORM 3.8 or later.

## The tables

With DoctrineBundle, the bundle adds the mapping of its entities, by attributes, to the default entity manager. Five
tables hold the series: `phil_series`, `phil_series_season`, `phil_series_entry`, `phil_series_reading` and
`phil_series_start`. Create them with a migration:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Another entity manager is named by the option `entity_manager`, as [Configuration](configuration.md) shows.

Every instant is mapped as `datetime_utc_immutable`, and the queries that compare instants pass the same type: a web
server, a console command and a Messenger worker running in different time zones read the same instant. The SQL type is
the one of `datetime_immutable`. An instant read back is in UTC; display it in the reader's time zone, as Twig's `date`
filter does.

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the readings and the starts of `Ann` are never those of `ann`, and
the article `A` is never the article `a`. `BinaryKeysListener` gives these fields the binary collation when the ORM
loads their metadata on MySQL or MariaDB; the mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_series_entry` | `target_id` |
| `phil_series_reading` | `member`, `target_id` |
| `phil_series_start` | `member` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.2

Until 0.3, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for large
ones. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When `Ann` had read an article or started a series,
`ann` was taken for them, and nothing was written for `ann`: their progress starts again after the migration. An erasure
made for one of the two before the migration also removed the readings and the starts of the other, which cannot be
brought back from the tables.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the members with their length, so that `ann`
followed by a space never reads, exports nor erases what is of `ann`; the tables hold one reading of an article and one
start of a series for the two, and saving the second throws the `UniqueConstraintViolationException` of Doctrine. If the
tables already hold both, the migration stops on `Duplicate entry` without losing a row; find them before it, delete
those with the spaces, then run it again:

```sql
SELECT series_id, RTRIM(member) FROM phil_series_start
GROUP BY series_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
SELECT target_type, BINARY target_id, RTRIM(member) FROM phil_series_reading
GROUP BY target_type, BINARY target_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
```
