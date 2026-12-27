# Installation

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the bundle declares and is tested on |
| Symfony | 8.2 or later | The dependency injection, the console and the identifiers |
| Doctrine ORM | 3.8 or later | The lists and their entries are entities, mapped by attributes |
| `phil/notifications-bundle` | 0.4, optional | To tell participants of their offers; see [Notifications](notifications.md) |

```sh
composer require phil/waitlist-bundle
```

With Symfony Flex, the recipe registers the bundle; its defaults need no configuration file. Without Flex, register
the bundle in `config/bundles.php`:

```php
// config/bundles.php
return [
    // …
    Phil\WaitlistBundle\PhilWaitlistBundle::class => ['all' => true],
];
```

The bundle maps its entities in DoctrineBundle on its own. Create the tables `phil_waitlist` and `phil_waitlist_entry`
with the application's migrations:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

The services read the time from the `clock` service, which FrameworkBundle registers with `symfony/clock`, and send
their events through the `event_dispatcher` service when there is one.

## Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the entry of `Ann` is never given to `ann`. `BinaryKeysListener`
gives these fields the binary collation when the ORM loads their metadata on MySQL or MariaDB; the mapping itself stays
the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_waitlist` | `subject_id` |
| `phil_waitlist_entry` | `participant` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

## Upgrading from 0.2

Until 0.3, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. The server rewrites
the tables and holds the writes meanwhile: choose a quiet moment for large ones. Every row is kept. On PostgreSQL and
SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When `ann` joined a list where `Ann` was waiting, they
were given the entry of `Ann`, and nothing was written for them: ask them to join again. The lists of the subjects `S-1`
and `s-1` were one: its entries stay on the subject that opened it, and the other opens its own.

The identifier of a participant or of a subject never holds a space: the final spaces that `utf8mb4_bin` ignores cannot
confuse two of them.

## Lapsing the offers on a schedule

An offer lapses when `phil:waitlist:lapse` runs after its deadline. Run it every minute, from Symfony Scheduler:

```php
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;

$schedule->add(RecurringMessage::every('1 minute', new RunCommandMessage('phil:waitlist:lapse')));
```

or from cron:

```text
* * * * * php /path/to/bin/console phil:waitlist:lapse --quiet
```

Each run lapses at most `batch` offers on each of at most `batch` lists; the next run takes the rest.
