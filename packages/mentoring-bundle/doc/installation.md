# Installation

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the bundle declares and is tested on |
| Symfony | 8.2 or later | The dependency injection and the configuration |
| Doctrine ORM | 3.8 or later | The programs, profiles, mentorships, meetings and notes are entities, sorted by PHP's `SortDirection` |
| Doctrine DBAL | 4.6 or later | The moments in its `datetime_utc_immutable` type |
| `symfony/uid` | 8.2 or later | The identifiers, UUID version 7 |
| `symfony/polyfill-php86` | 1.43 or later | PHP's `SortDirection` on PHP 8.5 |

```sh
composer require phil/mentoring-bundle
```

With Symfony Flex, the recipe registers the bundle; its defaults need no configuration file. Without Flex, register
the bundle in `config/bundles.php`:

```php
// config/bundles.php
return [
    // …
    Phil\MentoringBundle\PhilMentoringBundle::class => ['all' => true],
];
```

The bundle maps its entities in DoctrineBundle on its own. Create the tables `phil_mentoring_program`,
`phil_mentoring_profile`, `phil_mentoring_mentorship`, `phil_mentoring_meeting` and `phil_mentoring_note` with the
application's migrations:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

The service reads the time from the `clock` service, which FrameworkBundle registers with `symfony/clock`, and sends
its events through the `event_dispatcher` service when there is one.

## Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the profiles, the mentorships and the notes of `Ann` are never
those of `ann`. `BinaryKeysListener` gives these fields the binary collation when the ORM loads their metadata on MySQL
or MariaDB; the mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_mentoring_mentorship` | `mentee`, `mentor` |
| `phil_mentoring_note` | `author` |
| `phil_mentoring_profile` | `participant` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

## Upgrading from 0.2

Until 0.3, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for large
ones. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When `Ann` had a profile in a program, `ann` was given
it and could not have their own: they declare it after the migration, and `Ann` checks theirs. An export or an erasure
made for one of the two before the migration also took the profiles, the mentorships and the notes of the other; what
was erased cannot be brought back from the tables.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the participants with their length, so that `ann`
followed by a space never reads, exports nor erases what is of `ann`; a program holds one profile in a role for the two,
and saving the second throws the `UniqueConstraintViolationException` of Doctrine. If the tables already hold both, the
migration stops on `Duplicate entry` without losing a row; find them before it, delete those with the spaces, then run
it again:

```sql
SELECT program, role, RTRIM(participant) FROM phil_mentoring_profile
GROUP BY program, role, BINARY RTRIM(participant), RTRIM(participant) HAVING COUNT(*) > 1;
```
