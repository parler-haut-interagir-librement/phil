<!-- phil-dev source-sha256=1b3d3ce219ea8129437203053dade810a6932dfb736d642e27c0119629d92e99 -->
# Installation

| Prérequis | Version | Pourquoi |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que le bundle déclare et sur lequel il est testé |
| Symfony | 8.2 ou plus récent | L'injection de dépendances et les contrats de traduction |
| Doctrine ORM | 3.8 ou plus récent | Les ateliers, les séances et les inscriptions sont des entités, triées par le `SortDirection` de PHP |
| Doctrine DBAL | 4.6 ou plus récent | Les moments dans son type `datetime_utc_immutable` |
| `phil/reservation` | 0.1 | La plage d'une séance, son `Interval` |
| `symfony/polyfill-php86` | 1.43 ou plus récent | Le `SortDirection` de PHP sur PHP 8.5 |
| `phil/waitlist-bundle` | 0.1, facultatif | Une liste d'attente par séance qui offre tour à tour les places libérées |

```sh
composer require phil/workshops-bundle
```

Avec Symfony Flex, la recette enregistre le bundle ; ses valeurs par défaut n'exigent aucun fichier de configuration.
Sans Flex, enregistrez le bundle dans `config/bundles.php` :

```php
// config/bundles.php
return [
    // …
    Phil\WorkshopsBundle\PhilWorkshopsBundle::class => ['all' => true],
];
```

Le bundle associe ses entités dans DoctrineBundle de lui-même. Créez les tables `phil_workshops_workshop`,
`phil_workshops_session` et `phil_workshops_registration` avec les migrations de l'application :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Pour les listes d'attente, installez et enregistrez aussi phil/waitlist-bundle ; ses tables, `phil_waitlist` et
`phil_waitlist_entry`, viennent avec les mêmes migrations :

```sh
composer require phil/waitlist-bundle
```

Les services lisent l'heure du service `clock`, que FrameworkBundle enregistre avec `symfony/clock`, et envoient leurs
événements par le service `event_dispatcher` quand il existe.

## Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : l'inscription d'`Ann` n'est jamais celle d'`ann`.
`BinaryKeysListener` donne à ce champ la collation binaire quand l'ORM charge ses métadonnées sur MySQL ou MariaDB ; le
mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_workshops_registration` | `participant` |

Sur MySQL et MariaDB, cette colonne prend le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : la colonne garde la valeur par défaut.

## Mise à niveau depuis 0.1

Avant la 0.2, cette colonne gardait la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui l'amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit la table et retient
les écritures pendant ce temps : choisissez un moment calme pour une grande. Chaque ligne est gardée. Sur PostgreSQL et
SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `ann` s'inscrivait à une séance après `Ann`, elle
recevait l'inscription d'`Ann` et aucune place n'était prise pour elle : elle s'inscrit de nouveau, s'il reste des
places. Une annulation demandée par `ann` annulait l'inscription d'`Ann` : vérifiez les inscriptions annulées des
séances à venir.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les participants avec leur longueur, pour
qu'`ann` suivi d'une espace n'ait jamais l'inscription d'`ann`. Aucun participant n'est une clé de la table : la
migration ne trouve aucun doublon qui l'arrête.
