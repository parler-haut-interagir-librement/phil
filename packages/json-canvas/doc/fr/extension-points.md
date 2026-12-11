<!-- phil-dev source-sha256=33d04175dd4b622d9b89e8a091a2e9df4aafdf97d76d577430587dd689094d82 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder vos propres données dans un canevas | Appelez `withExtra()` sur le canevas, un nœud ou une arête, avec un nom tel que `mind-map:folded` |
| Lire les données d'une autre application | Lisez le tableau `extra` du canevas, du nœud ou de l'arête, qui garde tout champ que le format ne définit pas |
| Traiter un type de nœud à vous | Lisez-le comme un `UnknownNode`, par son `type()` et ses champs `extra` ; il est réécrit tel qu'il a été lu |
| Montrer les fichiers des nœuds de fichier | Résolvez vous-même leurs chemins, seulement ceux dont `hasConfinedPath()` est vrai, dans le dossier du canevas |
| Convertir le Markdown des nœuds de texte en HTML ou en UJO | Passez `TextNode::$text` à votre convertisseur, tel que `phil/markup` avec `MarkupFormat::Markdown` |
