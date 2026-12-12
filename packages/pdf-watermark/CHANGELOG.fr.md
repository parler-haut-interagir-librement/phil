<!-- phil-dev source-sha256=7f7e6412ab0a19c86ea6779588a6c3e03d89aad62f0d1d8dbd4d7a68d0c437d1 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/pdf-watermark` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `Watermarker::stamp()` : une ligne de texte gris le long du bas ou du haut de chaque page, par une mise à jour
  incrémentale qui laisse les octets d'origine tels quels ; le même PDF et la même marque donnent les mêmes octets.
- La ligne est un artefact de pagination, laissé de côté par les lecteurs d'écran ; elle suit la zone de recadrage et la
  rotation de la page, et s'ajoute au contenu et aux ressources de chaque page sans en retirer.
- La marque dans les informations du document, sous `/Watermark`, en UTF-16, et la police en Windows-1252 sur la page.
- `Mark::of()` et `Mark::forBuyer()` : de 1 à 200 caractères UTF-8, espaces réduites, aucun caractère de contrôle.
- `Edge`, et la taille (5 à 12 points), la marge (0 à 144 points) et le gris (0 à 1) de `Watermarker`.
- Un analyseur en PHP pur des tables de références croisées classiques, des flux de références croisées avec
  prédicteurs PNG, des fichiers hybrides et des flux d'objets, borné en profondeur, en taille, en sections et en pages ;
  `UnreadablePdf` pour un fichier chiffré, abîmé ou vide,
  chiffré dès que la remorque d'une seule de ses mises à jour nomme `/Encrypt`.
- `Watermarker::check()` : les mêmes refus que `stamp()`, pour un PDF vérifié à son téléversement.
- La cible de fuzzing `pdf-stamp`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
