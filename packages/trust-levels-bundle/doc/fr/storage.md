<!-- phil-dev source-sha256=51d4878b5e2a71d922fd4fa5e22bf230e2415821fbf0757f9046cc6710488a97 -->
# Stockage

Le magasin `doctrine` garde les niveaux et les pseudonymes dans deux tables de la connexion DBAL configurée, sur toute
plateforme que Doctrine DBAL prend en charge. `Infrastructure\Doctrine\TrustTables` les décrit.

## Les tables

`<prefix>member`, une ligne par membre dont la situation a été sauvegardée :

| Colonne | Type | Contenu |
|---|---|---|
| `member` | chaîne (191), clé primaire | L'identifiant du membre |
| `level` | chaîne (64) | Le niveau où se tient le membre |
| `since` | datetime | Quand le membre l'a atteint |
| `failing_since` | datetime, null | Depuis quand le niveau n'est plus atteint, pendant que son délai de grâce court |
| `pin_kind` | chaîne (16), null | `granted` ou `restricted`, pour un niveau fixé à la main |
| `pin_level` | chaîne (64), null | Le plancher ou le plafond |
| `pin_by` | chaîne (191), null | Qui l'a fixé |
| `pin_reason` | chaîne (500), null | Pourquoi |
| `pin_at` | datetime, null | Quand |

`<prefix>pseudonym`, une ligne par pseudonyme porté dans un contexte :

| Colonne | Type | Contenu |
|---|---|---|
| `context` | chaîne (100), clé primaire | Où le pseudonyme est porté, comme `course:intro-php` |
| `handle` | chaîne (22), clé primaire | Le pseudonyme, `p-` et 20 chiffres hexadécimaux |
| `member` | chaîne (191), indexée | Qui le porte |
| `since` | datetime | Quand il a été porté la première fois |

Les instants sont gardés en UTC, à la seconde. Sur MySQL et MariaDB, le membre, le contexte et le pseudonyme sont
stockés en `utf8mb4` avec la collation `utf8mb4_bin`, pour que `Member-7` et `member-7` restent deux membres ; les
collations par défaut de PostgreSQL et SQLite comparent déjà les octets. La suite d'intégration vérifie les deux sur
MySQL 8.4 et PostgreSQL 17 ([Tests](testing.md)).

Une ligne que le bundle n'a pas écrite — un genre de fixation inconnu, un instant dans un autre format — est refusée
avec `StoredTrustUnreadable`, jamais lue par supposition.

## Sauvegarder

Une sauvegarde est un `UPDATE` de la ligne du membre ; s'il n'y en a pas, un `INSERT`, et si une requête concurrente
l'a insérée la première, l'`UPDATE` de nouveau. Un pseudonyme est inséré une seule fois : la clé primaire refuse un
second enregistrement, et le premier reste. Chaque `INSERT` s'exécute dans une transaction à lui, un point de
sauvegarde quand la transaction de l'application est ouverte : PostgreSQL annule toute une transaction sur une
instruction refusée, et le point de sauvegarde garde celle de l'application en vie.

L'effacement d'un membre supprime sa ligne et les lignes des pseudonymes qu'il porte, et les fixations qu'il a faites pour
d'autres nomment `[erased]` (`DbalTrustStore::ERASED`) au lieu de lui
([Modération et autres paquets](integrations.md#exportation-et-effacement)). Le rôle de base de données de
l'application a besoin de `SELECT`, `INSERT` et `UPDATE` sur les deux tables, et de `DELETE` pour l'effacement.

## Migrations

Avec doctrine/orm installé, `TrustSchemaListener` ajoute les deux tables au schéma que génère l'ORM pour leur
connexion, et `doctrine:migrations:diff` les écrit donc. Sans l'ORM, construisez-les à partir de DBAL :

```php
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\TrustTables;

$schema = TrustTables::configure($connection->createSchemaManager()->introspectSchema(), 'phil_trust_', $connection->getDatabasePlatform());
```

## En mémoire

Le magasin `memory` garde tout dans le processus, pour les tests : un worker le partagerait entre les requêtes, ne
l'utilisez donc jamais en production.
