# Installation

```sh
composer require phil/speakers-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_speakers.yaml` for an application on one server and
`config/routes/phil_speakers.yaml`, and adds the two keys to fill in to `.env`. Without Flex, write them yourself, and
register the bundle in `config/bundles.php`, with those whose services it reads:

```php
Phil\ProfilesBundle\PhilProfilesBundle::class => ['all' => true],
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
Phil\SpeakersBundle\PhilSpeakersBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-mbstring` and `ext-zip`, Symfony 8.2 or later and Doctrine ORM 3.8 or
later.

## The tables

The entities are mapped when DoctrineBundle is registered. Write the migration, read it, then run it:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

It creates ten tables under `phil_speakers_`, and with `links.keys` the two tables of `phil/access-links`, which
other packages may share. On MySQL and MariaDB, the identifiers and the keys take the collation `utf8mb4_bin`: two that
differ by their case or an accent are two.

## The pages

```yaml
# config/routes/phil_speakers.yaml
phil_speakers:
    resource: '@PhilSpeakersBundle/config/routes.php'
    prefix: /speakers
```

| Route | Page |
|---|---|
| `phil_speakers_space` | The space of a speaker, `/speakers/space`: the value of `links.page`. |
| `phil_speakers_link` | Where a speaker has a lost link sent again, `/speakers/link`. |
| `phil_speakers_space_slides` | A file of slides, for a speaker of the talk. |
| `phil_speakers_slides` | A file of slides shown to everyone. |
| `phil_speakers_feedback` | The feedback form of a talk. |
| `phil_speakers_page` | The public page of a speaker. |

The routes need the services they name: without `links.keys` or `feedback.key`, or without the packages below, the route
is there and its page fails. Import only the routes you use, or write your own.

The pages are drawn with the recipes of `phil/ux-kit-bundle`. They need Twig and its components, the translator, the
assets, and `twig/intl-extra`, which writes the dates:

```sh
composer require symfony/twig-bundle symfony/ux-twig-component symfony/translation symfony/asset twig/extra-bundle twig/intl-extra
```

Their layout links the stylesheet of phil-ux, which you install as the
[guide of the kit](https://github.com/parler-haut-interagir-librement/ux-kit-bundle/blob/main/doc/installation.md) says,
or is the template you name in `layout`.

Turn on the CSRF protection of the framework, with `symfony/security-csrf`: without it, the forms carry no token.

PHP drops, without an error, the fields of a form past `max_input_vars`, 1,000 by default. Each form ends with a field
that says it is whole: one cut short is refused, and nothing of it is saved.

The links and the messages are mailed with `symfony/mailer` and `symfony/messenger`; the page of the lost links needs
both.

The public forms are limited, with a cache pool every server shares: in production, see
[the limits](configuration.md#the-limits-of-the-public-forms) before the first deployment.
