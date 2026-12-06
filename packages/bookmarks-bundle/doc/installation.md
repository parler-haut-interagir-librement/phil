# Installation

```sh
composer require phil/bookmarks-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\BookmarksBundle\PhilBookmarksBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with the sodium extension, Symfony 8.2 or later and Doctrine ORM 3.8 or later.

## The tables

With DoctrineBundle, the bundle adds the mapping of its entities, by attributes, to the default entity manager. Two
tables hold the bookmarks: `phil_bookmark` and `phil_bookmark_list`. Create them with a migration:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Every instant is mapped as `datetime_utc_immutable`, and the queries that compare instants pass the same type: a web
server, a console command and a Messenger worker running in different time zones read the same instant. The SQL type is
the one of `datetime_immutable`. An instant read back is in UTC; display it in the reader's time zone, as Twig's `date`
filter does.

## The reminders

The reminders are sent by a command, which needs symfony/console:

```sh
composer require symfony/console
```

Run it every few minutes, from a cron line or a schedule of the application, one at a time, as
[Reminders and privacy](reminders-and-privacy.md) explains.
