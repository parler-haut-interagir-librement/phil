<!-- phil-dev source-sha256=1af82ac7ee40e4fe13b2c57ef43068d7d8c268de7838427a0716dbb86594e087 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/trust-levels-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.

## 0.1.3-alpha - 2026-12-29

### Sécurité

- Refuse `phil/moderation-bundle` avant la 0.6.0-alpha quand il est installé, où MySQL faisait sortir un membre du bac à
  sable avec un autre ; les versions antérieures ne sont plus acceptées.
- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.

## 0.1.2-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/moderation-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/notifications-bundle` 0.8, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Refuse `phil/notifications-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-11

### Modifié

- L'horaire `phil_trust_levels` garde son état par défaut : le bundle ajoute en tête `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_trust_levels` de Symfony 8.2, pour qu'un *worker* qui
  redémarre reprenne là où le précédent s'est arrêté, exécute une seule fois une évaluation manquée, et s'exécute sous
  le verrou `scheduler_phil_trust_levels` de `lock.factory` quand ce service existe. Le
  `scheduler.schedules.phil_trust_levels` propre à l'application passe par-dessus ces options ; la doc dit comment
  partager le pool et le verrou entre les hôtes.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `PhilTrustLevelsBundle` et sa configuration `phil_trust_levels` : l'échelle au format de `TrustLadder::fromArray()`,
  ou l'échelle par défaut, vérifiée à la construction du conteneur ; le magasin, la connexion et le préfixe des tables ;
  la source d'activité, le lot et l'horaire des évaluations ; la fabrique de verrous et sa durée de vie ; la clé et le
  privilège des pseudonymes ; les masqueurs de confiance de la modération et leur privilège.
- `TrustLadder`, `TrustLevels` et, avec une clé, `Pseudonyms` de `phil/trust-levels` comme services publics, sur
  l'horloge et le répartiteur d'événements de Symfony.
- `DbalTrustStore` et `DbalPseudonymStore` : le niveau de chaque membre et le porteur de chaque pseudonyme dans deux
  tables Doctrine DBAL sous un préfixe, des instants en UTC, des clés comparées octet par octet sur MySQL et MariaDB,
  une sauvegarde qui survit à une insertion concurrente, un premier enregistrement de pseudonyme qui reste, des lignes
  que le bundle n'a pas écrites refusées avec `StoredTrustUnreadable`.
- `TrustTables` et `TrustSchemaListener` : les tables décrites une seule fois et ajoutées au schéma que génère l'ORM
  pour leur connexion.
- `ActivitySourceInterface`, le port qui donne l'activité d'un membre et liste les membres, et `NoActivitySource`, sa
  valeur par défaut.
- `Evaluations` : un membre ou tous les membres page par page, avec un passage qui ne peut pas boucler sur une source
  qui ignore son curseur et qui ignore les membres que la bibliothèque refuse ; octrois, restrictions et levées ;
  chaque changement sous le verrou du membre.
- `MemberLocksInterface`, avec `SymfonyMemberLocks` — un verrou de symfony/lock par membre, nommé par une empreinte — et
  `NoMemberLocks` quand la fabrique de verrous manque.
- Les messages `EvaluateMember` et `EvaluateAllMembers`, qui ne portent que des identifiants, et leurs handlers : un
  message par membre sur le bus, ou chaque évaluation sur place sans bus.
- L'horaire `phil_trust_levels` de symfony/scheduler et la commande `phil:trust-levels:evaluate`.
- `TrustLevelsTrustedHiders` : les membres dont le niveau ouvre `hide_content` masquent un contenu dans
  phil/moderation-bundle, que la passe du compilateur pointe vers eux sauf si l'application a fixé son propre service.
- `TrustLevelsPrivacy`, avec phil/privacy-bundle et le magasin Doctrine : le module `trust_levels` exporte le niveau,
  la grâce et la fixation d'un membre sans qui l'a faite, les fixations qu'il a faites sans les membres visés, et ses
  pseudonymes ; son effacement, sous le verrou du membre et idempotent, supprime la ligne et les pseudonymes et fait
  nommer `[erased]` aux fixations que le membre a faites. `DbalTrustStore::pinsSetBy()`, `forget()` et `ERASED`,
  `DbalPseudonymStore::of()` et `forget()`.
- `TrustChangeNotifier`, avec phil/notifications-bundle : `trust_levels.raised` et `trust_levels.lowered`, déclarés aux
  notifications, sur le niveau atteint, avec des identifiants seulement — les niveaux, la raison, les privilèges ouverts
  ou fermés —, jamais le modérateur ni sa raison. Les options `privacy.enabled` et `notifications.enabled`.
- Chaque `INSERT` des magasins dans un point de sauvegarde, pour qu'un refus laisse la transaction de l'application en
  vie sur PostgreSQL.
- La recette Flex `recipe/0.1` : le bundle enregistré, sa configuration avec l'horaire actif, et la clé des pseudonymes
  lue dans `TRUST_PSEUDONYMS_KEY`.
- La suite d'intégration sur MySQL 8.4 et PostgreSQL 17 : les instants, une sauvegarde qui ne change rien, des clés à
  part par la casse et l'accent, la collation binaire sur MySQL, un pseudonyme enregistré deux fois dans une
  transaction, un membre exporté et effacé.
- La documentation dans `doc/` : installation, configuration, évaluations, stockage, modération et autres paquets,
  points d'extension, tests et référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
- Un banc d'essai des masqueurs de confiance, d'une évaluation et d'un passage sur 1 000 membres sur SQLite.
