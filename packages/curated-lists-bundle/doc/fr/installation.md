<!-- phil-dev source-sha256=f26eb02b2012bd14a3d2499ef785d22c8e0545098fef158df32d3428bdc7de92 -->
# Installation

```sh
composer require phil/curated-lists-bundle
```

Inscrivez ensuite le bundle dans `config/bundles.php` :

```php
Phil\CuratedListsBundle\PhilCuratedListsBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine DBAL 4.6 ou plus récent.

## Les tables

Le magasin Doctrine garde les listes dans quatre tables de la connexion configurée, nommées d'après `table`
(`phil_curated_list` par défaut) : les listes, leurs collaborateurs (`_collaborator`), leurs entrées avec une clé
unique par liste et élément (`_entry`), et une ligne par propriétaire (`_owner`). La librairie tient ses bornes — 200
listes par membre, 1 000 entrées et 20 collaborateurs par liste — sous verrou de la ligne de la liste ou du
propriétaire, et ne met jamais un élément deux fois dans une liste.

Avec `doctrine/orm`, les tables s'ajoutent au schéma que génère l'ORM, et une migration les crée :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, `DbalCuratedListsStore::configureSchema()` les ajoute au schéma que bâtit une migration.

## Un contenu supprimé

Quand l'application supprime un contenu, `CuratedLists::forgetItem()` le retire de toutes les listes.
