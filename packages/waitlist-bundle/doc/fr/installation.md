<!-- phil-dev source-sha256=a30df44ce84f6a2f95b7382ac7608f9f67755cf6d5024b7e4893e031e3c170d7 -->
# Installation

| Prérequis | Version | Pourquoi |
|---|---|---|
| PHP | 8.5 ou plus récente | Le plancher que le bundle déclare et sur lequel il est testé |
| Symfony | 8.2 ou plus récente | L'injection de dépendances, la console et les identifiants |
| Doctrine ORM | 3.8 ou plus récente | Les listes et leurs entrées sont des entités, mappées par attributs |
| `phil/notifications-bundle` | 0.4, facultatif | Pour informer les participants de leurs offres ; voyez [Notifications](notifications.md) |

```sh
composer require phil/waitlist-bundle
```

Avec Symfony Flex, la recette enregistre le bundle ; ses valeurs par défaut n'exigent aucun fichier de configuration.
Sans Flex, enregistrez le bundle dans `config/bundles.php` :

```php
// config/bundles.php
return [
    // …
    Phil\WaitlistBundle\PhilWaitlistBundle::class => ['all' => true],
];
```

Le bundle mappe seul ses entités dans DoctrineBundle. Créez les tables `phil_waitlist` et `phil_waitlist_entry` avec les
migrations de l'application :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Les services lisent l'heure du service `clock`, que FrameworkBundle enregistre avec `symfony/clock`, et envoient leurs
événements par le service `event_dispatcher` quand il y en a un.

## Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : l'inscription d'`Ann` n'est jamais donnée à `ann`.
`BinaryKeysListener` donne à ces champs la collation binaire quand l'ORM charge leurs métadonnées sur MySQL ou MariaDB ;
le mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_waitlist` | `subject_id` |
| `phil_waitlist_entry` | `participant` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

## Mise à niveau depuis 0.2

Avant la 0.3, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Le serveur réécrit les tables et retient les écritures pendant ce temps : choisissez un
moment calme pour les grandes. Chaque ligne est gardée. Sur PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `ann` rejoignait une liste où `Ann` attendait,
l'inscription d'`Ann` lui était rendue, et rien n'était écrit pour elle : demandez-lui de s'inscrire de nouveau. Les
listes des sujets `S-1` et `s-1` n'en faisaient qu'une : ses inscriptions restent au sujet qui l'a ouverte, et l'autre
ouvre la sienne.

L'identifiant d'un participant ou d'un sujet ne contient jamais d'espace : les espaces finales que `utf8mb4_bin` ignore
ne peuvent pas en confondre deux.

## Faire expirer les offres selon un horaire

Une offre expire quand `phil:waitlist:lapse` s'exécute après son échéance. Exécutez-la chaque minute, depuis Symfony
Scheduler :

```php
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;

$schedule->add(RecurringMessage::every('1 minute', new RunCommandMessage('phil:waitlist:lapse')));
```

ou depuis cron :

```text
* * * * * php /path/to/bin/console phil:waitlist:lapse --quiet
```

Chaque exécution fait expirer au plus `batch` offres sur chacune d'au plus `batch` listes ; l'exécution suivante prend
le reste.
