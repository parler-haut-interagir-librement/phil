<!-- phil-dev source-sha256=ad52f08d958a10969dfd2b8a46dcbae18f32ec1ac5e3e2897b2128bdb33d0af8 -->
# Installation

```sh
composer require phil/user-blocks-bundle
```

La recette Flex inscrit le bundle et écrit `config/packages/phil_user_blocks.yaml`, avec la purge des mesures finies
chaque jour à 4 h UTC. Sans Flex, inscrivez le bundle dans `config/bundles.php` :

```php
Phil\UserBlocksBundle\PhilUserBlocksBundle::class => ['all' => true],
```

## Prérequis

PHP 8.5 ou plus récent avec mbstring, Symfony 8.2 ou plus récent et Doctrine DBAL 4.6 ou plus récent, avec phil/user-blocks. Chaque
paquet facultatif ajoute une partie quand il est installé :

| Paquet | Ajoute |
|---|---|
| doctrine/orm | Les deux tables dans le schéma que génère l'ORM, pour que `doctrine:migrations:diff` les écrive |
| symfony/messenger | Le gestionnaire de `PurgeExpiredRestrictions` |
| symfony/scheduler | L'horaire `phil_user_blocks`, quand `purge.schedule` est en marche |
| symfony/console | La commande `phil:user-blocks:purge` |
| phil/privacy-bundle | L'export et l'effacement des mesures et des filtres d'un membre |

## Les tables

Le magasin `doctrine` lit et écrit `phil_user_blocks_restriction` et `phil_user_blocks_filter` sur la connexion
`default`. Avec doctrine/orm, générez la migration puis exécutez-la :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

[Stockage](storage.md) décrit les colonnes, les index et la façon de créer les tables sans l'ORM.

## La purge

Avec la configuration de la recette, faites tourner le transport du planificateur dans un worker :

```sh
php bin/console messenger:consume scheduler_phil_user_blocks
```

Sans le planificateur de Symfony, lancez `php bin/console phil:user-blocks:purge` depuis cron ([Purge](purge.md)).
