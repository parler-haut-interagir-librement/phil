# Installation

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the bundle declares and is tested on |
| Symfony | 8.2 or later | The dependency injection, forms and translation contracts |
| Doctrine ORM | 3.7 or later | The resources and reservations are entities, sorted by PHP's `SortDirection` |
| Doctrine DBAL | 4.5 or later | The moments in its `datetime_utc_immutable` type |
| `symfony/polyfill-php86` | 1.37 or later | PHP's `SortDirection` on PHP 8.5 |
| `symfony/console` | optional | The two commands |
| `symfony/messenger` | optional | The reminders sent as messages |
| `phil/calendar-bundle` | optional | The confirmed reservations in the calendar's views |

```sh
composer require phil/reservation-bundle
```

With Symfony Flex, the recipe registers the bundle; its defaults need no configuration file. Without Flex, register
the bundle in `config/bundles.php`:

```php
// config/bundles.php
return [
    // …
    Phil\ReservationBundle\PhilReservationBundle::class => ['all' => true],
];
```

The bundle maps its entities in DoctrineBundle on its own. Create the tables `phil_reservation_resource` and
`phil_reservation` with the application's migrations:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

The services read the time from the `clock` service, which FrameworkBundle registers with `symfony/clock`.

## Collation of the keys

On MySQL and MariaDB, whose default collations fold case and accents, `holder` takes `utf8mb4_bin`, set on the mapping
by `BinaryKeysListener`: a query of the application for the holder `ann` never finds the reservations of `Ann`.
PostgreSQL and SQLite compare these identifiers byte by byte already. `utf8mb4_bin` ignores the spaces that end a text:
an application whose identifiers may end with one compares `LENGTH()` too.

## Upgrading from 0.1

Until 0.2, the column kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings it to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the table and holds the writes meanwhile: choose a quiet moment for a large
one. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** The bundle never searches by holder itself. An
application that did, to show, export or erase the reservations of a person, took those of `Ann` for `ann` too: check
what it erased.
