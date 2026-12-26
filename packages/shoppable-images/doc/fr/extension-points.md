<!-- phil-dev source-sha256=a83d06ae9356b6762cec481c9670bd42478982787b8156efb5ced3fbee9c0910 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Donner les produits d'une image | Implémentez `ProductCards` : un appel pour tous les SKU d'une image, un SKU laissé de côté n'est pas montré |
| Ajouter un produit au panier depuis sa carte | Donnez à sa `ProductCard` un `AddToCart` avec l'adresse et les champs du panier de l'application |
| Changer ou traduire les mots | Construisez `ShoppableImageLabels` et `EditorLabels` avec les traductions de l'application |
| Mettre en forme l'image et l'éditeur | Écrivez le CSS des classes `shoppable-image` et `shoppable-editor`, par-dessus les feuilles de style du paquet ou à leur place |
