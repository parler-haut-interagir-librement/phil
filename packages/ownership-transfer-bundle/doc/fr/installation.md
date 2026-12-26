<!-- phil-dev source-sha256=106007c611eb6feae55962d1032fb10be1a1df4bae6b5551e98b2445e5522c55 -->
# Installation

```sh
composer require phil/ownership-transfer-bundle
```

La recette Flex inscrit le bundle, écrit `config/packages/phil_ownership_transfer.yaml` et
`config/routes/phil_ownership_transfer.yaml`. Sans Flex, inscrivez le bundle dans `config/bundles.php` :

```php
Phil\OwnershipTransferBundle\PhilOwnershipTransferBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent, Symfony 8.2.2 ou plus récent, Twig 3.32.1 ou plus récent et Doctrine DBAL 4.6
ou plus récent.

## Le registre des propriétaires

La bibliothèque ne garde jamais la propriété elle-même : l'application dit qui possède une ressource et la déplace une
fois un transfert accepté ou imposé, par un service qui implémente `Phil\OwnershipTransfer\Contract\OwnerRegistryInterface`.
Nommez-le dans `phil_ownership_transfer.owners`, ou faites de l'interface un alias vers lui ; sans l'un ni l'autre, le
conteneur refuse de se construire et le dit.

`transfer()` est appelé une fois par transfert, avant que la bibliothèque l'enregistre : s'il lance une exception, rien
n'est enregistré. Il fait du destinataire le propriétaire et laisse à l'ancien propriétaire le rôle donné, comme
`editor` ou `viewer`, ou aucun.

Écrivez le propriétaire sur la connexion DBAL que nomme `phil_ownership_transfer.connection`, `default` sauf si vous la
changez, ou par le gestionnaire d'entités qui l'emploie, avec un `flush()` avant la fin de `transfer()`. Le bundle
ouvre une transaction de cette connexion autour de `transfer()` et de l'enregistrement du transfert : les deux ont lieu
ou aucun, et les événements partent une fois la transaction validée. Un registre sur une autre connexion, ou
`store: memory`, n'a pas cette garantie.

## La table

Les transferts vivent dans la table `phil_ownership_transfers` de la connexion Doctrine configurée. Avec doctrine/orm
installé, le bundle l'ajoute au schéma que génère l'ORM, pour que la prochaine migration la crée :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, créez-la depuis `OwnershipTransferTables::configure()` ; [Stockage](storage.md) décrit ses colonnes.

## Les routes

```yaml
# config/routes/phil_ownership_transfer.yaml
phil_ownership_transfer:
    resource: '@PhilOwnershipTransferBundle/config/routes.php'
    prefix: /transfers
```

Les pages demandent symfony/security-bundle avec un pare-feu, et `framework.csrf_protection`. Le mode sudo envoie un
membre au point d'entrée de réauthentification du pare-feu, que fournissent `form_login` et les authentificateurs de
phil/identity-provider-bundle ; [Pages](pages.md) l'explique.

## L'expiration

Une offre expirée ne reçoit jamais de réponse, que l'expiration ait tourné ou non. Pour envoyer `TransferExpired` à
temps, activez l'horaire et consommez-le :

```sh
bin/console messenger:consume scheduler_phil_ownership_transfer
```

Ou lancez `bin/console phil:ownership-transfer:expire` depuis une tâche cron.
