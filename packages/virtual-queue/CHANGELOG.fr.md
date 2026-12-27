<!-- phil-dev source-sha256=60ffac49e22f2ce576b67d0b7b05ffe01df17d0d5ddabca260aeb0a1c1da7108 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/virtual-queue` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `Line::stepBack()` : un visiteur qui a besoin de plus de temps passe derrière les groupes suivants, autant qu'il le
  demande, et garde son billet et son numéro, qu'il attende ou qu'il soit déjà appelé. `QueuePolicy::$maxStepsBack`, 1
  par défaut, borne le nombre de fois ; `Ticket::$stepsBack` les compte.
- `DailyFigures` et `DayFigures` : pour chaque jour, les billets servis, manqués et partis, la part des absents et les
  attentes réelles, avec un export CSV. Ils ne nomment ni billet ni visiteur.

### Modifié

- `LineCodec` écrit la version 2 d'une file stockée, avec les reculs, et lit encore la version 1. Les versions du paquet
  d'avant celle-ci ne lisent pas la version 2 : mettez à jour chaque serveur avant qu'une file soit enregistrée.
- `Line::tickets()`, `withStatus()` et `restore()` suivent l'ordre d'appel, qui est celui des numéros, sauf pour les
  billets qui ont reculé.

## 0.1.1-alpha - 2026-12-22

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
