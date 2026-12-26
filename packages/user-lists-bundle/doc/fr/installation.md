<!-- phil-dev source-sha256=bda446a6db84d88ac2996d090f248a19a65be06251aa2ed498ea2d4ab86ae11e -->
# Installation

```sh
composer require phil/user-lists-bundle
```

Inscrivez ensuite le bundle dans `config/bundles.php` :

```php
Phil\UserListsBundle\PhilUserListsBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine DBAL 4.6 ou plus récent.

## Les tables

Le magasin Doctrine garde les listes dans trois tables de la connexion configurée, nommées d'après `table`
(`phil_user_list` par défaut) : les listes, leurs membres avec leur place (`_member`), et une ligne par propriétaire
(`_owner`) qui met à la file les listes qu'un propriétaire crée. La librairie tient ses bornes — 100 listes par membre,
5 000 membres par liste — sous verrou de cette ligne ou de celle de la liste, pour que deux requêtes à la fois ne les
dépassent jamais.

Avec `doctrine/orm`, les tables s'ajoutent au schéma que génère l'ORM, et une migration les crée :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, `DbalUserListsStore::configureSchema()` les ajoute au schéma que bâtit une migration.

## Les règles d'ajout

Tant que l'application ne règle pas `membership.rules`, personne qui bloque le propriétaire ou que le propriétaire
bloque n'entre dans une liste, dès que phil/user-blocks-bundle est installé. Nommée telle quelle, la règle
`not_blocked` arrête la construction du conteneur sans ce bundle, en disant lequel installer : une règle que personne
ne lit laisserait n'importe qui entrer dans toutes les listes. `rules: []` laisse entrer n'importe qui. La règle
`followed`, et une règle de l'application, sont dans les [points d'extension](extension-points.md).

Les règles sont lues quand un membre entre dans une liste : un membre bloqué plus tard reste dans celles où il est.
