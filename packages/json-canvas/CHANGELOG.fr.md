<!-- phil-dev source-sha256=5368d8218713f0ebf6d35dff7c10a4ea1a35d0db05ba2afceeb4e66d846c43bb -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/json-canvas` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `JsonCanvas` : lit un fichier `.canvas`, sur au plus 64 niveaux, et le réécrit dans l'ordre de la spécification,
  indenté par tabulations comme le fait Obsidian ou compact ; un fichier écrit par Obsidian ressort identique octet
  pour octet.
- `Canvas` : les nœuds dans l'ordre d'empilement et les arêtes, des identifiants uniques entre les deux et des arêtes
  vérifiées contre les nœuds ; `fromArray()` et `toArray()`, la recherche des nœuds et des arêtes, les nœuds d'un
  groupe, les limites, un nouvel identifiant, l'ajout, le remplacement et le retrait des nœuds et des arêtes, et
  l'ordre d'empilement des nœuds.
- `TextNode`, `FileNode`, `LinkNode` et `GroupNode`, sur la classe abstraite `Node`, et `UnknownNode` pour un
  nœud d'un type que le format ne définit pas, gardé tel que lu.
- `FileNode::hasConfinedPath()` et `LinkNode::isWebAddress()`, pour une application qui montre un canevas reçu.
- `Edge`, avec ses côtés, ses extrémités dessinées comme le dit le format quand elles ne sont pas fixées, sa couleur
  et son libellé.
- `Rectangle`, `Color`, `PresetColor`, `Side`, `EdgeEnd` et `BackgroundStyle`.
- Des champs d'extension sur le canevas, ses nœuds et ses arêtes : ceux qui sont lus sont gardés et réécrits ; ceux
  qu'une application ajoute sont nommés avec un préfixe.
- `JsonCanvasException` et `InvalidCanvas`, qui nomme le chemin du champ.
- La cible de fuzz `json-canvas-documents`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
