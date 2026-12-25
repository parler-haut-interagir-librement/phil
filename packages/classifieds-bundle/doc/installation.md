# Installation

```sh
composer require phil/classifieds-bundle
```

The bundle needs PHP 8.5 or later with `ext-fileinfo`, `ext-intl` and `ext-mbstring`, Symfony 8.2 or later, and Doctrine
ORM. `phil/media-bundle`, which keeps the photos, is installed with it.

## The Flex recipe

The recipe registers the bundle and writes `config/packages/phil_classifieds.yaml`, with `enabled: false`: the container
does not build before the application gives [two services](#two-services-of-the-application). Remove that line once they
are there.

## The bundles

Without Flex, register them:

```php
// config/bundles.php
Phil\MediaBundle\PhilMediaBundle::class => ['all' => true],
Phil\ClassifiedsBundle\PhilClassifiedsBundle::class => ['all' => true],
```

Follow the installation of `phil/media-bundle` for its routes, its storage and its own tables. Translations need the
translator of the framework, enabled.

## Two services of the application

The bundle knows neither who blocked whom nor the age of a member. Alias the two contracts of `phil/listings` to services
of the application:

```php
// config/services.php
use App\Community\Ages;
use App\Community\Blocks;
use Phil\Listings\Contract\BlockList;
use Phil\Listings\Contract\MemberAges;

$services->alias(BlockList::class, Blocks::class);
$services->alias(MemberAges::class, Ages::class);
```

An age the application does not know is `null`: an ad with a minimum age then refuses the member.

## The tables

The bundle maps two entities, in the tables `phil_classifieds_ad` and `phil_classifieds_response`. Create them with a
migration:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

On MySQL and MariaDB, the identifiers and keys take the collation `utf8mb4_bin`, so that they compare byte for byte.

## Scheduled commands

```sh
bin/console phil:classifieds:sweep    # every hour
bin/console phil:classifieds:purge    # every night
```

The first marks the ads past their expiry and sends the event that reminds an author before it. The second deletes the
ads that ended, or were never submitted, once `retention_days` have passed. Each takes `--limit`, 100 ads by default and
1,000 at most: a site with more to do in one run raises it, or runs the command more often.
