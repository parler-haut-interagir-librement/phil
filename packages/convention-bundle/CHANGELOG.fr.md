<!-- phil-dev source-sha256=5a1dcf4f552f0df793277ea1df2ad6e4585f90765b7131a849053f06910a4fb7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/convention-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

**À la mise à niveau** : lancez la migration qu'écrit `doctrine:migrations:diff`, qui ajoute la table
`phil_convention_refunds`. Voir [De la 0.2 à la 0.3](UPGRADE.fr.md#de-la-02-à-la-03).

### Corrigé

- Le même remboursement reçu deux fois retirait une autre place de la commande, encore payée : phil/commerce-bundle
  annonce de nouveau un remboursement quand il en termine un qui avait été interrompu. L'identifiant de chaque
  remboursement traité est maintenant gardé, avec ses places, dans une seule transaction.

### Ajouté

- `Programme::refund()` : retire, une fois par remboursement, les places d'une commande qu'il a remboursées.
  `SessionRefunds` l'appelle.
- `PublishedSessions`, le port qui prévient l'endroit où les séances sont publiées qu'on en annule une. `Programme` le
  prend en dernier argument, facultatif.

### Modifié

- Accepte `phil/calendar-bundle` 0.6, la version mineure qu'ouvre sa branche principale, en plus de 0.5.
- **Rupture.** `ProgrammeStore` gagne `recordRefund()`, qu'un magasin à vous implémente.
- `Programme::cancelSession()` garde au calendrier l'événement d'une séance publiée, marqué annulé : les flux donnent le
  même `UID` avec `STATUS:CANCELLED` et un `SEQUENCE` plus haut, alors que l'événement restait comme si la séance avait
  toujours lieu. Appelez d'abord `ProgrammeCalendar::unpublish()` pour retirer plutôt l'événement. Voir
  [Le calendrier](doc/fr/programme.md#le-calendrier).
- Les dépendances de développement acceptent `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.8.

## 0.2.1-alpha - 2026-12-29

### Sécurité

- Refuse `phil/commerce-bundle` avant la 0.8 : sur MySQL et MariaDB, ces versions prenaient l'une pour l'autre deux
  commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Exige `phil/calendar-bundle` 0.5.0-alpha : les versions antérieures, où MySQL laissait un membre lire et effacer le
  calendrier d'un autre, ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-26

### Modifié

- Les dépendances de développement acceptent `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Sécurité

- **Rupture.** Les inscriptions se font toujours sous des verrous : `lock_factory: null` est refusé, et le conteneur
  ne se construit pas sans le service `lock.factory`, dont l'absence était passée sous silence. Deux personnes
  pouvaient prendre la dernière place, ou une personne deux places à la même heure. Configurez `framework.lock` avec
  un magasin que tous les serveurs partagent.

### Corrigé

- Un écouteur qui lève une exception n'empêche plus les autres événements du même changement de partir : à l'annulation
  d'une séance payée, une seule erreur cachait le `PaidSeatReleased` de toutes les places suivantes, et les
  remboursements dus avec eux. `Programme` envoie tous les événements, puis lève la première erreur.

## 0.1.1-alpha - 2026-12-22

### Sécurité

- Exige `phil/calendar-bundle` 0.4.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `Programme` : les salles et leurs tables, à un lieu de `phil/calendar-bundle` ou sans lieu ; les créneaux ; les
  séances dans un créneau et une salle, à 1 à 500 tables de `minSeats` à `maxSeats` joueurs, avec une langue BCP 47 ;
  salles et créneaux retirés une fois qu'aucune séance ne s'en sert ; séances annulées avec leurs inscriptions.
- Les inscriptions pour jouer ou pour mener une table : un joueur placé à la table demandée ou à celle qui a le moins
  de joueurs, sinon en liste d'attente ; un meneur à la table demandée ou à la première qui n'en a pas ; `withdraw()`
  donne la place libérée au premier en attente qui peut la prendre ; `seats()` et `programmeOf()`.
- Les conflits trouvés par `phil/reservation` : les tables d'une salle réservées par les séances des créneaux qui se
  chevauchent, une personne qui n'occupe qu'une place à la fois ; `ProgrammeConflict` et sa `ConflictReason` nomment
  les séances en cause.
- `ProgrammeCalendar` : une séance publiée comme événement de `phil/calendar-bundle` — les heures de son créneau, sa
  salle et son lieu, ses places comme capacité, les étiquettes configurées —, mise à jour ou dépubliée ; `draftOf()`.
- `Domain\Contract\ProgrammeStore`, avec `DbalProgrammeStore` sur quatre tables (`ProgrammeTables`, ajoutées au
  schéma que l'ORM génère par `ProgrammeSchemaListener`) et `InMemoryProgrammeStore` ; chaque changement dans une
  seule transaction.
- Les verrous de `symfony/lock`, exigé, avec une `LockFactory` : programmer une séance sous celui de la salle puis
  du créneau, retirer une salle sous celui de la salle, retirer un créneau sous celui du créneau, une inscription
  sous celui de la séance puis de la personne, un retrait sous celui de la séance puis de la personne qu'il place,
  une annulation sous celui de la séance ; tenus jusqu'à la validation de la transaction, pour que deux inscriptions
  au même moment ne prennent jamais toutes deux la dernière place, ni une séance programmée dans un créneau retiré au
  même moment.
- Les séances payantes : le `Fee` d'une séance, la place d'un joueur inscrite par la commande qui l'a payée,
  `paidBy()` ; avec `phil/commerce-bundle` enregistré, `SessionSellables` (type `convention_session`, rien de vendu
  une fois les tables pleines), `SessionPurchases` à `OrderPurchased` et `SessionRefunds` à `OrderRefunded`.
- Les événements signalés à un répartiteur PSR-14 une fois le changement validé : `PaidSeatReleased` quand une place
  payée est retirée ou sa séance annulée, `GameMasterWithdrew` quand un meneur quitte une table, qui reste ouverte.
- `ProgrammeImport` : la programmation d'une autre plateforme fusionnée sans rien écraser — salles et créneaux
  retrouvés ou ajoutés, séances reconnues par leur source, un `ImportReport` de ce qui est créé, inchangé, changé,
  manquant, refusé ou écarté ; `TabletopEventsReader` pour l'API de Tabletop.Events, avec une cible de fuzz.
- `FrabExport` : la programmation en horaire frab, `schedule.xml` ou sa forme JSON du schéma C3VOC ; les meneurs nommés
  seulement par les `PublicNames` de l'application.
- La configuration `store`, `connection`, `clock`, `lock_factory`, `public_names`, `commerce` (`tax_category`) et
  `calendar` (`enabled`, `tags`).
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Les dépendances de développement prennent `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune
  plus ancienne.
