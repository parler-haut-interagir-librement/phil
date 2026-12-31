<!-- phil-dev source-sha256=53fa6574243d0537946d553447a841aeb837937f3767398e572a2c5490ebfb60 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/migration` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `PendingAnnouncements`, où attendent les annonces d'une exécution échouée, et `DbalPendingAnnouncements`, qui les garde
  dans la base de données migrée, dans une table qui n'existe que pendant que quelque chose attend.
- `Announcements::releases()` donne ce qu'annonce chaque migration, et `Release::joining()` fait une version de plusieurs.
- La documentation dit pourquoi une migration qui crée, change ou supprime une table sur MySQL déclare qu'elle n'est pas
  transactionnelle ([Changer une table sur MySQL](doc/fr/integration.md#changer-une-table-sur-mysql)).

### Modifié

- `AnnouncingMigrator` prend un `PendingAnnouncements` en quatrième argument, puis, au besoin, un journaliseur et le
  comparateur de versions de l'application.
- `doctrine/dbal` 4.6 est exigé.

### Corrigé

- Une exécution qui échoue n'annonce plus rien. Les migrations qu'elle laisse en place sont annoncées avec celles de la
  prochaine exécution vers le haut qui réussit, en une seule fois, dans l'ordre des versions, chacune une fois même si elle
  a été exécutée de nouveau. Une migration annulée depuis n'est plus annoncée.

## 0.1.3-alpha - 2026-12-31

### Corrigé

- Un message qu'un transport refuse ne fait plus perdre les suivants de son canal : `Announcer` continue, et journalise
  une erreur par canal, qui dit combien de messages manquent, sur combien, et pourquoi.

## 0.1.2-alpha - 2026-12-29

### Modifié

- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`doctrine/dbal` 4.6).
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- `Release::notesIn()` et `Release::newsIn()` donnent à une région ce qui est écrit dans sa langue : un canal en `fr_CA`
  n'annonçait rien d'une note écrite en `fr` seulement. Une note écrite dans les deux garde ses mots pour la région. Un
  canal muet jusqu'ici se met à annoncer ; à côté d'un canal en `fr` sur le même transport, il annonce la même note une
  deuxième fois.

## 0.1.1-alpha - 2026-11-18

Une note qu'apportent plusieurs migrations d'une exécution est annoncée une fois. Voyez [Ce qu'annonce une
exécution](doc/fr/reference.md#ce-quannonce-une-exécution).

### Corrigé

- `Release::notesIn()` donne chaque note une fois, là où elle vient en premier : une note qu'apportent deux migrations
  de l'exécution, comme `* Libraries updated.` ajoutée par une aide de l'application, n'est plus annoncée deux fois. Les
  notes sont comparées sans les espaces autour d'elles, locale par locale ; les autres notes gardent leur ordre.
- `Release::newsIn()` donne chaque nouvelle une fois de la même façon, quand son titre, ses lignes, chacune sans les
  espaces autour d'elle, et son adresse sont les mêmes.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `AnnouncingMigration`, l'interface `Announcing` et le trait `Announces` : `note()` et `news()` dans une migration.
- `Announcements`, gardées par migration jusqu'à la fin de l'exécution, `Release`, `News`, `InvalidAnnouncement` et
  `AnnouncementsMissing`.
- `Channel` et `Content` : un transport, une locale, les notes ou les nouvelles, des titres numérotés avec `{counter}`,
  des messages coupés à une longueur.
- `Announcer`, `Publisher` et `ChatterPublisher` ; un canal qui échoue est journalisé et les autres sont quand même
  avisés.
- `AnnouncingMigrationFactory`, qui donne les annonces à chaque migration `Announcing`.
- `AnnouncingMigrator`, qui annonce une exécution une fois terminée : rien pour un essai à blanc, ni pour une exécution
  échouée qui était tout ou rien ; les migrations qui restent pour une exécution échouée qui ne l'était pas.
- La documentation dans `doc/`, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
