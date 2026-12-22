<!-- phil-dev source-sha256=8e7a3e664223bead3e5c1fbcaa429cd9d5a5df471d9aa0d5c6bcf09f19d531a2 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/references-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

La table d'usages gagne une colonne : voyez
[Mise à niveau depuis 0.2](doc/fr/installation.md#mise-à-niveau-depuis-02).

### Ajouté

- `ReferenceStrength` : un `Link` et un `Usage` sont forts, la valeur par défaut, ou faibles. Seules les références
  fortes refusent la suppression de leur cible. `phil_reference_usage` garde la force dans sa colonne `strength`.
- `doctrine/event-manager` 2.1 est une dépendance déclarée ; Doctrine ORM l'installait déjà.
- `phil:references:check` marque `(weak)` un lien faible rompu.

### Modifié

- `phil:references:check` n'échoue que lorsqu'un lien fort est rompu.
- `ReferenceTrackingListener` prend un `StoredSources` comme deuxième argument, avant `$blockDeletion` ; le bundle lui
  donne `FreshStoredSources`. Une source mise à jour coûte une lecture de plus.
- Exige la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6) et de chaque dépendance de
  développement (`doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

### Corrigé

- Une source enregistrée depuis une copie périmée ne perd plus les usages que quelqu'un d'autre a ajoutés depuis sa
  lecture, et ne ramène pas ceux qu'il a retirés : une source mise à jour est collectée telle que la base la contient,
  alors que l'image d'une page pouvait être supprimée pendant que la page la montrait encore.

## 0.2.0-alpha - 2026-11-18

Les sortes, les identifiants et les champs de la table d'usages se comparent octet par octet sur MySQL et MariaDB. Voyez
[Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Modifié

- `UsageTable::configure()` prend la plateforme de la connexion comme second argument, et l'écouteur du schéma la lui
  donne : sur MySQL et MariaDB, `usage_key`, `source_kind`, `source_id`, `field`, `target_kind` et `target_id` de
  `phil_reference_usage` prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`. PostgreSQL et SQLite
  gardent leur valeur par défaut, qui compare déjà les octets.

### Corrigé

- Sous la collation par défaut insensible à la casse de MySQL et de MariaDB, rafraîchir les usages de la source `Doc-A`
  lisait ceux de `doc-a` et les supprimait, et les usages de la cible `doc-a` étaient listés pour `Doc-A`.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Usage`, les exceptions `ReferencesException`, `InvalidReference` et `StillReferenced`, et le port `UsageRepository`,
  dont `usagesOfAll()` lit d'un coup les usages de nombreuses cibles. Les ressources sont des `ResourceReference` de
  `phil/resource`, une dépendance, dont une référence malformée lance `InvalidResource`.
- `References`, avec `forgetSource()` ; `ReferenceCollector`, `ReferenceTarget` et `Link`.
- `DbalUsageRepository`, qui n'écrit que les usages qui ont changé et lit les usages de nombreuses cibles par morceaux
  de 500 par sorte ; `UsageTable`, dont la clé est un SHA-256 de ses cinq colonnes pour que chaque clé tienne dans la
  limite de MySQL, avec des index sur la cible et sur la source ; `UsageSchemaListener`.
- `PhilReferencesBundle`, alias d'extension `phil_references`, clés `connection`, `track_entities` et `block_deletion`.
- `ReferenceTrackingListener`, qui lit la référence d'une source supprimée avant le *flush*, note ce que fera un *flush*
  par gestionnaire d'entités, et l'oublie quand le *flush* échoue, que le gestionnaire d'entités est vidé ou que le
  conteneur est remis à zéro.
- `CheckReferencesCommand`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
