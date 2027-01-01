<!-- phil-dev source-sha256=ff135f393c5f146013e532788b37276f8ed831d726a890d62f0acac74a1a829c -->
# Installation

```sh
composer require phil/groups-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\GroupsBundle\PhilGroupsBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-mbstring`, Symfony 8.2 ou une version plus récente, et
Doctrine ORM 3.8 ou une version plus récente pour le dépôt Doctrine.

## Les services que le bundle lit

Le bundle utilise deux services de l'application, tous deux de simples bibliothèques :

| Service | Construit à partir de | Option pour en nommer un autre |
|---|---|---|
| `Phil\Spaces\Spaces` | `phil/spaces` : un `ModuleRegistry` qui compte `GroupModules::meetings()` parmi ses modules, et un dépôt | `spaces` |
| `Phil\TrustLevels\TrustLevels` | `phil/trust-levels` : une échelle, un dépôt et une horloge | `creation.trust_levels` |

```yaml
# config/services.yaml
services:
    Phil\Spaces\ModuleRegistry:
        arguments:
            - ['@app.module.meetings', '@app.module.forum']
    app.module.meetings:
        class: Phil\Spaces\ModuleDefinition
        factory: ['Phil\GroupsBundle\Application\GroupModules', 'meetings']
    Phil\Spaces\Spaces:
        arguments: ['@Phil\Spaces\ModuleRegistry', '@app.space_store', '@?event_dispatcher']
```

`TrustLevels` n'est nécessaire que tant que `creation.privilege` est réglé, ce qu'il est par défaut. Une application
sans niveaux de confiance règle `creation.privilege: ~` ou nomme sa propre politique dans `creation.policy`.

## Les tables

Avec Doctrine, le bundle ajoute son mapping par attributs à l'ORM et garde quatre tables : `phil_groups_group`,
`phil_groups_membership`, `phil_groups_meeting` et `phil_groups_attendance`. Générez la migration avec Doctrine
Migrations comme pour les entités de l'application.

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les adhésions, les présences et les groupes d'`Ann`
ne sont jamais ceux d'`ann`. `BinaryKeysListener` donne à ces champs la collation binaire quand l'ORM charge leurs
métadonnées sur MySQL ou MariaDB ; le mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_groups_attendance` | `member`, `recorded_by` |
| `phil_groups_group` | `created_by` |
| `phil_groups_meeting` | `created_by` |
| `phil_groups_membership` | `member`, `invited_by` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.5

`phil_groups_membership` gagne la colonne `joined_at`. `doctrine:migrations:diff` écrit la migration, sur toutes les
bases, et laisse la colonne vide : ajoutez cette instruction à la suite, à la main.

```sql
UPDATE phil_groups_membership SET joined_at = changed_at WHERE status = 'active';
```

Un membre dont le rôle a changé avant prend la date de ce changement, la seule gardée. Exécutez la migration avant que
le nouveau code serve une page : sans la colonne, toute lecture d'une adhésion échoue.

Avant la 0.6, deux organisateurs qui partaient en même temps pouvaient laisser un groupe sans organisateur. Trouvez ces
groupes :

```sql
SELECT g.id, g.slug FROM phil_groups_group g
WHERE NOT EXISTS (SELECT 1 FROM phil_groups_membership m
                  WHERE m.group_id = g.id AND m.role = 'organizer' AND m.status = 'active');
```

### Mise à niveau depuis 0.4

Avant la 0.5, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `Ann` était dans un groupe, `ann` passait pour elle,
avec son rôle : `ann` ne pouvait pas y adhérer, voyait ce que voit `Ann`, et partir en sortait `Ann`. `ann` adhère de
nouveau, et les organisateurs vérifient les membres de chaque groupe. Un effacement fait pour l'une des deux avant la
migration a aussi enlevé les adhésions et les présences de l'autre, et donné ses groupes au remplaçant, ce que les
tables ne permettent pas de défaire.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les membres avec leur longueur, pour qu'`ann`
suivi d'une espace ne lise, n'exporte ni n'efface jamais ce qui est à `ann` ; les tables gardent une seule adhésion et
une seule présence pour les deux, et enregistrer le second lève la `UniqueConstraintViolationException` de Doctrine. Si
les tables contiennent déjà les deux, la migration s'arrête sur `Duplicate entry` sans perdre une ligne ; trouvez-les
avant, supprimez ceux qui ont les espaces, puis relancez-la :

```sql
SELECT group_id, RTRIM(member) FROM phil_groups_membership
GROUP BY group_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
SELECT meeting_id, occurrence, RTRIM(member) FROM phil_groups_attendance
GROUP BY meeting_id, occurrence, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
```
