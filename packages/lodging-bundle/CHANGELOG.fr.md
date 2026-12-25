<!-- phil-dev source-sha256=49bd929b2375b37a155354478f64ae6ff5ce1fe5170608985c5f98b59e9c93b5 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/lodging-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.1.0-alpha - 2026-12-16

### Ajouté

- `PhilLodgingBundle` et sa configuration `phil_lodging` : le stockage, la connexion et le préfixe des tables,
  l'inventaire des chambres, les besoins demandés et les colocataires permis, le délai et l'horaire de la purge,
  l'export et l'effacement des demandes de vie privée ; une valeur fautive arrête la construction du conteneur.
- `Lodging` comme service public : un événement ouvert avec son dernier jour, des séjours inscrits selon la politique
  de saisie et retirés, un lit donné à la main ou repris, un plan pour les invités sans lit, la liste d'hébergement et
  la liste du responsable, les chambres d'un bloc libérées, la purge des événements terminés.
- `StayDates`, des nuits en dates sans heure, de 1 à 60, et `Stay` : des besoins de la liste fermée `LodgingNeed`,
  jusqu'à 10 colocataires et 20 chambres préférées, aucun texte libre ; `IntakePolicy` refuse un besoin non demandé ou
  des colocataires au-delà de la limite.
- `Room`, `Bed` et `BedKind` : chaque lit une ressource de `phil/reservation`, un lit double partagé seulement par des
  invités qui se sont demandés ; `BedBoard` donne chaque raison de refuser un lit, dans `BedUnavailable`.
- `LodgingPlanner`, sur `phil/assignment` : les invités qui se sont demandés dans la même chambre, des chambres qui
  répondent aux besoins, les préférées d'abord, les lits du bas pour les invités qui ne peuvent pas grimper, chaque
  invité laissé de côté avec une raison ; la même graine donne le même plan.
- `RoomBlock` : les chambres d'un bloc d'hôtel où personne ne dort retournent à l'hôtel dès sa date de libération, et
  le plan les laisse de côté.
- `RoomingList` : une liste réduite — chambre, lit, invité, nuits — pour les hôtes et l'hôtel, et une liste avec les
  besoins auxquels chaque chambre doit répondre pour le responsable, jamais leur raison ni qui a demandé qui.
- La purge de chaque séjour et de chaque lit un nombre fixe de jours après l'événement : le message `PurgeEndedEvents`
  et son gestionnaire, l'horaire `phil_lodging` de symfony/scheduler, la commande `phil:lodging:purge`.
- `DbalLodgingStore`, `LodgingTables` et `LodgingSchemaListener` : trois tables Doctrine DBAL sous un préfixe, des
  dates sans heure, des identifiants comparés octet par octet sur MySQL et MariaDB, un enregistrement qui survit à une
  insertion concurrente, les lignes que le bundle n'a pas écrites refusées avec `StoredLodgingUnreadable` ; les tables
  ajoutées au schéma que génère l'ORM. `InMemoryLodgingStore` et `InMemoryRoomInventory` pour les tests.
- `LodgingPrivacy`, avec phil/privacy-bundle et le stockage Doctrine : le module `lodging` exporte les séjours et les
  lits d'un invité, jamais qui l'a demandé, et son effacement, idempotent, les supprime dans chaque événement.
- Le contrat d'un stockage, `tests/Contract/LodgingStoreTestCase.php`, exécuté en mémoire, sur SQLite, MySQL 8.4 et
  PostgreSQL 17.
- La documentation dans `doc/` : installation, configuration, séjours, lits, vie privée, points d'extension, tests et
  référence.
- La recette Flex dans `recipe/0.1` : le bundle inscrit et `config/packages/phil_lodging.yaml`, son inventaire et ses
  besoins en commentaire.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
