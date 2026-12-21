# Installation

```sh
composer require phil/timezone-display-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_timezone_display.yaml` and
`config/routes/phil_timezone_display.yaml`. Without Flex, register the bundle in `config/bundles.php`:

```php
Phil\TimezoneDisplayBundle\PhilTimezoneDisplayBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with the `intl` extension, Symfony 8.2.2 or later, Twig 3.32.1 or later and Doctrine
DBAL 4.6 or later. Its templates are translated: enable `framework.translator`.

## The table

The accounts' zones live in the table `phil_timezone_display_accounts` of the configured Doctrine connection. With
doctrine/orm installed, the bundle adds it to the schema the ORM generates, so that the next migration creates it:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, create it from `TimezoneDisplayTables::configure()`. An application that keeps the zone on its own
user entity names its own store instead, as [Extension points](extension-points.md) shows, and needs no table.

## The route

```yaml
# config/routes/phil_timezone_display.yaml
phil_timezone_display:
    resource: '@PhilTimezoneDisplayBundle/config/routes.php'
    prefix: /time-zone
```

The offer's form posts to it, and needs `framework.csrf_protection`; without it, the container refuses to build unless
`phil_timezone_display.offer` is `false`.

## The account

The account is the Symfony user signed in, named by its user identifier: install symfony/security-bundle with a
firewall over the pages that show times. Without Security, or for a visitor who is not signed in, the server writes in
the event's or the site's zone, the browser rewrites it in its own, and no offer is shown.

## The Stimulus controllers

The controllers `local-time` and `browser-time-zone` come with phil/timezone-display, in its `assets/` folder. With
Symfony UX's StimulusBundle and AssetMapper or Webpack Encore, add the package to `assets/controllers.json`:

```json
{
    "controllers": {
        "@phil/timezone-display": {
            "local-time": { "enabled": true, "fetch": "eager" },
            "browser-time-zone": { "enabled": true, "fetch": "eager" }
        }
    }
}
```

Without JavaScript, the server's time stays and the offer stays hidden.
