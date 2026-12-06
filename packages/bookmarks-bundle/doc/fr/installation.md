<!-- phil-dev source-sha256=a5195a7a3d360d8a28fa2ea3f06a396e01ff076f7ef8314cdaac720f93ab296c -->
# Installation

```sh
composer require phil/bookmarks-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\BookmarksBundle\PhilBookmarksBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente avec l'extension sodium, Symfony 8.2 ou une version plus récente
et Doctrine ORM 3.8 ou une version plus récente.

## Les tables

Avec DoctrineBundle, le bundle ajoute le mapping de ses entités, par attributs, au gestionnaire d'entités par défaut.
Deux tables portent les signets : `phil_bookmark` et `phil_bookmark_list`. Créez-les par une migration :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Chaque instant est associé au type `datetime_utc_immutable`, et les requêtes qui comparent des instants passent le même
type : un serveur web, une commande console et un worker Messenger dans des fuseaux différents lisent le même instant.
Le type SQL est celui de `datetime_immutable`. Un instant relu est en UTC ; affichez-le dans le fuseau du lecteur, comme
le fait le filtre `date` de Twig.

## Les rappels

Les rappels sont envoyés par une commande, qui demande symfony/console :

```sh
composer require symfony/console
```

Lancez-la toutes les quelques minutes, par une ligne cron ou une planification de l'application, une à la fois, comme
l'explique [Rappels et vie privée](reminders-and-privacy.md).
