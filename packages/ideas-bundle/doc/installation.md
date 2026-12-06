# Installation

```sh
composer require phil/ideas-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\IdeasBundle\PhilIdeasBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with mbstring, Symfony 8.2 or later and Doctrine ORM 3.8 or later. It installs
`phil/ranking`, `symfony/clock`, `symfony/config`, `symfony/dependency-injection` and `symfony/uid`.

## Optional packages

| Package | What it brings | Configuration |
|---|---|---|
| `phil/poll-bundle` | The consultations: a choice among ideas by a poll | `consultations.enabled: true` |
| `symfony/console` | The command `phil:ideas:maintain` | none: installed is enough |

Consultations turned on without phil/poll-bundle, and without a service of the application under
`consultations.service`, fail the container build with the `composer require` line to run.

## The tables

With the default `doctrine` store, the bundle maps its entities on the entity manager named by `entity_manager`
(`default`), from attributes, in four tables:

| Table | What it holds |
|---|---|
| `phil_ideas_idea` | The ideas: board, author, title, text, status, count of supports, response, threshold, merge target, Hot key |
| `phil_ideas_support` | One row per member and supported idea, with its board and whether it counts against the budget |
| `phil_ideas_update` | The history of each idea: changes of status with their reason, and responses |
| `phil_ideas_consultation` | The consultations: board, poll, question, ideas, kind of ballot, closing, result |

Generate the migration as for the application's own entities:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Every instant is mapped as `datetime_utc_immutable`, and the queries that compare instants pass the same type: a web
server, a console command and a Messenger worker running in different time zones read the same instant. The SQL type is
the one of `datetime_immutable`. An instant read back is in UTC; display it in the reader's time zone, as Twig's `date`
filter does.

## The maintenance

The Hot key of an idea is stored, so that a board sorts in SQL; it decays with time, and the maintenance computes it
again until it settles. The consultations with a closing instant close when the maintenance runs after it. Run it every
few minutes, from a cron line or a schedule of the application:

```sh
bin/console phil:ideas:maintain
```

It refreshes 500 keys per run by default, at most 1,000 with `--limit`, and closes up to 100 consultations;
`--keys` and `--consultations` run one part only.
