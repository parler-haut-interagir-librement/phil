<!-- phil-dev source-sha256=40434e6fd39fb11d028dd7c3c6aa5f25f37461757ef125fe6660126f1eb4d29f -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/mind-map` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

### Sécurité

- Le type de document d'un fichier OPML ou FreeMind écrit en UTF-16 ou en UTF-32 est refusé aussi : il échappait au
  contrôle, qui cherche `<!DOCTYPE` dans les octets, et une entité de 100 ko nommée 5 000 fois donnait 500 Mo de
  texte.

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

## 0.1.2-alpha - 2026-12-22

### Modifié

- Exige `phil/ujo` 0.3, la version mineure publiée le 2026-12-18, et aucune plus ancienne.

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `MindMap` : un arbre de sujets sous une racine, toujours valide — identifiants uniques, au plus 64 niveaux et
  10 000 sujets — ; trouver les sujets, leurs parents et leurs profondeurs, les identifiants sous un sujet, un
  identifiant neuf, et ajouter, renommer, replier, déplacer et retirer des sujets par identifiant.
- `Topic` : une ligne de texte brut, son identifiant, ses enfants et s'il est replié ; `normalizeText()` pour ce qu'un
  rédacteur a tapé.
- `MindMapJson` : la forme rangée d'une carte, stricte, chaque identifiant et chaque repli gardés.
- `Opml`, `MarkdownOutline` et `Freeplane` : OPML 2.0, les plans Markdown de Markmap et les fichiers `.mm` de
  Freeplane et de FreeMind, lus et écrits avec leurs replis ; Freeplane garde ses identifiants.
- `UjoOutline` : une carte en document UJO d'un bloc de liste, et retour.
- `CanvasExport` : une carte mise en page comme un JSON Canvas, chaque niveau une colonne, les replis dans
  `mind-map:folded`.
- `OutlineHtml` : une carte en liste imbriquée qui se replie dans des `<details>`, lue au clavier et au lecteur d'écran
  sans script.
- `MindMapException`, `InvalidMindMap`, qui nomme l'endroit, et `UnknownTopic`.
- La cible de fuzz `mind-map-files`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
