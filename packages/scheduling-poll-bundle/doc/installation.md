# Installation

```sh
composer require phil/scheduling-poll-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\SchedulingPollBundle\PhilSchedulingPollBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-intl` and `ext-mbstring`, Symfony 8.2.2 or later, Doctrine ORM 3.7 and DBAL
4.5, and the Messenger, Mailer and Scheduler components. The pages need TwigBundle, `twig/intl-extra` for the dates
written in the language of the page, and the recipes of the PHIL UX kit.

## The keys and the page of the links

The links are hashed under keys of the application, 32 bytes or more each, and point to the answer page:

```yaml
# config/packages/phil_scheduling_poll.yaml
phil_scheduling_poll:
    links:
        keys: ['%env(SCHEDULING_POLL_LINK_KEY)%']
        page: 'https://example.org/scheduling-poll/answer'
```

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'   # a key for SCHEDULING_POLL_LINK_KEY
```

Keep the key in a secret of Symfony, never in the repository. To rotate it, put the new key first and keep the old one
after it until every link sent under it has expired; see [Privacy](privacy.md#the-links).

## The tables

The bundle maps its entities for Doctrine — `phil_scheduling_poll`, `phil_scheduling_poll_slot` and
`phil_scheduling_poll_respondent` — and adds the two tables of the links, `phil_access_link_invitation` and
`phil_access_link`, to the schema the ORM generates. A migration writes them all:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the answers of the account `Ann` are never those of `ann`.
`BinaryKeysListener` gives these fields the binary collation when the ORM loads their metadata on MySQL or MariaDB; the
mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_scheduling_poll` | `organizer` |
| `phil_scheduling_poll_respondent` | `account` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.4

Until 0.5, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for large
ones. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** An export made for one of the two accounts before the
migration also held the answers, the name and the address of the other, and an erasure deleted them, which cannot be
undone from the tables.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the accounts with their length, so that `ann`
followed by a space never exports nor erases what is of `ann`. No account is a key of these tables: the migration finds
no duplicate to stop on.

## The routes

```yaml
# config/routes/phil_scheduling_poll.yaml
phil_scheduling_poll:
    resource: '@PhilSchedulingPollBundle/config/routes.php'
    prefix: /scheduling-poll
```

The page of the links, `links.page`, is the address of the route `phil_scheduling_poll_answer` under that prefix.

The people who join a poll from one network are limited, and the limit counts in `cache.app`. In production, the
container does not build when that pool is local to each server, as it is by default: name a shared pool, or say that the
application runs on one server ([configuration](configuration.md#the-limit-of-the-public-page)).

## The schedule and the worker

The deadlines are closed and the names erased by the schedule `phil_scheduling_poll`, and the mails are sent by the
handlers of the bundle's messages. Run a worker for both:

```sh
php bin/console messenger:consume scheduler_phil_scheduling_poll async
```

Route `Phil\SchedulingPollBundle\Application\Message\AnnounceChosenDate` and `SendChosenDate` to an asynchronous
transport, so that a closing does not wait for the mails.

### The state of the schedule

The bundle prepends `stateful: true` and `process_only_last_missed_run: true` to
`scheduler.schedules.phil_scheduling_poll`. The schedule keeps its last run in the pool `cache.scheduler`, built on
`cache.app`, so that a worker that restarts resumes where the last one stopped, and, when the service `lock.factory`
exists, it runs under the lock `scheduler_phil_scheduling_poll`, in one worker at a time. After a stop, each message
missed meanwhile runs once: a run closes the polls past their deadline, up to `closing.batch`, or erases what is past
its delay, and the next run goes on.

The application's own options pass over these ones, for instance:

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_scheduling_poll:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, without a `lock_factory`, drops both the state and the lock. `cache.app` keeps its items on the file
system by default, and `lock.factory` takes the store the application gives the Lock component, such as `LOCK_DSN` in
Symfony's recipe: when the workers of the schedule run on several hosts, give them a pool and a lock store they share,
such as Redis or a database, or each host keeps a state and a lock of its own. A lock only keeps two workers from
sending the same run: a message Messenger delivers again after a failure still reaches the handler a second time.

## The recipes of the kit

The templates draw their parts with the recipes `Table`, `Field`, `Input`, `Select` and `Button` of the PHIL UX
kit, installed by the Symfony UX Toolkit:

```sh
for recipe in table field input select button; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

The bundle names them after the components subdirectory of the Toolkit's configuration; `kit_subdirectory` says it
where the Toolkit is not installed. The Celebration recipe is needed only to fill the `celebration` block, as
[Pages and templates](pages.md#the-celebration) shows.
