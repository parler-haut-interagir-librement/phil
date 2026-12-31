<!-- phil-dev source-sha256=52f0ad338474698da9121b34fdc4efc6e6f24d3491317643da8a8fe4f205c344 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/booking-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Sécurité

- Supprime les noms, les adresses et les notes des rendez-vous d'une personne quand `phil/reservation-bundle`, depuis sa
  0.3.0-alpha, l'efface comme titulaire. Les deux bundles passent sans ordre fixé : effacé d'abord, le titulaire aurait
  laissé des rendez-vous qu'aucune demande ne trouve par l'identifiant.

### Modifié

- Exige `phil/reservation-bundle` 0.3, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Les dépendances de développement acceptent `phil/forms-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.5.
- Les dépendances de développement acceptent `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.8.

## 0.2.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; elle s'arrête si deux d'entre elles ne diffèrent que par des
espaces finales. Voir [Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01). Sur PostgreSQL, il n'y
a rien à exécuter.

### Modifié

- Les dépendances de développement demandent `phil/commerce-bundle` 0.8, qui distingue sur MySQL et MariaDB deux commandes
  dont les numéros diffèrent par la casse.

### Sécurité

- Sur MySQL et MariaDB, `ann` ne lit plus les forfaits d'`Ann`, exporter ou effacer l'une ne prend plus les rendez-vous
  de l'autre, ni ceux de `josé@example.org` pour `jose@example.org`, et un forfait payé sous la référence `pi_A` se vend
  même après `pi_a` : ces colonnes ne fixaient aucune collation, si bien qu'elles ignoraient la casse et les accents.
  `BinaryKeysListener` leur donne `utf8mb4_bin`.
- Ce qui est à un titulaire n'est jamais lu ni enlevé sous un identifiant qui ne diffère que par des espaces finales,
  que `utf8mb4_bin` ignore ; vendre la seconde de deux références qui diffèrent ainsi lève la
  `UniqueConstraintViolationException` de Doctrine.
- Demande `phil/reservation-bundle` 0.2, et n'accepte plus les versions antérieures, où, sur MySQL et MariaDB, les
  réservations d'`Ann` étaient trouvées pour le titulaire `ann`. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-stored-value-bundle` avant la 0.4 : sur MySQL et MariaDB, `ann` dépensait le crédit en magasin
  de `Ann`. Exécutez sa migration sur MySQL et MariaDB.

## 0.1.0-alpha - 2026-12-26

### Ajouté

- La page de réservation, `phil_booking.page` : les départs libres semaine par semaine, le formulaire, et la page signée
  du rendez-vous avec son fichier iCalendar, son déplacement et son annulation avec un motif, en anglais et en français.
- L'élément `<phil-booking>`, qui montre la page dans les sites nommés par `embed_origins`.
- `Invitations` : des liens privés avec une expiration et un nombre d'usages, et des heures proposées à une personne.
- Les dépôts par le port `AppointmentDeposits` : le départ est retenu tant que le dépôt n'est pas payé.
- `SessionPackages` : des séances payées d'avance, sur `phil/commerce-stored-value-bundle`.
- Les questions d'un type par `phil/forms-bundle`, les annulations comptées dans `phil/analytics-bundle`, et l'export et
  l'effacement de `phil/privacy-bundle`.
- La commande `phil:booking:purge`, les événements `AppointmentBooked` et `AppointmentCancelled`, et une limite de
  réservations par réseau.
- Le port `AwayPeriods` : les absences et les jours fériés ne sont ni listés ni réservés.
- Un départ hors du pas du type est refusé par `book()`, `hold()` et `reschedule()`.
- `AppointmentType` et `CancellationPolicy` : la ressource d'un type, les durées qu'il offre, le pas des départs
  qu'il liste (sa durée par défaut), son préavis, ses frais d'annulation tardive et d'absence, et si un rendez-vous
  réservé peut être déplacé.
- `AppointmentTypes` : les types offerts, lus dans `phil_booking.appointment_types`.
- `Appointments` : départs libres, réservation et retenue pour une durée offerte, déplacement avant le préavis,
  annulation avec les frais tardifs passé celui-ci, et absences avec leurs frais, le tout par `Reservations` de
  `phil/reservation-bundle`.
- Le port `AppointmentCharges` et `Charge`, avec sa clé d'idempotence ; une annulation par l'organisateur et une
  retenue ne sont jamais facturées.
- `RoomShortage` et `Shortage` : les salles qu'un programme de séances demande, et les plages où il en manque, avec
  les séances qui les touchent.
- `RoomOccupancy` et `RoomTime` : le temps où chaque salle est prise, les chevauchements comptés une fois, avec la
  durée propre de chaque engagement.
- `BookingException`, `InvalidDefinition` et `AppointmentRefused`.
- La configuration `charges` et `appointment_types`, avec le `step` de chaque type, et les services `Appointments` et
  `AppointmentTypes`.
- La cible de fuzz `booking-planning`.
- La recette Flex `recipe/0.1` : le bundle inscrit, la page de réservation active sans aucun type, ses routes sous
  `/booking`.
