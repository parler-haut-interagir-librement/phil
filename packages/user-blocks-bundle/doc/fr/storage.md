<!-- phil-dev source-sha256=3ca8374331ed474c6b487baea097f0e09f8b82195f919b459b7db40a66ab5463 -->
# Stockage

Le magasin `doctrine` garde les mesures et les filtres de mots dans deux tables de la connexion DBAL configurée, sur
toute plateforme que Doctrine DBAL prend en charge. `Infrastructure\Doctrine\UserBlocksTables` les décrit, et
`Infrastructure\Doctrine\DbalUserBlocksStore` y implémente `UserBlocksStoreInterface` de phil/user-blocks.

## Les tables

`<prefix>restriction`, une ligne par mesure qu'un membre tient sur une cible :

| Colonne | Type | Contenu |
|---|---|---|
| `id` | grand entier, clé primaire | L'ordre où les mesures ont été sauvegardées la première fois |
| `owner` | chaîne (191) | Le membre qui tient la mesure |
| `target` | chaîne (260) | Sa sorte, `:`, puis sa valeur : `member:member-7`, `group:forum/intro`, `domain:example.com` |
| `level` | chaîne (16) | `mute`, `ignore` ou `block` |
| `since` | datetime | Quand la mesure a été prise |
| `ends_at` | datetime, null | Quand elle finit ; null pour de bon |

`<prefix>filter`, une ligne par filtre de mots :

| Colonne | Type | Contenu |
|---|---|---|
| `id` | grand entier, clé primaire | L'ordre où les filtres ont été sauvegardés la première fois |
| `owner` | chaîne (191) | Le membre qui l'a gardé |
| `filter_id` | chaîne (26) | Son ULID, en base 32 |
| `definition` | texte | Sa définition en JSON, comme l'écrit `FilterDefinition::toArray()` |
| `since` | datetime | Quand il a été gardé |
| `ends_at` | datetime, null | Quand il finit ; null pour de bon |

| Index | Colonnes | Pour |
|---|---|---|
| `<prefix>restriction_unique` | `owner`, `target`, unique | Une mesure par propriétaire et par cible ; les mesures d'un membre ; une mention |
| `<prefix>restriction_target` | `target` | Les destinataires que l'auteur bloque ; l'effacement d'un membre |
| `<prefix>restriction_ends_at` | `ends_at` | La purge |
| `<prefix>filter_unique` | `owner`, `filter_id`, unique | Un filtre par propriétaire et par identifiant ; les filtres d'un membre |
| `<prefix>filter_ends_at` | `ends_at` | La purge |

Les instants sont gardés en UTC, à la seconde : une fin à `10:00:00.5` est gardée à `10:00:00`, et la mesure finit une
demi-seconde plus tôt. Sur MySQL et MariaDB, le propriétaire, la cible et l'identifiant d'un filtre sont stockés en
`utf8mb4` avec la collation `utf8mb4_bin`, pour que `Member-7` et `member-7` restent deux membres ; les collations par
défaut de PostgreSQL et SQLite comparent déjà les octets. La suite d'intégration vérifie les deux sur MySQL 8.4 et
PostgreSQL 17 ([Tests](testing.md)).

Une ligne que le bundle n'a pas écrite — un niveau inconnu, une cible d'une sorte inconnue ou que la librairie refuse,
une définition qui n'est pas du JSON ou que `FilterDefinition::fromArray()` refuse, un instant dans un autre format —
est refusée avec `StoredBlockUnreadable`, jamais lue au hasard. L'exception de la librairie, quand il y en a une, en
est l'exception précédente.

## Lecture

| Question de la librairie | Requête |
|---|---|
| `canInteract()` | Un `SELECT` d'au plus deux lignes : les mesures que chaque membre tient sur l'autre |
| `recipientsToNotify()` | Trois : les mesures des destinataires sur l'auteur, les groupes et les domaines ; leurs filtres ; les blocages de l'auteur sur eux |
| `viewerFilter()` | Deux : les mesures du membre et ses filtres |
| `restrictionsOf()`, `filtersOf()` | Une chacune, dans l'ordre où les lignes ont été sauvegardées la première fois |

La librairie lit elle-même la fin de chaque mesure : le magasin rend ce qu'il garde, fini ou non, jusqu'à la purge.

## Sauvegarde

Une sauvegarde est un `UPDATE` de la ligne du propriétaire et de la cible, ou du propriétaire et du filtre ; quand il
n'y en a pas, un `INSERT`, et quand une requête concurrente l'a inséré d'abord — l'index unique refuse le second —,
l'`UPDATE` de nouveau. Une mesure ou un filtre remplacé garde sa ligne, et sa place dans la liste du membre. Chaque
`INSERT` s'exécute dans une transaction à lui, un point de sauvegarde quand la transaction de l'application est
ouverte : PostgreSQL annule toute une transaction sur une requête refusée, et le point de sauvegarde garde celle de
l'application en vie.

Le rôle de base de données de l'application a besoin de `SELECT`, `INSERT`, `UPDATE` et `DELETE` sur les deux tables :
lever une mesure, retirer un filtre, la purge et l'effacement suppriment des lignes.

## Migrations

Avec doctrine/orm installé, `UserBlocksSchemaListener` ajoute les deux tables au schéma que génère l'ORM pour leur
connexion, et `doctrine:migrations:diff` les écrit. Sans l'ORM, construisez-les depuis DBAL :

```php
use Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksTables;

$schema = UserBlocksTables::configure($connection->createSchemaManager()->introspectSchema(), 'phil_user_blocks_', $connection->getDatabasePlatform());
```

## Vitesse

Sur SQLite en mémoire, parmi 1 000 membres qui tiennent chacun onze mesures et cinq filtres : une mention vérifiée en
15 µs environ, la page d'un membre compilée et un contenu jugé en 130 µs environ, un avis vérifié pour 1 000
destinataires en 130 ms environ, surtout pour relire leurs 5 000 filtres. Le banc est
`tests/Benchmark/UserBlocksBundleBench.php`.

## Mesures de l'instance

Deux tables de plus gardent les [mesures de l'instance](instance.md) : `<prefix>instance_block` (id, cible
`genre:valeur`, niveau, depuis ; cible unique) et `<prefix>instance_lift` (id, membre, cible ; membre et cible
uniques, index sur la cible). Les clés se comparent octet par octet sur MySQL et MariaDB, comme plus haut. Une levée
est gardée une fois ; retirer une mesure efface ses levées dans la même transaction. Une migration générée après cette
version les crée.
