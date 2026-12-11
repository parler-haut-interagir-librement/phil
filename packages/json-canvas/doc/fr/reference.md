<!-- phil-dev source-sha256=686c453f26820f34f01533cbba45e6d9da8de4bffcfbd0562d3f0c4ade287696 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `JsonCanvas` | Lit un fichier `.canvas` en `Canvas` et le réécrit, indenté par tabulations ou compact. |
| `Canvas` | Les nœuds dans l'ordre d'empilement et les arêtes, toujours valides ; les trouver, les éditer, changer leur empilement. |
| `Node\Node` | Ce que tout nœud a : un identifiant, un `Rectangle`, une couleur et ses champs d'extension. |
| `Node\TextNode` | Un nœud de texte en Markdown. |
| `Node\FileNode` | Un nœud qui montre un fichier par son chemin, avec un sous-chemin facultatif, et si ce chemin est confiné. |
| `Node\LinkNode` | Un nœud qui montre une page web, et si son adresse est en http ou en https. |
| `Node\GroupNode` | Un cadre autour des nœuds qu'il contient, avec un libellé et une image de fond. |
| `Node\UnknownNode` | Un nœud d'un type que le format ne définit pas, gardé avec ses champs tels que lus. |
| `Edge` | Une ligne d'un nœud à un autre, ses côtés, ses extrémités, sa couleur et son libellé. |
| `Rectangle` | Une position et une taille en pixels du canevas ; inclusion, union et déplacement. |
| `Color` | Une couleur prédéfinie ou hexadécimale, rien d'autre. |
| `PresetColor` | Les six couleurs prédéfinies du format : rouge, orange, jaune, vert, cyan et violet. |
| `Side` | Le côté d'un nœud auquel une arête s'attache. |
| `EdgeEnd` | Pas de flèche, ou une flèche. |
| `BackgroundStyle` | Couvrir, garder les proportions ou répéter, pour le fond d'un groupe. |
| `Exception\JsonCanvasException` | Toute exception que la bibliothèque lance. |
| `Exception\InvalidCanvas` | Un canevas qui enfreint le format, avec le chemin du champ et la raison. |
