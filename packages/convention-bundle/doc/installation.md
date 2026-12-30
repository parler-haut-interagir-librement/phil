# Installation

```sh
composer require phil/convention-bundle
```

Then register the bundle in `config/bundles.php`, after `phil/calendar-bundle`:

```php
Phil\CalendarBundle\PhilCalendarBundle::class => ['all' => true],
Phil\ConventionBundle\PhilConventionBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and Doctrine DBAL 4. Without `phil/calendar-bundle`
registered, turn the publishing off: `phil_convention.calendar: false`. The sign-ups run under locks:
configure `framework.lock` with a store every server shares (`symfony/lock` comes with the bundle), without which the
container does not build; see
[Several people at once](programme.md#several-people-at-once). To sell the seats of paid sessions, register
`phil/commerce-bundle`; see [Paid sessions](programme.md#paid-sessions).

## The tables

The default store keeps the programme in five tables of the DBAL connection `default`: `phil_convention_rooms`,
`phil_convention_slots`, `phil_convention_sessions`, `phil_convention_sign_ups` and `phil_convention_refunds`. When the
ORM is installed, the bundle adds them to the schema it generates for that connection, so the migration comes from the
usual command:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, create them from `ProgrammeTables::configure()`, which adds them to a DBAL `Schema`. On MySQL and
MariaDB, the identifiers and the people's references use the `utf8mb4_bin` collation, so that they compare byte by
byte.
