# Installation

```sh
composer require phil/forum-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\ForumBundle\PhilForumBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with mbstring, Symfony 8.2 or later and Doctrine ORM 3.8 or later. It installs
`phil/ranking`, `phil/url`, `symfony/clock`, `symfony/config`, `symfony/dependency-injection` and `symfony/uid`.

## Optional packages

Each part is wired when the configuration names it or its package is installed, and left out otherwise:

| Package | What it brings | Configuration |
|---|---|---|
| `phil/trust-levels` | The new accounts are the members whose level does not open a privilege | `newcomers.trust_levels` |
| `phil/user-blocks` | A member who blocks another takes no reply from them | `user_blocks` |
| `phil/moderation-bundle` | Reports on threads and replies go to its queue; its decisions hide, show or delete them | `moderation: true` |
| `phil/privacy-bundle` | The erasure and access requests reach what a member wrote, former texts included | `privacy: true` |
| `symfony/console` | The command `phil:forum:maintain` | none: installed is enough |

A forgotten package fails the container build with the `composer require` line to run.

## The tables

With the default `doctrine` store, the bundle maps its entities on the entity manager named by `entity_manager`
(`default`), from attributes, in five tables, and the versions of
`phil/doctrine-behaviours`, where the former texts of the posts are:

| Table | What it holds |
|---|---|
| `phil_forum_forum` | The forums: key, parent, title, description, tags offered, slow mode, archiving delay |
| `phil_forum_thread` | The threads: forum, author, title, link, text, tags, counts, Hot key, states, timer, merge target |
| `phil_forum_post` | The replies: thread, author, text, the post answered, visibility, votes |
| `phil_forum_vote` | One row per member and voted thread or reply |
| `phil_forum_read_mark` | One row per member and thread read |
| `phil_record_version` | One row per former text, shared with the other packages that keep versions |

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

**Keys compare byte by byte**, as PHP compares them: the votes, the read marks and the posts of `Ann` are never those of
`ann`. `BinaryKeysListener` gives these fields the binary collation when the ORM loads their metadata on MySQL or
MariaDB; the mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_forum_forum` | `forum_key`, `parent_key` |
| `phil_forum_post` | `author`, `edited_by` |
| `phil_forum_read_mark` | `member` |
| `phil_forum_thread` | `forum_key`, `author`, `edited_by` |
| `phil_forum_vote` | `voter` |
| `phil_record_version` | `subject_table`, `subject_id`, `created_by`, `updated_by` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.3

`doctrine:migrations:diff` writes the migration that adds `edited_by`, `version_number` and `version_frozen` to
`phil_forum_thread` and `phil_forum_post`, and the table `phil_record_version` unless another package already brought
it. Run it with `doctrine:migrations:migrate` before the new code answers. Every row is kept, and the text a post holds
becomes its first former text at its next revision. The texts that earlier versions replaced were never kept.

### Upgrading from 0.2

Until 0.3, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. The server rewrites
the tables and holds the writes meanwhile: choose a quiet moment for large ones. Every row is kept. On PostgreSQL and
SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When `ann` voted after `Ann`, nothing was written for
them, and withdrawing that vote removed the vote of `Ann`: they vote again. A read mark was shared: the threads that
`ann` read stay marked for whoever opened them first. An erasure made for `Ann` before the migration also gave the
threads and the replies of `ann` to the stand-in, which cannot be undone from the tables.

`utf8mb4_bin` ignores the spaces that end a text, so the bundle refuses the identifier of a member that ends with one:
`ann` and `ann` followed by a space are never two members. Rows of an earlier version may hold such an identifier: they
are never read, counted nor removed for `ann`, and an erasure refuses the identifier. Find them before the migration,
which stops on `Duplicate entry`, without losing a row, when a table holds both. Delete those with the spaces where both
are there, and take the spaces off the others, then run it:

```sql
SELECT subject_id, RTRIM(voter) FROM phil_forum_vote
GROUP BY subject_id, BINARY RTRIM(voter), RTRIM(voter) HAVING COUNT(*) > 1;
SELECT thread_id, RTRIM(member) FROM phil_forum_read_mark
GROUP BY thread_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
```

## The maintenance

Timers, archiving after inactivity, the refresh of the Hot keys and the emptying of merged threads happen when the
maintenance runs. Run it every few minutes, from a cron line or a schedule of the application:

```sh
bin/console phil:forum:maintain
```

Each part handles 500 threads per run by default, at most 1,000 with `--limit`; [Using the
forums](forums.md#maintenance) describes each part.
