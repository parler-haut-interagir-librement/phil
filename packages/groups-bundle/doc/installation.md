# Installation

```sh
composer require phil/groups-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\GroupsBundle\PhilGroupsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-mbstring`, Symfony 8.2 or later, and Doctrine ORM 3.8 or later for the
Doctrine store.

## The services the bundle reads

The bundle uses two services of the application, both plain libraries:

| Service | Built from | Option to name another |
|---|---|---|
| `Phil\Spaces\Spaces` | `phil/spaces`: a `ModuleRegistry` with `GroupModules::meetings()` among its modules, and a store | `spaces` |
| `Phil\TrustLevels\TrustLevels` | `phil/trust-levels`: a ladder, a store and a clock | `creation.trust_levels` |

```yaml
# config/services.yaml
services:
    Phil\Spaces\ModuleRegistry:
        arguments:
            - ['@app.module.meetings', '@app.module.forum']
    app.module.meetings:
        class: Phil\Spaces\ModuleDefinition
        factory: ['Phil\GroupsBundle\Application\GroupModules', 'meetings']
    Phil\Spaces\Spaces:
        arguments: ['@Phil\Spaces\ModuleRegistry', '@app.space_store', '@?event_dispatcher']
```

`TrustLevels` is needed only while `creation.privilege` is set, which it is by default. An application without trust
levels sets `creation.privilege: ~` or names its own policy in `creation.policy`.

## The tables

With Doctrine, the bundle adds its attribute mapping to the ORM and keeps four tables: `phil_groups_group`,
`phil_groups_membership`, `phil_groups_meeting` and `phil_groups_attendance`. Generate the migration with Doctrine
Migrations as for the application's own entities.

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the memberships, the attendance and the groups of `Ann` are never
those of `ann`. `BinaryKeysListener` gives these fields the binary collation when the ORM loads their metadata on MySQL
or MariaDB; the mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_groups_attendance` | `member`, `recorded_by` |
| `phil_groups_group` | `created_by` |
| `phil_groups_meeting` | `created_by` |
| `phil_groups_membership` | `member`, `invited_by` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.5

`phil_groups_membership` gains the column `joined_at`. `doctrine:migrations:diff` writes the migration, on every
database, and leaves the column empty: add this statement after it, by hand.

```sql
UPDATE phil_groups_membership SET joined_at = changed_at WHERE status = 'active';
```

A member whose role changed before takes the date of that change, the only one kept. Run the migration before the new
code serves a page: without the column, every reading of a membership fails.

Until 0.6, two organizers who left at once could leave a group without any. Find those groups:

```sql
SELECT g.id, g.slug FROM phil_groups_group g
WHERE NOT EXISTS (SELECT 1 FROM phil_groups_membership m
                  WHERE m.group_id = g.id AND m.role = 'organizer' AND m.status = 'active');
```

### Upgrading from 0.4

Until 0.5, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for large
ones. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When `Ann` was in a group, `ann` was taken for them,
with their role: `ann` could not join, saw what `Ann` sees, and leaving took `Ann` out. `ann` joins again, and the
organizers check the members of each group. An erasure made for one of the two before the migration also removed the
memberships and the attendance of the other, and gave their groups to the stand-in, which cannot be undone from the
tables.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the members with their length, so that `ann`
followed by a space never reads, exports nor erases what is of `ann`; the tables hold one membership and one attendance
for the two, and saving the second throws the `UniqueConstraintViolationException` of Doctrine. If the tables already
hold both, the migration stops on `Duplicate entry` without losing a row; find them before it, delete those with the
spaces, then run it again:

```sql
SELECT group_id, RTRIM(member) FROM phil_groups_membership
GROUP BY group_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
SELECT meeting_id, occurrence, RTRIM(member) FROM phil_groups_attendance
GROUP BY meeting_id, occurrence, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
```
