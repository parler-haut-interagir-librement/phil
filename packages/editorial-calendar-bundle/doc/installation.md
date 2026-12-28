# Installation

```sh
composer require phil/editorial-calendar-bundle
```

With Symfony Flex, the recipe registers the bundle, writes `config/packages/phil_editorial_calendar.yaml`, its options
commented, and imports the routes under `/admin/calendar` in `config/routes/phil_editorial_calendar.yaml`. The tables,
the rights and the access rule of the iCalendar stream, below, stay yours to write. The recipe lives in the recipes
repository of PHIL, read once the application lists that repository in `extra.symfony.endpoint`. Without it, register the
bundle in `config/bundles.php`:

```php
Phil\EditorialCalendarBundle\PhilEditorialCalendarBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-mbstring` and `ext-sodium`, Symfony 8.2 or later and
Doctrine ORM 3.8 or later.

## The tables

The entities are mapped when DoctrineBundle is registered. Write the migration, read it, then run it:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

It creates `phil_editorial_item`, `phil_editorial_batch` and `phil_editorial_feed_token`.

### Collation of the keys

On MySQL and MariaDB, whose default collations fold case and accents, the content, the author and the section of an
item, and the person of a secret address, take `utf8mb4_bin`, set on the mapping by `BinaryKeysListener`: the items of
`ann` are never those of `Ann`. The listener stays with `enabled: false`, where the tables stay mapped. PostgreSQL and
SQLite compare these identifiers byte by byte already.

## The pages

```yaml
# config/routes/phil_editorial_calendar.yaml
phil_editorial_calendar:
    resource: '@PhilEditorialCalendarBundle/config/routes.php'
    prefix: /admin/calendar
```

| Route | Page |
|---|---|
| `phil_editorial_calendar` | The calendar, by day, week or month. |
| `phil_editorial_move` | Moves an item to another day. |
| `phil_editorial_unplaced` | The items without a date. |
| `phil_editorial_item_new` | The form of a new item. |
| `phil_editorial_item` | An item. |
| `phil_editorial_batches` | The batches still to publish. |
| `phil_editorial_batch` | A batch. |
| `phil_editorial_feed` | The secret address of the account signed in. |
| `phil_editorial_feed_file` | The iCalendar stream of a secret address. |

The pages need Twig, the translator, the CSRF tokens of the framework and `twig/intl-extra`:

```sh
composer require symfony/asset symfony/twig-bundle symfony/translation symfony/security-bundle symfony/ux-twig-component twig/extra-bundle twig/intl-extra
```

They extend the layout of `phil/ux-kit-bundle`, unless `layout` names yours. That layout calls the recipe `SkipLink` of
the kit, which the Symfony UX Toolkit copies into the application:

```sh
php bin/console ux:install skip-link --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

A layout of yours needs neither the recipe nor `symfony/ux-twig-component`.

Without these packages, the routes are there and their pages fail; the iCalendar stream needs none of it. A calendar
application signs in nowhere: leave the path `/feed/{secret}.ics` out of the firewall's access control, the secret being
its key. When a rule covers the prefix, open the stream, and nothing else, above that rule:

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: '^/admin/calendar/feed/[0-9a-f]{64}\.ics$', roles: PUBLIC_ACCESS }
        - { path: ^/admin, roles: ROLE_ADMIN }
```

## The stylesheet and the dragging

`symfony/asset-mapper` serves the stylesheet, which the default layout loads with `symfony/asset`. It draws the days in
a grid and changes no font. Add it to a layout of yours:

```twig
<link rel="stylesheet" href="{{ asset('phil-editorial-calendar/editorial-calendar.css') }}">
```

With `symfony/stimulus-bundle`, enable the controller in `assets/controllers.json`, to move an item by dragging it:

```json
{
    "controllers": {
        "@phil/editorial-calendar-bundle": {
            "editorial-calendar": { "enabled": true, "fetch": "lazy" }
        }
    }
}
```

## The command

Once a [publisher](publishing.md) is configured, publish what is due, for instance every minute:

```sh
* * * * * php /srv/app/bin/console phil:editorial-calendar:publish
```
