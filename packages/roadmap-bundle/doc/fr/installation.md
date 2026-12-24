<!-- phil-dev source-sha256=348c8ed0cb2f5d7613d118b28ce4b0bb76e3aa62ae49602b318b2fe05a193176 -->
# Installation

```sh
composer require phil/roadmap-bundle
```

La recette Flex inscrit le bundle et écrit `config/packages/phil_roadmap.yaml` ;
personne ne l'édite tant qu'un membre n'y est pas nommé. Sans Flex, enregistrez le bundle dans
`config/bundles.php`, après phil/ideas-bundle, dont la feuille de route lie les idées :

```php
Phil\IdeasBundle\PhilIdeasBundle::class => ['all' => true],
Phil\RoadmapBundle\PhilRoadmapBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent avec mbstring et l'extension URI, Symfony 8.2 ou plus récent et Doctrine ORM
3.8 ou plus récent. Il installe `phil/ideas-bundle`, `phil/url`, `symfony/clock`, `symfony/config`,
`symfony/dependency-injection` et `symfony/uid`.

## Les tables

Avec le magasin `doctrine` par défaut, le bundle mappe ses entités sur le gestionnaire d'entités nommé par
`entity_manager` (`default`), par attributs, en deux tables :

| Table | Ce qu'elle garde |
|---|---|
| `phil_roadmap_item` | Les éléments : tableau, titre, résumé, colonne, état, compte d'appuis, auteur, version et son adresse, raison |
| `phil_roadmap_link` | Une ligne par idée liée, dont l'idée est la clé, avec son élément, qui l'a liée et quand |

Les instants sont gardés en UTC (`datetime_utc_immutable`) et relus en UTC, quel que soit le fuseau de PHP.

Générez la migration comme pour les entités de l'application :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

## Les comptes

Le compte d'un élément est gardé, pour qu'une colonne se trie en SQL. Avec `listen_to_ideas` activé, par défaut, il
suit les événements de phil/ideas-bundle. Des appuis retirés sans leurs événements — ceux d'un membre effacé, par
exemple — laissent un compte en retard : `RoadmapMaintenance::recount()` relit les comptes d'un tableau, depuis une
planification de l'application ou après un tel effacement.
