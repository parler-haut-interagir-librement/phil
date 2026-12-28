<!-- phil-dev source-sha256=ae741697691e0b7b61174396f8df508cc399e1003986708539db30d572cfbb30 -->
# Installation

| Prérequis | Version | Pourquoi |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que le bundle déclare et sur lequel il est testé |
| Symfony | 8.2 ou plus récent | L'injection de dépendances et la configuration |
| Doctrine ORM | 3.8 ou plus récent | Programmes, profils, mentorats, rencontres et notes sont des entités, triées par le `SortDirection` de PHP |
| Doctrine DBAL | 4.6 ou plus récent | Les moments dans son type `datetime_utc_immutable` |
| `symfony/uid` | 8.2 ou plus récent | Les identifiants, UUID de version 7 |
| `symfony/polyfill-php86` | 1.43 ou plus récent | Le `SortDirection` de PHP sous PHP 8.5 |

```sh
composer require phil/mentoring-bundle
```

Avec Symfony Flex, la recette enregistre le bundle ; ses valeurs par défaut ne demandent aucun fichier de
configuration. Sans Flex, enregistrez le bundle dans `config/bundles.php` :

```php
// config/bundles.php
return [
    // …
    Phil\MentoringBundle\PhilMentoringBundle::class => ['all' => true],
];
```

Le bundle déclare lui-même ses entités à DoctrineBundle. Créez les tables `phil_mentoring_program`,
`phil_mentoring_profile`, `phil_mentoring_mentorship`, `phil_mentoring_meeting` et `phil_mentoring_note` avec les
migrations de l'application :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Le service lit l'heure du service `clock`, que FrameworkBundle enregistre avec `symfony/clock`, et envoie ses
événements par le service `event_dispatcher` quand il existe.

## Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les profils, les mentorats et les notes d'`Ann` ne
sont jamais ceux d'`ann`. `BinaryKeysListener` donne à ces champs la collation binaire quand l'ORM charge leurs
métadonnées sur MySQL ou MariaDB ; le mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_mentoring_mentorship` | `mentee`, `mentor` |
| `phil_mentoring_note` | `author` |
| `phil_mentoring_profile` | `participant` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

## Mise à niveau depuis 0.2

Avant la 0.3, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `Ann` avait un profil dans un programme, `ann`
recevait celui-là et ne pouvait pas avoir le sien : elle le déclare après la migration, et `Ann` vérifie le sien. Un
export ou un effacement fait pour l'une des deux avant la migration a aussi pris les profils, les mentorats et les notes
de l'autre ; ce qui est effacé ne revient pas des tables.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les participants avec leur longueur, pour
qu'`ann` suivi d'une espace ne lise, n'exporte ni n'efface jamais ce qui est à `ann` ; un programme garde un seul profil
par rôle pour les deux, et enregistrer le second lève la `UniqueConstraintViolationException` de Doctrine. Si les tables
contiennent déjà les deux, la migration s'arrête sur `Duplicate entry` sans perdre une ligne ; trouvez-les avant,
supprimez ceux qui ont les espaces, puis relancez-la :

```sql
SELECT program, role, RTRIM(participant) FROM phil_mentoring_profile
GROUP BY program, role, BINARY RTRIM(participant), RTRIM(participant) HAVING COUNT(*) > 1;
```
