<!-- phil-dev source-sha256=9542eb3d697c119edb137aabcd5c29808d4d7e3755fcc5f21263d78615a7650f -->
# Installation

```sh
composer require phil/booking-bundle
```

La recette Flex inscrit le bundle, écrit `config/packages/phil_booking.yaml`, qui active la
[page de réservation](page.md) sans aucun type, et `config/routes/phil_booking.yaml`. Sans Flex, inscrivez le bundle
après `phil/reservation-bundle` dans `config/bundles.php` :

```php
Phil\ReservationBundle\PhilReservationBundle::class => ['all' => true],
Phil\BookingBundle\PhilBookingBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente, et Symfony 8.2 ou une version plus récente. Chaque type de
rendez-vous nomme une ressource de `phil/reservation-bundle` : créez-la d'abord, avec ses heures, ses tampons, sa
grille et ses rappels, puis copiez son identifiant dans la configuration.

Le bundle décrit quatre tables, `phil_booking_appointment`, `phil_booking_link`, `phil_booking_proposal` et
`phil_booking_package` : créez-les avec `bin/console doctrine:migrations:diff`. La page de réservation demande
aussi TwigBundle et `twig/extra-bundle`, ses routes, ses fichiers publics et deux commandes
[à planifier](page.md#la-mettre-en-place).

## Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les forfaits d'`Ann` ne sont jamais ceux d'`ann`, le
paiement `pi_a` n'est jamais le paiement `pi_A`, et les rendez-vous de `josé@example.org` ne sont jamais ceux de
`jose@example.org`. Une adresse se trouve toujours quelle que soit sa casse. `BinaryKeysListener` donne à ces champs la
collation binaire quand l'ORM charge leurs métadonnées sur MySQL ou MariaDB ; le mappage lui-même reste le même sur
toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_booking_appointment` | `email`, `type` |
| `phil_booking_link` | `type` |
| `phil_booking_package` | `holder`, `reference` |
| `phil_booking_proposal` | `type` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

## Mise à niveau depuis 0.1

Avant la 0.2, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Un forfait vendu sous la référence `pi_A` n'était pas créé
quand `pi_a` était déjà vendu : le premier était rendu à sa place. Comparez les forfaits avec les paiements reçus, et
vendez de nouveau ceux qui manquent. Un export ou un effacement fait pour l'une de deux personnes avant la migration a
aussi pris les rendez-vous de l'autre ; ce qui est effacé ne revient pas des tables. Une application qui écrivait une
même personne de deux façons, comme `Ann` et `ann`, en a maintenant deux : ramenez les lignes à une seule écriture avant
la migration.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les titulaires et les références avec leur
longueur, pour qu'`ann` suivi d'une espace ne lise, n'exporte ni n'efface jamais ce qui est à `ann` ; la table garde un
seul forfait pour deux références qui ne diffèrent que par ces espaces, et enregistrer le second lève la
`UniqueConstraintViolationException` de Doctrine. Si les tables contiennent déjà les deux, la migration s'arrête sur
`Duplicate entry` sans perdre une ligne ; trouvez-les avant, supprimez ceux qui ont les espaces, puis relancez-la :

```sql
SELECT RTRIM(reference) FROM phil_booking_package
GROUP BY BINARY RTRIM(reference), RTRIM(reference) HAVING COUNT(*) > 1;
```
