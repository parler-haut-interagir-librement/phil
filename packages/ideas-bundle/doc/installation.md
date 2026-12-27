# Installation

```sh
composer require phil/ideas-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\IdeasBundle\PhilIdeasBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with mbstring, Symfony 8.2 or later and Doctrine ORM 3.8 or later. It installs
`phil/ranking`, `symfony/clock`, `symfony/config`, `symfony/dependency-injection` and `symfony/uid`.

## Optional packages

| Package | What it brings | Configuration |
|---|---|---|
| `phil/poll-bundle` | The consultations: a choice among ideas by a poll | `consultations.enabled: true` |
| `symfony/console` | The command `phil:ideas:maintain` | none: installed is enough |

Consultations turned on without phil/poll-bundle, and without a service of the application under
`consultations.service`, fail the container build with the `composer require` line to run.

## The tables

With the default `doctrine` store, the bundle maps its entities on the entity manager named by `entity_manager`
(`default`), from attributes, in four tables:

| Table | What it holds |
|---|---|
| `phil_ideas_idea` | The ideas: board, author, title, text, status, count of supports, response, threshold, merge target, Hot key |
| `phil_ideas_support` | One row per member and supported idea, with its board and whether it counts against the budget |
| `phil_ideas_update` | The history of each idea: changes of status with their reason, and responses |
| `phil_ideas_consultation` | The consultations: board, poll, question, ideas, kind of ballot, closing, result |

Generate the migration as for the application's own entities:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Every instant is mapped as `datetime_utc_immutable`, and the queries that compare instants pass the same type: a web
server, a console command and a Messenger worker running in different time zones read the same instant. The SQL type is
the one of `datetime_immutable`. An instant read back is in UTC; display it in the reader's time zone, as Twig's `date`
filter does.

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the supports and the ideas of `Ann` are never those of `ann`.
`BinaryKeysListener` gives these fields the binary collation when the ORM loads their metadata on MySQL or MariaDB; the
mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_ideas_consultation` | `board`, `opened_by`, `closed_by` |
| `phil_ideas_idea` | `board`, `author`, `responded_by` |
| `phil_ideas_support` | `member`, `board` |
| `phil_ideas_update` | `author` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.3

Until 0.4, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. The server rewrites
the tables and holds the writes meanwhile: choose a quiet moment for large ones. Every row is kept. On PostgreSQL and
SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When `ann` supported an idea after `Ann`, nothing was
written for them, and withdrawing that support removed the support of `Ann`: they support it again. The budget of
supports counted both. An erasure made for `Ann` before the migration also gave the ideas of `ann` to the stand-in and
removed their supports, which cannot be undone from the tables.

`utf8mb4_bin` ignores the spaces that end a text, so the bundle refuses the identifier of a member that ends with one:
`ann` and `ann` followed by a space are never two members. Rows of an earlier version may hold such an identifier: they
are never read, counted nor removed for `ann`, and an erasure refuses the identifier. Find them before the migration,
which stops on `Duplicate entry`, without losing a row, when a table holds both. Delete those with the spaces where both
are there, and take the spaces off the others, then run it:

```sql
SELECT idea_id, RTRIM(member) FROM phil_ideas_support
GROUP BY idea_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
```

## The maintenance

The Hot key of an idea is stored, so that a board sorts in SQL; it decays with time, and the maintenance computes it
again until it settles. The consultations with a closing instant close when the maintenance runs after it. Run it every
few minutes, from a cron line or a schedule of the application:

```sh
bin/console phil:ideas:maintain
```

It refreshes 500 keys per run by default, at most 1,000 with `--limit`, and closes up to 100 consultations;
`--keys` and `--consultations` run one part only.
