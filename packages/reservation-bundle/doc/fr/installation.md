<!-- phil-dev source-sha256=6fad13df24971771af4bcdae5ce6ef8d142a00d7ac6410e6d6c6273731cc992c -->
# Installation

| Prérequis | Version | Raison |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que le bundle déclare et sur lequel il est testé |
| Symfony | 8.2 ou plus récent | Les contrats d'injection de dépendances, de formulaires et de traduction |
| Doctrine ORM | 3.7 ou plus récent | Les ressources et les réservations sont des entités, triées par le `SortDirection` de PHP |
| Doctrine DBAL | 4.5 ou plus récent | Les moments dans son type `datetime_utc_immutable` |
| `symfony/polyfill-php86` | 1.37 ou plus récent | Le `SortDirection` de PHP sur PHP 8.5 |
| `symfony/console` | facultatif | Les deux commandes |
| `symfony/messenger` | facultatif | Les rappels envoyés sous forme de messages |
| `phil/calendar-bundle` | facultatif | Les réservations confirmées dans les vues du calendrier |

```sh
composer require phil/reservation-bundle
```

Avec Symfony Flex, la recette enregistre le bundle ; ses valeurs par défaut n'exigent aucun fichier de configuration.
Sans Flex, enregistrez le bundle dans `config/bundles.php` :

```php
// config/bundles.php
return [
    // …
    Phil\ReservationBundle\PhilReservationBundle::class => ['all' => true],
];
```

Le bundle déclare lui-même le mappage de ses entités dans DoctrineBundle. Créez les tables
`phil_reservation_resource` et `phil_reservation` avec les migrations de l'application :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Les services lisent l'heure dans le service `clock`, qu'enregistre FrameworkBundle avec `symfony/clock`.

## Collation des clés

Sur MySQL et MariaDB, dont les collations par défaut ignorent la casse et les accents, `holder` prend `utf8mb4_bin`, que
`BinaryKeysListener` pose sur le mappage : une requête de l'application pour le titulaire `ann` ne trouve jamais les
réservations d'`Ann`. PostgreSQL et SQLite comparent déjà ces identifiants octet par octet. `utf8mb4_bin` ignore les
espaces qui terminent un texte : une application dont les identifiants peuvent finir par une espace compare aussi
`LENGTH()`.

## Mise à niveau depuis 0.1

Jusqu'à la 0.2, la colonne gardait sur MySQL et MariaDB la collation par défaut de la connexion.
`doctrine:migrations:diff` écrit la migration qui l'amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit la table et retient
les écritures pendant ce temps : choisissez un moment calme si elle est grande. Chaque ligne est gardée. Sur PostgreSQL
et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Le bundle ne cherche jamais lui-même par titulaire. Une
application qui le faisait, pour montrer, exporter ou effacer les réservations d'une personne, prenait aussi celles
d'`Ann` pour `ann` : vérifiez ce qu'elle a effacé.
