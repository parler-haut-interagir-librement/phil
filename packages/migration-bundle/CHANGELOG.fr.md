<!-- phil-dev source-sha256=275426821fb40c501f4fef58561d47da4086560da65b96947ee4fa87e18ba5b0 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/migration-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- Les annonces d'une exécution échouée attendent dans la base de données migrée. Une application les garde ailleurs avec
  son propre `Phil\Migration\Contract\PendingAnnouncements`.
- La documentation dit pourquoi une migration qui crée, change ou supprime une table sur MySQL déclare qu'elle n'est pas
  transactionnelle ([Changer une table sur MySQL](doc/fr/migrations.md#changer-une-table-sur-mysql)).

### Modifié

- Exige `phil/migration` 0.2 et `doctrine/dbal` 4.6.

### Corrigé

- Un `doctrine:migrations:migrate` qui échoue n'annonce plus rien : celui qui réussit annonce les migrations des deux, une
  seule fois.

## 0.1.4-alpha - 2026-12-31

### Modifié

- Les annonces vont directement aux transports de `framework.notifier.chatter_transports` : elles ne suivent plus
  `framework.notifier.message_bus`, le routage Messenger de `ChatMessage` ni un service qui décore le chatter. Une
  application qui en a besoin remplace `Phil\Migration\Publisher`.
- L'installation dit comment réessayer quand le service répond 429, trop de requêtes
  ([Quand le service demande de ralentir](doc/fr/installation.md#quand-le-service-demande-de-ralentir)).

### Corrigé

- Les annonces partent quand le bus par défaut a le middleware `doctrine_transaction` et qu'une migration a changé une
  table : MySQL avait alors fermé la transaction, et le bus refusait chaque message.
- Exige `phil/migration` 0.1.3-alpha : un message refusé ne fait plus perdre les suivants de son canal, et le journal dit
  combien manquent.

## 0.1.3-alpha - 2026-12-29

### Modifié

- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4).

### Corrigé

- Exige `phil/migration` 0.1.2-alpha : un canal en `fr_CA` annonce les notes et les nouvelles écrites en `fr` seulement,
  et n'est plus muet. À côté d'un canal en `fr` sur le même transport, il les annonce une deuxième fois : gardez l'un des
  deux.

## 0.1.2-alpha - 2026-11-18

Une note qu'apportent plusieurs migrations d'une exécution est annoncée une fois sur chaque canal. Voyez [Une migration
qui annonce](doc/fr/migrations.md#une-migration-qui-annonce).

### Corrigé

- Une note qu'apportent deux migrations d'un même `doctrine:migrations:migrate`, comme `* Libraries updated.` ajoutée
  par une aide de l'application, est annoncée une fois sur chaque canal, là où elle vient en premier, au lieu de deux
  fois. Il exige `phil/migration` `^0.1.1@dev`, qui donne une fois chaque note, et chaque nouvelle, d'une exécution.

## 0.1.1-alpha - 2026-11-14

### Corrigé

- Le bundle s'installe à côté de DoctrineMigrationsBundle 4.0, la version qu'obtient une application Symfony 8.2 : il
  exige `doctrine/doctrine-migrations-bundle` `^4.0`. Des versions 3.x, seule 3.7.0 acceptait Symfony 8, et seulement
  parce qu'elle ne déclarait pas sa dépendance à `symfony/http-kernel`.
- Les migrations du conteneur, avec `enable_service_migrations`, reçoivent les annonces : chaque migration `Announcing`
  étiquetée `doctrine_migrations.migration` les reçoit par `announceWith()` à sa construction, au lieu d'échouer avec
  `AnnouncementsMissing`.
- La fabrique de migrations et le migrateur sont décorés après les autres décorateurs du même service, avec la priorité
  `-1`, pour que ce que retourne la fabrique des migrations de services reçoive aussi les annonces.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `PhilMigrationBundle` et la configuration `phil_migration` : des canaux par nom avec `transport`, `locale`, `content`,
  `title`, `continued`, `heading`, `link` et `max_length`.
- `AnnouncementServices` : les annonces, et, avec des canaux, l'annonceur et `ChatterPublisher` sur le chatter.
- `AnnouncingMigrationsPass` : la fabrique de migrations et le migrateur de DoctrineMigrationsBundle enveloppés, ou ceux
  que l'application a donnés dans `doctrine_migrations.services` décorés.
- La documentation dans `doc/`, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
