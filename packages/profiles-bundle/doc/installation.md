# Installation

```sh
composer require phil/profiles-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\ProfilesBundle\PhilProfilesBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-dom` and `ext-mbstring`, Symfony 8.2.2 or later, and Doctrine ORM 3.8 or
later for the Doctrine store.

## The services the bundle reads

| Service | When | Option to name another |
|---|---|---|
| `doctrine.orm.default_entity_manager` | `store: doctrine`, the default | `entity_manager` |
| A `Phil\UserBlocks\UserBlocks` of `phil/user-blocks` | To keep a profile from the members its owner blocks | `user_blocks` |
| `http_client` | `link_verification` enabled without a checker of the application's own | `link_verification.http_client` |
| `event_dispatcher` | When the application has one; the events go nowhere otherwise | — |

## The tables

With Doctrine, the bundle adds its attribute mapping to the ORM and keeps three tables: `phil_profiles_profile`,
`phil_profiles_field` and `phil_profiles_name_change`. Generate the migration with Doctrine Migrations as for the
application's own entities.

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the profile, the fields and the former names of `Ann` are never
those of `ann`. `BinaryKeysListener` gives these fields the binary collation when the ORM loads their metadata on MySQL
or MariaDB; the mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_profiles_field` | `member` |
| `phil_profiles_name_change` | `member` |
| `phil_profiles_profile` | `member` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.4

The parts of a new profile start at `only_me`. An application whose members expect their profile to be read asks for the
audience in its form and passes it to `changePronouns()`, `changeBio()`, `changeLinks()` and `changeField()`; to keep
the former start of a field, set its `default_audience` to `members`. The rows already there keep their audience.

The keys the directory sorts and filters by compose the accents. A row written before keeps its former key until its
next change, which matters above all on PostgreSQL and SQLite. An empty migration brings them up to date, the same on
every database:

```php
use Phil\ProfilesBundle\Domain\Identifier;

public function postUp(Schema $schema): void
{
    foreach ($this->connection->fetchAllAssociative('SELECT member, sort_key FROM phil_profiles_profile') as $row) {
        $key = Identifier::key($row['sort_key'], Identifier::MAX_SORT_KEY_LENGTH);

        if ($key !== $row['sort_key']) {
            $this->connection->update('phil_profiles_profile', ['sort_key' => $key], ['member' => $row['member']]);
        }
    }

    foreach ($this->connection->fetchAllAssociative('SELECT member, name, filter_key FROM phil_profiles_field WHERE filter_key IS NOT NULL') as $row) {
        $key = Identifier::key($row['filter_key']);

        if ($key !== $row['filter_key']) {
            $this->connection->update('phil_profiles_field', ['filter_key' => $key], ['member' => $row['member'], 'name' => $row['name']]);
        }
    }
}
```

### Upgrading from 0.3

Until 0.4, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for large
ones. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When `Ann` had a profile, `ann` was given it: `ann`
could not create their own, and what they changed was written on the profile of `Ann`. They create their profile after
the migration, and `Ann` checks theirs. An erasure or an export made for one of the two before the migration also took
what was of the other; an erased profile cannot be brought back from the tables.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the members with their length, so that `ann`
followed by a space never reads, exports nor erases what is of `ann`; the tables hold one profile for the two, and
saving the second throws the `UniqueConstraintViolationException` of Doctrine. If the tables already hold both, the
migration stops on `Duplicate entry` without losing a row; find them before it, delete those with the spaces, then run
it again:

```sql
SELECT RTRIM(member) FROM phil_profiles_profile
GROUP BY BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
SELECT name, RTRIM(member) FROM phil_profiles_field
GROUP BY name, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
```
