# Installation

```sh
composer require phil/elections-bundle
```

The Flex recipe registers the bundle, after phil/poll-bundle, installed before it, and writes
`config/packages/phil_elections.yaml`, its managers and scrutineers commented. Without Flex, register the bundle in
`config/bundles.php`, after phil/poll-bundle, whose polls hold the ballots:

```php
Phil\PollBundle\PhilPollBundle::class => ['all' => true],
Phil\ElectionsBundle\PhilElectionsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with mbstring, Symfony 8.2 or later and Doctrine DBAL 4.6 or later. It installs
`phil/poll-bundle`, `phil/poll`, `phil/resource`, `symfony/clock`, `symfony/config`, `symfony/console`,
`symfony/dependency-injection` and `symfony/uid`; phil/poll-bundle needs sodium for the receipts of anonymous ballots.
Doctrine ORM is suggested: with it, the bundle adds its tables to the schema the ORM generates.

## The tables

With the default `doctrine` store, the bundle reads and writes three tables on the DBAL connection named by `connection`
(`default`), their instants in `datetime_utc_immutable` columns:

| Table | What it holds |
|---|---|
| `phil_elections_elections` | The elections: scope, title, description, seats, questions, anonymity, phase, schedule with its primary and its finalists, the instant the next phase begins, polls of the primary and of the ballot, whether the primary was skipped, elected candidacies, reason of a cancellation, author, revision |
| `phil_elections_candidacies` | The candidacies: election, member — unique together —, name, statement, answers, state, reason of a disqualification |
| `phil_elections_decisions` | The journals: election, revision and line — the key —, kind, role, member, candidacy, public reason, instant |

The ballots are kept by phil/poll-bundle, in its own tables. With Doctrine ORM installed, generate the migration as for
the application's own entities:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

On MySQL and MariaDB, the keys and identifiers are stored with the `utf8mb4_bin` collation, so that they compare byte
by byte.

## Running the schedule

An election moves from one phase to the next when `ElectionCycle::run()` or `ElectionCycle::advance()` finds its date
passed. Run the command `phil:elections:advance` every minute or few, which calls `run()`: it moves at most 50
elections by default (`--limit`, 1 to 200), the most overdue first, leaves an election another worker moves at the same
time to it, and writes how many it moved. With Symfony Scheduler:

```php
RecurringMessage::every('1 minute', new RunCommandMessage('phil:elections:advance'))
```

or a cron line, `* * * * * bin/console phil:elections:advance`. Two runs at once move each election once, so no lock
is needed. Between two runs, an election stays in its phase: a primary or a ballot still closes on time, since its poll
closes by itself, but the next phase opens at the next run.
