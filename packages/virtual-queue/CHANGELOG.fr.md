<!-- phil-dev source-sha256=792852bb7dc5fcdb8d79dcee470e59f11dc7c52c07b61655bead9351778e7522 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/virtual-queue` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Corrigé

- Un visiteur appelé a tout le temps prévu pour se présenter autour d'un changement d'heure, quand l'horloge est dans un
  fuseau qui en a un : l'écart était d'une heure.

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `QueuePolicy` : les règles d'une file — capacité, taille des groupes, fenêtre de retour, remises en file, temps de
  service, fenêtre de mesure du débit, rappels et groupes d'embarquement —, chaque réglage vérifié selon sa plage.
- `Ticket` et `TicketStatus` : une place dans une file, en attente, appelée, servie, manquée ou partie, avec son numéro,
  son groupe de visiteurs, son groupe d'embarquement et ses heures, vérifiés pour qu'ils concordent.
- `Line` : l'arrivée avec les motifs de `Refusal` (fermée, pleine, taille du groupe, doublon), les appels par places
  dans l'ordre ou en comblant les places, les appels hors tour, les groupes d'embarquement ouverts l'un après l'autre,
  le service, le départ, une fenêtre de retour après laquelle un billet appelé est manqué, les remises en file avec le
  numéro du billet, la place d'un billet et une version pour l'enregistrement.
- `Estimate` et `EstimateBasis` : l'attente d'un billet, d'après le rythme mesuré sur la fenêtre de mesure du débit ou
  d'après le temps de service configuré, et les rappels dus selon la position ou l'attente estimée.
- `TicketCode` : des codes aléatoires courts pour suivre un billet sans compte, normalisés quand ils sont tapés.
- `LineCodec` : une file en JSON versionné, décodée dans une limite de taille et de profondeur.
- Les exceptions `InvalidPolicy`, `InvalidInput`, `InvalidTransition`, `JoinRefused` et `InvalidEncoding`, sous
  `VirtualQueueExceptionInterface`.
- La cible de fuzzing du codec, et le banc d'essai d'une file de 5 000 billets.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
