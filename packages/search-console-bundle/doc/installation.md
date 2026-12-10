# Installation

```sh
composer require phil/search-console-bundle
```

Symfony Flex registers the bundle and copies `config/packages/phil_search_console.yaml`, its example property
commented. Without Flex, register it in `config/bundles.php`:

```php
Phil\SearchConsoleBundle\PhilSearchConsoleBundle::class => ['all' => true],
```

The package requires PHP 8.5 or later, Symfony 8.2 or later, and Doctrine DBAL 4.

## The tables

With the default store, `doctrine`, the figures live in two tables of the connection `default`, or of the one
`connection` names: `phil_search_console_days` and `phil_search_console_rows`. When the ORM is installed, the bundle
adds them to the schema it generates for that connection, so that `doctrine:migrations:diff` writes the migration that
creates them. Without the ORM, create them from `FigureTables::configure()`.

## What else to install

| Package | For |
|---|---|
| `symfony/messenger` and `symfony/scheduler` | The daily copy in a worker, in the schedule `phil_search_console` |
| `symfony/console` | `phil:search-console:copy` |
| `phil/reporting-bundle` | The metrics and the series of each property on its dashboards |
| `doctrine/orm` | The tables added to the schema the ORM generates, and to its migrations |

## Giving access to a property

A service account reads a property once the site owner adds its address — `name@project.iam.gserviceaccount.com` — as
a user of the property in Search Console, with the "Restricted" permission: the bundle only reads. Create the account
and its JSON key in Google Cloud, with the Search Console API enabled, and give the key to the application as a secret
or a file outside the repository.
