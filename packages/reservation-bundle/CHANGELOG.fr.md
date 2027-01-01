<!-- phil-dev source-sha256=f744dc5f2a672ca347d31116b8a775094f49bea06d5a1c2b2899fca501b0470a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/reservation-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

**À la mise à niveau :** si l'application avait enregistré son propre exportateur ou effaceur sous le nom de module
`reservations`, retirez-le : phil/privacy-bundle refuse deux modules du même nom.

### Sécurité

- Avec `phil/privacy-bundle` 0.6.4 ou plus récent, les réservations d'un titulaire font partie de ses demandes d'accès
  et d'effacement ; elles manquaient aux deux, et un effacement déclaré fait laissait l'identifiant du titulaire sur
  chaque réservation. L'effacement retire le titulaire ; les réservations restent, et gardent leurs unités. Voir
  [Données personnelles](doc/fr/reservations.md#données-personnelles).
- Refuse `phil/booking-bundle` avant la 0.2.1-alpha quand il est installé : il trouve les rendez-vous d'une personne par
  le titulaire de leurs réservations, et ne trouverait plus ceux dont le titulaire a été effacé d'abord.

### Ajouté

- Le port `ResourceHours` : un service dont il est l'alias donne les heures qu'une ressource a vraiment — moins ses
  absences, ses jours fériés —, et `Reservations` décide par elles `check()`, `hold()`, `book()`, `reschedule()`, une
  retenue expirée et `slots()`, sous le verrou de la ressource pour chaque demande qui prend des unités. Sans lui, rien ne
  change.
- `BookableResource::bookable()` reçoit les heures par lesquelles décider, au lieu des siennes.
- L'événement `HolderErasing`, émis avant que le titulaire soit retiré, pour ce que l'application garde à côté d'une
  réservation.
- Le port `HolderReservations`, qui lit toutes les réservations d'un titulaire.

### Modifié

- Les exigences de développement acceptent `phil/calendar-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, en plus de 0.5.

## 0.2.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.1](doc/fr/installation.md#mise-à-niveau-depuis-01). Sur PostgreSQL, il n'y a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, une requête de l'application pour les réservations du titulaire `ann` ne trouve, n'exporte ni
  n'efface plus celles d'`Ann` : `holder` ne fixait aucune collation, si bien qu'elle ignorait la casse et les accents.
  `BinaryKeysListener` lui donne `utf8mb4_bin`.
- Refuse `phil/calendar-bundle` avant la 0.5.0-alpha quand il est installé, où MySQL laissait un membre lire et effacer
  le calendrier d'un autre ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/calendar-bundle` 0.4, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.

### Corrigé

- Une option et la portée des rappels durent le temps prévu autour d'un changement d'heure, quand l'horloge est dans un
  fuseau qui en a un : l'écart était d'une heure.

## 0.1.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement acceptent `phil/calendar-bundle` 0.2 et `phil/recurrence-bundle` 0.2, les versions
  mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de ces
  bundles.
- Exige la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `symfony/polyfill-php86`
  1.43, `symfony/translation-contracts` 3.8), et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4,
  `doctrine/persistence` 4.2, `symfony/event-dispatcher-contracts` 3.8).
- Les dépendances de développement prennent `phil/calendar-bundle` 0.3, la version mineure publiée le 2026-12-15, et
  aucune plus ancienne.

### Sécurité

- Exige `symfony/form` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616`.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `BookableResource`, mappée sur `phil_reservation_resource` : le nom, la capacité, le fuseau horaire, les battements
  qui s'additionnent entre voisins, les règles, les heures hebdomadaires et les jours de fermeture, les rappels, le
  délai de retenue et l'activité, chaque valeur vérifiée par les types propres à `phil/reservation` ; `bookable()` et
  `reminderSchedule()` donnent les objets de la bibliothèque. Une salle, une table ou une personne en est une.
- `Reservation`, mappée sur `phil_reservation` : la plage et la création dans des colonnes `datetime_utc_immutable`,
  lues sur l'horloge de la ressource, la quantité, l'identifiant du titulaire — une adresse courriel refusée —,
  `ReservationStatus` (retenue, confirmée, annulée, échue), l'échéance de la retenue, le dernier rappel envoyé et la
  version ; `InvalidReservation`.
- Les ports `ResourceRepository` et `ReservationRepository` et leurs adaptateurs Doctrine, qui trient par le
  `SortDirection` de PHP et comparent les moments en UTC ; `exclusively()` exécute une demande dans une transaction qui
  met d'abord à jour la ligne de la ressource, et laisse le gestionnaire d'entités ouvert sur un refus.
- `Reservations` : `check()`, `hold()`, `book()`, `confirm()` (une retenue échue vérifiée de nouveau, son préavis compté
  à partir du moment où elle a été faite), `reschedule()`, `cancel()`, `slots()` et `expireHolds()` ;
  `ReservationRefused` avec sa décision et `NotFound` ; les événements `ReservationHeld`, `ReservationConfirmed`,
  `ReservationRescheduled`, `ReservationCancelled` et `ReservationExpired`, qui ne portent que des identifiants, par un
  répartiteur PSR-14.
- `Reminders` avec le port `ReminderSender`, un rappel inscrit avant d'être envoyé ; `MessengerReminderSender` et le
  message `SendReservationReminder`.
- `ReservationType` sur `ReservationDraft`, dont les raisons deviennent des erreurs du formulaire, et
  `ViolationMessages`, avec les messages du domaine `phil_reservation` en anglais et en français.
- `phil:reservation:expire-holds` et `phil:reservation:send-reminders`.
- `ReservationItems`, les réservations confirmées dans les vues de `phil/calendar-bundle`, titrées et étiquetées avec
  leur ressource.
- La configuration `phil_reservation` : `batch` et `calendar`.
- La suite d'intégration sur MySQL 8.4 et PostgreSQL 17 : le mapping, les requêtes, la version, la cascade, les
  battements entre voisins, et des demandes dans des processus distincts en course pour la dernière unité.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, ses valeurs par défaut n'exigeant aucun fichier de
  configuration.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README, avec le verrou sur chaque base de données,
  une contrainte d'exclusion PostgreSQL facultative, et les usages construits sur le bundle.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
