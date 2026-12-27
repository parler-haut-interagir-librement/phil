# Installation

```sh
composer require phil/bookmarks-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\BookmarksBundle\PhilBookmarksBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with the sodium extension, Symfony 8.2 or later and Doctrine ORM 3.8 or later.

## The tables

With DoctrineBundle, the bundle adds the mapping of its entities, by attributes, to the default entity manager. Two
tables hold the bookmarks: `phil_bookmark` and `phil_bookmark_list`. Create them with a migration:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Every instant is mapped as `datetime_utc_immutable`, and the queries that compare instants pass the same type: a web
server, a console command and a Messenger worker running in different time zones read the same instant. The SQL type is
the one of `datetime_immutable`. An instant read back is in UTC; display it in the reader's time zone, as Twig's `date`
filter does.

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the bookmarks and the lists of `Ann` are never those of `ann`, and
the page `A` is never the page `a`. `BinaryKeysListener` gives these fields the binary collation when the ORM loads
their metadata on MySQL or MariaDB; the mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_bookmark` | `member`, `target_id` |
| `phil_bookmark_list` | `member` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.3

Until 0.4, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for large
ones. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When `Ann` had kept a page, `ann` was given that
bookmark, and changing it changed the one of `Ann`: they keep the page again. An erasure made for one of the two before
the migration also removed the bookmarks and the lists of the other, which cannot be brought back from the tables. A
page removed or renamed also marked the bookmarks of the page whose identifier differs by case.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the members with their length, so that `ann`
followed by a space never reads, exports nor erases what is of `ann`; the tables hold one bookmark of a page and one
list of a name for the two, and saving the second throws the `UniqueConstraintViolationException` of Doctrine. If the
tables already hold both, the migration stops on `Duplicate entry` without losing a row; find them before it, delete
those with the spaces, then run it again:

```sql
SELECT target_type, BINARY target_id, RTRIM(member) FROM phil_bookmark
GROUP BY target_type, BINARY target_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
SELECT name_key, RTRIM(member) FROM phil_bookmark_list
GROUP BY name_key, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
```

## The reminders

The reminders are sent by a command, which needs symfony/console:

```sh
composer require symfony/console
```

Run it every few minutes, from a cron line or a schedule of the application, one at a time, as
[Reminders and privacy](reminders-and-privacy.md) explains.
