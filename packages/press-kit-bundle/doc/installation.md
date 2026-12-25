# Installation

```sh
composer require phil/press-kit-bundle
```

With Symfony Flex, the recipe registers the bundle, writes `config/packages/phil_press_kit.yaml` and imports the
public pages under `/press`. Without it, register the bundle in `config/bundles.php`:

```php
Phil\PressKitBundle\PhilPressKitBundle::class => ['all' => true],
```

and import the routes, at the prefix of your choice:

```yaml
# config/routes/phil_press_kit.yaml
phil_press_kit:
    resource: '@PhilPressKitBundle/config/routes.php'
    prefix: /press
```

The package needs PHP 8.5 or later with the `zip` and `mbstring` extensions, Symfony 8.2 or later, Doctrine DBAL 4.6,
Twig 3 and `phil/media-bundle`, whose media are the logos, photos and portraits of the kits.

An application also has DoctrineBundle, for the connection of the `doctrine` store, TwigBundle, for the pages, and
`symfony/translation`, for their texts. The bundle does not install them:

```sh
composer require doctrine/doctrine-bundle symfony/twig-bundle symfony/translation
```

## The table

The kits are kept in one table, `phil_press_kit_kit` by default. With Doctrine ORM installed, the bundle adds it to
the schema the ORM generates: `doctrine:migrations:diff` writes the migration that creates it. Without the ORM, create
it from `PressKitTables::configure()`.

| Column | Type | What it holds |
|---|---|---|
| `kit_key` | string of 64, primary key | The key of the kit, compared byte by byte |
| `published` | boolean | Whether the kit is shown |
| `document` | text | The whole kit in JSON, read back through `PressKit::fromArray()` |
