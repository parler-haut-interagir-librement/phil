# Installation

## Requirements

PHP 8.5 or later, Symfony 8.2 or later, DoctrineBundle with the ORM, and `phil/reservation-bundle` 0.3 or later with its
resources already created. The pages also need:

```sh
composer require phil/availability-bundle symfony/security-bundle symfony/security-csrf symfony/twig-bundle symfony/ux-twig-component
```

With Flex, the recipe registers the bundle, writes its configuration and imports its routes. Without it:

```php
// config/bundles.php
return [
    Phil\AvailabilityBundle\PhilAvailabilityBundle::class => ['all' => true],
];
```

The pages draw with recipes of `phil/ux-kit-bundle`: `error-summary`, `skip-link` and `table`. Its documentation says how to
copy them into the application.

## The tables

Four tables join the schema of the ORM: the absences, the special dates, the settings of the resources and the state of the
feeds.

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

A resource removed takes its absences and its special dates with it. The tables are tested on MySQL, MariaDB,
PostgreSQL and SQLite.

## The pages

```yaml
# config/routes/phil_availability.yaml
phil_availability:
    resource: '@PhilAvailabilityBundle/config/routes.php'
    prefix: /absences
```

None is public. A manager has the role `ROLE_AVAILABILITY_MANAGER`, or the one the configuration names, and changes the
absences of every resource. Then, on the page of each resource, the manager writes the identifier of the account of the
person it is: that person records their own absences. It is the user identifier of the security token.

## The holidays

```sh
composer require phil/calendar-import
```

Put the address of the feed in an environment variable: that of a private calendar is a secret. No page writes it nor shows
it.

```yaml
phil_availability:
    holidays:
        feeds:
            quebec: { label: 'Québec', address: '%env(HOLIDAYS_QUEBEC)%' }
```

**A resource follows no calendar until its page says so**, and a feed never read closes nothing: the page of the holidays
says it in bold.

## The scheduled tasks

With Symfony Scheduler and Messenger:

```sh
bin/console messenger:consume scheduler_phil_availability
```

Without them, two cron jobs. Run the first every 15 minutes, since it reads only the feeds that are due, and the second once
a day:

```sh
bin/console phil:availability:refresh-holidays
bin/console phil:availability:purge
```

**Without one of the two, no holiday is read and no absence is ever deleted.**
