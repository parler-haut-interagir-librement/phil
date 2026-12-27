# Installation

```sh
composer require phil/qa-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\QaBundle\PhilQaBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-mbstring`, Symfony 8.2 or later, and Doctrine ORM 3.8 or later for the
Doctrine store. It sorts with `phil/ranking`, which it requires.

## The tables

With Doctrine, the bundle adds its attribute mapping to the ORM and keeps three tables: `phil_qa_question`,
`phil_qa_answer` and `phil_qa_vote`. Generate the migration with Doctrine Migrations as for the application's own
entities.

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the votes, the questions and the answers of `Ann` are never those
of `ann`, and the section `News` is never read for `news`. `BinaryKeysListener` gives these fields the binary collation
when the ORM loads their metadata on MySQL or MariaDB; the mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_qa_answer` | `author` |
| `phil_qa_question` | `section`, `author`, `accepted_by`, `closed_by` |
| `phil_qa_vote` | `voter` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.3

Until 0.4, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for large
ones. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When `ann` voted after `Ann`, nothing was written for
them, and withdrawing that vote removed the vote of `Ann`: they vote again. With one answer per member, the answer of
`ann` was refused after the one of `Ann`: they answer again. An erasure made for one of the two before the migration
also gave the questions and the answers of the other to the stand-in, which cannot be undone from the tables.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the members with their length, so that `ann`
followed by a space never reads nor removes what is of `ann`; the table of votes holds one vote for the two, and saving
the second throws the `UniqueConstraintViolationException` of Doctrine. If the tables already hold both, the migration
stops on `Duplicate entry` without losing a row; find them before it, delete those with the spaces, then run it again:

```sql
SELECT post_id, RTRIM(voter) FROM phil_qa_vote
GROUP BY post_id, BINARY RTRIM(voter), RTRIM(voter) HAVING COUNT(*) > 1;
```

## Who moderates

Out of the box, every member asks, answers and votes in every section, and only the members listed under
`moderators` moderate. An application with its own roles implements `QaPolicyInterface` and names it in `policy`; see
[Questions and answers](questions-and-answers.md#the-policy).

## Reputation

With `phil/reputation` installed, name its `Reputation` service in `reputation.service`: a vote recognizes the author of
the post as `helpful`, an accepted answer as `accepted`. See [Votes and reputation](votes-and-reputation.md).

```sh
composer require phil/reputation
```

```yaml
# config/packages/phil_qa.yaml
phil_qa:
    reputation:
        service: Phil\Reputation\Reputation
```

## Blocks

With `phil/user-blocks` installed, name its `UserBlocks` service in `user_blocks`: two members one of whom blocks the
other neither answer nor vote for each other's posts. See [Questions and answers](questions-and-answers.md#blocks).

## The scheduled work

Two methods of `QaMaintenance` belong in the application's scheduler: `refreshKeys()`, which keeps the Hot order of the
listings current, and `remindAcceptance()`, when `reminder_days` is set. See
[Questions and answers](questions-and-answers.md#the-scheduled-work).
