<!-- phil-dev source-sha256=391b3acf53e53c491dcf78e5a99cf0507bcf9907df5600f11d7c64d19a79616e -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Laisser plusieurs personnes écrire une carte | Réserver chaque sujet avec `phil/edit-lock-bundle`, la carte comme ressource et l'identifiant du sujet comme partie, comme le montre [Utilisation](usage.md#plusieurs-rédacteurs) |
| Ranger une carte | Garder `MindMapJson::encode()`, ou `toArray()` dans une colonne JSON ; c'est la seule forme qui garde chaque identifiant et chaque repli |
| Lire un format à soi | Construire les sujets avec `Topic::normalizeText()` et les constructeurs de `Topic` et de `MindMap`, qui vérifient l'arbre |
| Mettre le canevas en page autrement | Changer les boîtes des nœuds que donne `CanvasExport::toCanvas()`, avec `withBox()`, ou bâtir un `Canvas` à partir de `MindMap::topics()` |
| Dessiner la carte en image | La dessiner à partir des sujets, et garder `OutlineHtml::render()` à côté comme son texte |
| Garder ses propres données sur un nœud du canevas | Appeler `withExtra()` sur lui, avec un nom comme `my-app:weight` |
