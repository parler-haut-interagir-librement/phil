<!-- phil-dev source-sha256=f1df67a082146ef556d6537dfb93631ea074919a817b107c4c9442c4177f7cc3 -->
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

### Collation des clés

Sur MySQL et MariaDB, dont les collations par défaut ignorent la casse et les accents, le tableau, qui a planifié un
élément et qui a lié une idée prennent `utf8mb4_bin`, que `BinaryKeysListener` pose sur le mappage : le tableau
`product` n'est pas le tableau `Product`, et ce qu'`Ann` a planifié n'est jamais à `ann`. L'écouteur reste avec
`enabled: false` et `store: memory`, où les tables restent mappées. PostgreSQL et SQLite comparent déjà ces identifiants
octet par octet. `utf8mb4_bin` ignore les espaces qui terminent un texte : le bundle compare aussi la longueur des
membres.

### Mise à niveau depuis 0.1

Jusqu'à la 0.2, ces colonnes gardaient sur MySQL et MariaDB la collation par défaut de la connexion.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme si l'une est grande. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** L'effacement d'`ann` donnait les éléments et les liens
d'`Ann` au remplaçant : seule une sauvegarde dit à qui ils étaient. Aucune clé de membre ou de tableau n'est unique : la
migration ne s'arrête jamais sur un doublon.

## Les comptes

Le compte d'un élément est gardé, pour qu'une colonne se trie en SQL. Avec `listen_to_ideas` activé, par défaut, il
suit les événements de phil/ideas-bundle. Des appuis retirés sans leurs événements — ceux d'un membre effacé, par
exemple — laissent un compte en retard : `RoadmapMaintenance::recount()` relit les comptes d'un tableau, depuis une
planification de l'application ou après un tel effacement.
