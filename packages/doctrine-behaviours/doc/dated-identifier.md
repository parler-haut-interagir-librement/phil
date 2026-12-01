# Dated identifier

| Type | Kind | Role |
|---|---|---|
| `Contract\DatedIdentifiable` | interface | `datedId()`, `assignDatedId()`, `datedIdTime()` |
| `DatedIdentifierEntity` | trait | The primary key `id`, a `guid` column |
| `DatedIdentifierListener` | listener: `prePersist` | Gives a new record a UUID v7 of the clock's time |

The identifier is a UUID v7 of `symfony/uid`: 48 bits of milliseconds followed by random bits. Identifiers sort in the
order they were made, a primary key on them stays compact, and any tool that reads a UUID reads this one, with no format
of our own to document or parse.

```php
$ticket->datedId();                                // '019a4f2e-…', known once persisted
$ticket->datedIdTime();                            // the moment it holds
```

An identifier given beforehand is kept, and must be a UUID v7: `assignDatedId()` refuses anything else.

The time of creation can be read from the identifier: where that time is itself sensitive, use a random identifier. The
listener has to be registered, since nothing else gives the entity its key.

## Searching a period

The key sorts in the order of time on SQLite, PostgreSQL and MySQL alike, so a period is found on the primary key
itself, with no date column and no index of its own. `UuidV7::createBoundaries()` gives the lowest and the highest
identifier of a millisecond: the period starts at the lowest identifier of its first millisecond, included, and stops
before the lowest identifier of the first millisecond after it.

```php
use Symfony\Component\Uid\UuidV7;

[$from] = UuidV7::createBoundaries(new DateTimeImmutable('2026-11-01 00:00 UTC'));
[$to] = UuidV7::createBoundaries(new DateTimeImmutable('2026-12-01 00:00 UTC'));

$tickets = $manager->createQueryBuilder()
    ->select('t')
    ->from(Ticket::class, 't')
    ->where('t.id >= :from')
    ->andWhere('t.id < :to')
    ->orderBy('t.id')
    ->setParameter('from', $from->toRfc4122())
    ->setParameter('to', $to->toRfc4122())
    ->getQuery()
    ->getResult();
```

The bounds are passed in their text form, lowercase, the form the trait stores. The `guid` column is the native
`uuid` type on PostgreSQL, which compares bytes, and text on SQLite and MySQL, where digits sort before lowercase
letters both under the binary collation `BinaryKeysListener` gives the key and under the default collation. The bounds are cut to the millisecond, and their time is read in UTC: a period given in a
local time zone is found from the moment it names. A record whose identifier was given beforehand is found at the time
that identifier holds, not at the time it was saved.
