<!-- phil-dev source-sha256=5f45233d2eb09a6929872f3ed00781797962c04cdc35df56cb24b2b605c48d0e -->
# Installation

```sh
composer require phil/classifieds-bundle
```

Le bundle a besoin de PHP 8.5 ou d'une version plus récente avec `ext-fileinfo`, `ext-intl` et `ext-mbstring`, de
Symfony 8.2 ou d'une version plus récente, et de Doctrine ORM. `phil/media-bundle`, qui garde les photos, s'installe avec
lui.

## La recette Flex

La recette inscrit le bundle et écrit `config/packages/phil_classifieds.yaml`, avec `enabled: false` : le conteneur ne se
construit pas avant que l'application donne [deux services](#deux-services-de-lapplication). Retirez cette ligne une fois
qu'ils y sont.

## Les bundles

Sans Flex, inscrivez-les :

```php
// config/bundles.php
Phil\MediaBundle\PhilMediaBundle::class => ['all' => true],
Phil\ClassifiedsBundle\PhilClassifiedsBundle::class => ['all' => true],
```

Suivez l'installation de `phil/media-bundle` pour ses routes, son stockage et ses propres tables. Les traductions ont
besoin du traducteur du framework, activé.

## Deux services de l'application

Le bundle ne sait ni qui a bloqué qui, ni l'âge d'un membre. Donnez les deux contrats de `phil/listings` en alias de
services de l'application :

```php
// config/services.php
use App\Community\Ages;
use App\Community\Blocks;
use Phil\Listings\Contract\BlockList;
use Phil\Listings\Contract\MemberAges;

$services->alias(BlockList::class, Blocks::class);
$services->alias(MemberAges::class, Ages::class);
```

Un âge que l'application ne connaît pas est `null` : une annonce qui a un âge minimum refuse alors le membre.

## Les tables

Le bundle mappe deux entités, dans les tables `phil_classifieds_ad` et `phil_classifieds_response`. Créez-les par une
migration :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sur MySQL et MariaDB, les identifiants et les clés prennent la collation `utf8mb4_bin`, pour se comparer octet par octet.

## Les commandes planifiées

```sh
bin/console phil:classifieds:sweep    # every hour
bin/console phil:classifieds:purge    # every night
```

La première marque les annonces qui ont dépassé leur expiration et envoie l'événement qui permet de la rappeler à
l'auteur. La seconde supprime les annonces terminées, ou jamais soumises, une fois passés les `retention_days`. Chacune
prend `--limit`, 100 annonces par défaut et 1 000 au plus : un site qui en a plus à traiter l'augmente, ou lance la
commande plus souvent.
