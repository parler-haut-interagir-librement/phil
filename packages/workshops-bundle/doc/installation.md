# Installation

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the bundle declares and is tested on |
| Symfony | 8.2 or later | The dependency injection and the translation contracts |
| Doctrine ORM | 3.8 or later | The workshops, sessions and registrations are entities, sorted by PHP's `SortDirection` |
| Doctrine DBAL | 4.6 or later | The moments in its `datetime_utc_immutable` type |
| `phil/reservation` | 0.1 | The span of a session, its `Interval` |
| `symfony/polyfill-php86` | 1.43 or later | PHP's `SortDirection` on PHP 8.5 |
| `phil/waitlist-bundle` | 0.3, optional | A waiting list per session that offers the freed seats in turn |

```sh
composer require phil/workshops-bundle
```

With Symfony Flex, the recipe registers the bundle; its defaults need no configuration file. Without Flex, register
the bundle in `config/bundles.php`:

```php
// config/bundles.php
return [
    // …
    Phil\WorkshopsBundle\PhilWorkshopsBundle::class => ['all' => true],
];
```

The bundle maps its entities in DoctrineBundle on its own. Create the tables `phil_workshops_workshop`,
`phil_workshops_session` and `phil_workshops_registration` with the application's migrations:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

For the waiting lists, install and register phil/waitlist-bundle too; its tables,
`phil_waitlist` and `phil_waitlist_entry`, come with the same migrations:

```sh
composer require phil/waitlist-bundle
```

The services read the time from the `clock` service, which FrameworkBundle registers with `symfony/clock`, and send
their events through the `event_dispatcher` service when there is one.

## Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the registration of `Ann` is never the one of `ann`.
`BinaryKeysListener` gives this field the binary collation when the ORM loads its metadata on MySQL or MariaDB; the
mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_workshops_registration` | `participant` |

On MySQL and MariaDB, this column takes the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: the
column keeps the default.

## Upgrading from 0.1

Until 0.2, this column kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings it to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the table and holds the writes meanwhile: choose a quiet moment for a large
one. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When `ann` registered in a session after `Ann`, they
were given the registration of `Ann` and no seat was taken for them: they register again, if seats are left. A
cancellation asked by `ann` cancelled the registration of `Ann`: check the cancelled registrations of the sessions to
come.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the participants with their length, so that `ann`
followed by a space never has the registration of `ann`. No participant is a key of the table: the migration finds no
duplicate to stop on.
