# Installation

```sh
composer require phil/booking-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_booking.yaml`, which turns the [booking page](page.md)
on without a type, and `config/routes/phil_booking.yaml`. Without Flex, register the bundle after
`phil/reservation-bundle` in `config/bundles.php`:

```php
Phil\ReservationBundle\PhilReservationBundle::class => ['all' => true],
Phil\BookingBundle\PhilBookingBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later and Symfony 8.2 or later. Each appointment type names a resource of
`phil/reservation-bundle`: create it first, with its hours, buffers, grid and reminders, then copy its identifier into the
configuration.

The bundle maps four tables, `phil_booking_appointment`, `phil_booking_link`, `phil_booking_proposal` and
`phil_booking_package`: create them with `bin/console doctrine:migrations:diff`. The booking page also needs
TwigBundle and `twig/extra-bundle`, its routes, its assets and two commands [on a schedule](page.md#setting-it-up).

## Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the packages of `Ann` are never those of `ann`, the payment `pi_a`
is never the payment `pi_A`, and the appointments of `josé@example.org` are never those of `jose@example.org`. An
address is still found whatever its case. `BinaryKeysListener` gives these fields the binary collation when the ORM
loads their metadata on MySQL or MariaDB; the mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_booking_appointment` | `email`, `type` |
| `phil_booking_link` | `type` |
| `phil_booking_package` | `holder`, `reference` |
| `phil_booking_proposal` | `type` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

## Upgrading from 0.1

Until 0.2, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for large
ones. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** A package sold under the reference `pi_A` was not
created when `pi_a` was already sold: the first one was returned in its place. Compare the packages with the payments
received, and sell the missing ones again. An export or an erasure made for one of two persons before the migration also
took the appointments of the other; what was erased cannot be brought back from the tables. An application that wrote
one person in two ways, such as `Ann` and `ann`, now has two: bring the rows to one spelling before the migration.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the holders and the references with their length,
so that `ann` followed by a space never reads, exports nor erases what is of `ann`; the table holds one package for two
references that differ by such spaces only, and saving the second throws the `UniqueConstraintViolationException` of
Doctrine. If the tables already hold both, the migration stops on `Duplicate entry` without losing a row; find them
before it, delete those with the spaces, then run it again:

```sql
SELECT RTRIM(reference) FROM phil_booking_package
GROUP BY BINARY RTRIM(reference), RTRIM(reference) HAVING COUNT(*) > 1;
```
