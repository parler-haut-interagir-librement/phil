<!-- phil-dev source-sha256=5b7f8b5fc29c89e979cb5452cfcd1f642fe076bf1e8092561bae52df0dfd24fb -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/pdf-watermark` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha : le lecteur refuse les flux à prédicteur PNG qui finissent par une ligne
incomplète, les fichiers dont les sections de références croisées donnent ensemble plus de 500 000 entrées, et les
objets numérotés au-delà de 8 388 607, tous cas qu'il lisait.

### Sécurité

- Un flux à prédicteur PNG n'est décodé que par lignes entières, la dernière comprise, si bien que ses octets décodés
  restent sous ses octets décompressés : la largeur d'une ligne venait de `/Columns`, `/Colors` et
  `/BitsPerComponent` seuls, jusqu'à 8 Gio, et la première ligne était allouée à cette largeur pour deux octets de
  données.
- Les entrées de références croisées de toutes les sections d'un fichier, tables classiques et flux confondus,
  partagent un budget de 500 000, compté avant qu'aucune entrée soit gardée. Un flux de références croisées à lignes
  d'un octet gardait un tableau PHP par ligne, quelque 220 Mio le million, que ni la limite de décompression ni celle
  des pages ne bornait.

### Corrigé

- Une `/Length` de flux ou un numéro d'objet de plus de chiffres qu'un entier n'en tient donnait une `TypeError` au
  lieu d'`UnreadablePdf` : une longueur qui dépasse la fin du fichier est maintenant cherchée à son `endstream`, et un
  objet numéroté au-delà de 8 388 607, le plus haut que permet PDF 1.7, dans une section de références croisées ou par
  la `/Size` de la remorque, est refusé.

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
