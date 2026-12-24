# Installation

```sh
composer require phil/survey-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\SurveyBundle\PhilSurveyBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later and Symfony 8.2.2 or later.

## The tables

With the Doctrine ORM, the bundle adds its tables to the schema the ORM generates, so `doctrine:migrations:diff`
writes their migration. Without it, `Infrastructure\Doctrine\SurveyTables::configure()` adds them to a DBAL `Schema`.
The tables are prefixed `phil_survey_`, on the connection `phil_survey.connection`.

## The pages

Turn on Symfony's CSRF protection, which the forms need, and import the routes:

```yaml
# config/packages/framework.yaml
framework:
    csrf_protection: true
```

```yaml
# config/routes/phil_survey.yaml
phil_survey:
    resource: '@PhilSurveyBundle/config/routes.php'
    prefix: /survey
```

The responses to the public form are limited, and the limit counts in `cache.app`. In production, the container does not
build when that pool is local to each server, as it is by default: name a shared pool, or say that the application runs
on one server ([configuration](configuration.md#the-limit-of-the-public-form)).

The templates use the `html_attr` function of `twig/html-extra`: install `twig/extra-bundle` to register it. With
AssetMapper and Symfony UX, the `progress` Stimulus controller of `assets/` is registered by Symfony Flex; the
pages work without it.

## The purge

The schedule `phil_survey` needs `symfony/scheduler` and `symfony/messenger`, and runs with
`bin/console messenger:consume scheduler_phil_survey`; with `symfony/lock`, it runs in one worker at a time.

### The state of the schedule

The bundle prepends `stateful: true` and `process_only_last_missed_run: true` to `scheduler.schedules.phil_survey`. The
schedule keeps its last run in the pool `cache.scheduler`, built on `cache.app`, so that a worker that restarts resumes
where the last one stopped, and, when the service `lock.factory` exists, it runs under the lock `scheduler_phil_survey`,
in one worker at a time. After a stop, the purges missed meanwhile make one: a purge removes every response past its
retention when it runs, and a second one would find nothing more to remove.

The application's own options pass over these ones, for instance:

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_survey:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, without a `lock_factory`, drops both the state and the lock. `cache.app` keeps its items on the file
system by default, and `lock.factory` takes the store the application gives the Lock component, such as `LOCK_DSN` in
Symfony's recipe: when the workers of the schedule run on several hosts, give them a pool and a lock store they share,
such as Redis or a database, or each host keeps a state and a lock of its own. A lock only keeps two workers from
sending the same run: a message Messenger delivers again after a failure still reaches the handler a second time.
