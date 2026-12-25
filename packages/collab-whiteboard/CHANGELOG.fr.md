<!-- phil-dev source-sha256=011f63fb395145cca9ffd9e6991888b1e1bdda65577f33236d89c92ab917e5a9 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/collab-whiteboard` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Corrigé

- `MercureWhiteboardUpdates::subscribeUrl()` s'abonne par `match` à un hub Mercure 1.0, le réglage par défaut de
  symfony/mercure 0.10, et par `topic` à un hub 0.x seulement. Elle écrivait toujours `topic`, qu'un hub 1.0 ne prend
  pas : aucun changement, pointeur laser ni vue du présentateur
  n'arrivait aux participants.

### Sécurité

- Le type de document d'un export SVG écrit en UTF-16 ou en UTF-32 est refusé aussi : il échappait au contrôle, qui
  cherche `<!DOCTYPE` dans les octets, et une entité de 100 ko nommée 5 000 fois donnait 500 Mo de texte.

## 0.1.1-alpha - 2026-12-22

### Modifié

- Exige `phil/svg-sanitizer` 0.2, la version mineure publiée le 2026-12-18, et aucune plus ancienne.

## 0.1.0-alpha - 2026-12-15

### Ajouté

- `Scene` : les cartes et les arêtes d'un JSON Canvas et les traits d'encre par-dessus, identifiants uniques entre les
  trois ; recherche, ajout, déplacement, effacement et réempilement, les limites du tableau, un identifiant neuf, et un
  effacement complet qui garde les champs des autres applications.
- `Stroke`, `StrokeKind` et `Point` : traits à main levée, lignes, flèches, rectangles et ellipses, avec la largeur du
  crayon et une couleur, gardés dans le champ `collab-whiteboard:strokes` du canevas.
- `WhiteboardFile` : lit et écrit un tableau en fichier `.canvas` ; un canevas sans encre est réécrit tel qu'il a été
  lu.
- `Limits` : éléments, points, texte, coordonnées, largeur du crayon, octets du tableau et d'une opération, vérifiés à
  chaque lecture de fichier et après chaque opération.
- Les opérations `DrawStroke`, `PlaceNode`, `UpdateNode`, `Connect`, `UpdateEdge`, `Move`, `Erase`, `Restack` et
  `Clear`, lues du JSON par `Operations` dans les limites, et `ReplaceScene` pour une importation.
- `Collaboration` : rôles d'observateur, d'éditeur et d'animateur ; chaque opération appliquée au tableau le plus
  récent, vérifiée et enregistrée sous la version suivante, de nouveau jusqu'à cinq fois quand une autre a été
  enregistrée entre-temps ; le pointeur laser et la vue du présentateur, une fois ou en continu, jamais gardés.
- `WhiteboardStore` et `InMemoryWhiteboardStore`, qui ne gardent un tableau que si sa version enregistrée est la
  précédente.
- `WhiteboardUpdates` et `MercureWhiteboardUpdates` : mises à jour privées sur un sujet par tableau, et l'adresse
  d'abonnement.
- `SvgExport` : une image SVG du tableau passée par `phil/svg-sanitizer`, son texte montré tel qu'écrit, colorée par
  une `Palette` ; le tableau porté dans ses métadonnées et relu sans réseau, type de document ni entités.
- `PngScene` : un tableau porté dans une image PNG de lui-même, dans un bloc iTXt, le CRC de chaque bloc vérifié à la
  lecture.
- `CollabWhiteboardException`, `InvalidWhiteboard`, `AccessDenied` et `WhiteboardBusy`.
- Les cibles de fuzz `collab-whiteboard-operations` et `collab-whiteboard-png`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
