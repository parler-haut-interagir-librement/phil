<!-- phil-dev source-sha256=4c9ce6e77d874222f2842541fb87155f9fc9638006e6b37b053eeb6a72a7b35e -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Changer la taille, la marge ou le gris de la ligne | Passer `size`, `margin` et `grey` à `Watermarker` |
| Placer la ligne en haut de chaque page | Passer `Edge::Top` à `stamp()` |
| Écrire un autre texte que `nom · commande` | Construire la marque avec `Mark::of()` |
| Marquer dans un service de l'application | Injecter un seul `Watermarker` : il est immuable et ne garde rien d'un appel à l'autre |

Les classes sont finales ; `Watermarker` ne prend pas d'interface, puisqu'un PDF ne se lit que d'une façon. L'espace de
noms `Phil\PdfWatermark\Pdf` — l'analyseur, les filtres et l'écrivain — est interne et peut changer à toute version.

## Ce qu'il ne fait pas

- Il ne met pas à jour les métadonnées XMP du document, seulement son dictionnaire d'informations.
- Il ne garde pas un fichier PDF/A conforme : la police est l'Helvetica standard, non incorporée.
- Il ne marque pas un PDF chiffré, même un qui s'ouvre sans mot de passe.
- Il ne dessine ni image, ni texte en diagonale, ni code QR : une ligne de texte, le long d'un bord.
