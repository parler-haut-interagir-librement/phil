# Installation

```sh
composer require phil/speakers-bundle
```

Then register the bundle in `config/bundles.php`:

```php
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
other packages may share.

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
| `phil_speakers_space_slides` | A file of slides, for a speaker of the talk. |
| `phil_speakers_slides` | A file of slides shown to everyone. |
| `phil_speakers_feedback` | The feedback form of a talk. |
| `phil_speakers_page` | The public page of a speaker. |

The routes need the services they name: without `links.keys` or `feedback.key`, the route is there and its page fails.
Import only the routes you use, or write your own.

The pages need `symfony/twig-bundle`, `symfony/translation`, `twig/extra-bundle` and `twig/intl-extra`, which writes
the dates:

```sh
composer require symfony/twig-bundle symfony/translation twig/extra-bundle twig/intl-extra
```

The links and the messages are mailed with `symfony/mailer` and `symfony/messenger`.
