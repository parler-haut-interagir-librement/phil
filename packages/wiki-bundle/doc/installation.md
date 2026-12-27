# Installation

```sh
composer require phil/wiki-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\WikiBundle\PhilWikiBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2.2 or later and Doctrine ORM 3.8 or later.

## The tables

With DoctrineBundle, the bundle adds the mapping of its entities, by attributes, to the default entity manager. Five
tables hold the wiki: `phil_wiki_page`, `phil_wiki_revision`, `phil_wiki_link`, `phil_wiki_redirect` and
`phil_wiki_category`. Create them with a migration:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Every instant is mapped as `datetime_utc_immutable`, and the queries that compare instants pass the same type: a web
server, a console command and a Messenger worker running in different time zones read the same instant. The SQL type is
the one of `datetime_immutable`. An instant read back is in UTC; display it in the reader's time zone, as Twig's `date`
filter does.

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the revisions of `Ann` are never those of `ann`, the pages of the
wiki `Club` are never those of `club`, and a page is filed under `Été` and `Ete` at once. `BinaryKeysListener` gives
these fields the binary collation when the ORM loads their metadata on MySQL or MariaDB; the mapping itself stays the
same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_wiki_category` | `category_key`, `wiki` |
| `phil_wiki_link` | `wiki` |
| `phil_wiki_page` | `wiki` |
| `phil_wiki_redirect` | `wiki` |
| `phil_wiki_revision` | `author` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.4

Until 0.5, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for large
ones. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When the wiki `Club` had a page, `club` could not have
one with the same slug, and each listed the pages of the other: nothing was written in the wrong wiki, and the listings
are right after the migration. An erasure made for `Ann` before it also gave the revisions of `ann` to the stand-in,
which cannot be undone from the tables.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the authors with their length, so that an erasure
asked for `ann` followed by a space never takes the revisions of `ann`. The name of a wiki and a category never end with
a space: the migration finds no duplicate to stop on.

## Collaborative editing

To let several people edit one page at once, install `phil/edit-lock-bundle` and enable the block store, as
[Collaborative editing](collaborative-editing.md) explains:

```sh
composer require phil/edit-lock-bundle
```
