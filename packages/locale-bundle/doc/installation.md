# Installation

```sh
composer require phil/locale-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_locale.yaml` and `config/routes/phil_locale.yaml`.
Without Flex, register the bundle in `config/bundles.php`:

```php
Phil\LocaleBundle\PhilLocaleBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-intl` and `ext-mbstring`, and Symfony 8.2.2 or later. Its switcher is
translated: enable `framework.translator`.

## The locales

Name the locales the site is translated into, the default one first; [Configuration](configuration.md) shows the rest:

```yaml
# config/packages/phil_locale.yaml
phil_locale:
    locales: [fr, en]
```

When `framework.enabled_locales` is set, it must hold them all: the container refuses to build otherwise, since Symfony
would drop the translations of the one left out.

## The route

```yaml
# config/routes/phil_locale.yaml
phil_locale:
    resource: '@PhilLocaleBundle/config/routes.php'
    prefix: /locale
```

The switcher posts a choice to it. Keep it outside a prefix that holds `_locale`, and open to visitors who are not signed
in. A site whose every page has an address per language, and that uses `phil_locale_switcher()` without `remember`, does
not need it.

## The table

With Doctrine ORM, the languages the accounts chose live in the table `phil_locale_account`, which the next migration
creates:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

The account is the Symfony user signed in, named by its user identifier; it takes symfony/security-bundle. An application
that keeps the language on its own user entity sets `account_table: false` and implements a port, as
[Extension points](extension-points.md) shows. Without either, a choice is kept in the browser alone.
