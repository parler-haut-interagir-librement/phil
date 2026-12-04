<!-- phil-dev source-sha256=b171a7dd9a2ab9c730fcd1c123057a3ed66c547d051cfc8a832ebc646961798e -->
# Twig

`barcode()`, une fonction et un filtre, dessine le code d'un texte dans une symbologie, `ean13` par défaut, en SVG
intégré :

```twig
{{ barcode('4006381333931') }}
{{ product.isbn|barcode('isbn13', {module_width: 0.264, title: product.title}) }}
{{ barcode('(01)09506000134352(10)' ~ lot, 'gs1-128', {text: false}) }}
```

Les symbologies sont `ean13`, `ean8`, `upca`, `upce`, `isbn10`, `isbn13`, `code128` et `gs1-128` ; leurs données sont
décrites dans la documentation de phil/barcode sur les codes. Les options remplacent celles de la configuration pour ce
code :

| Option | Ce qu'elle règle |
|---|---|
| `module_width` | La largeur de la barre la plus étroite, en millimètres. |
| `bar_height` | La hauteur des barres, en millimètres. |
| `quiet_zone` | Les modules clairs de chaque côté. |
| `text` | Si la légende est dessinée. |
| `font_size` | La hauteur de la légende, en millimètres. |
| `dark`, `light` | Les couleurs, `#rrggbb`. |
| `title` | Ce qu'annoncent les lecteurs d'écran ; par défaut, la symbologie et la légende, `EAN-13 4006381333931`. |

Le SVG est construit par la bibliothèque : dimensionné en millimètres pour l'impression, avec `role="img"` et un
`<title>`, chaque texte qu'il contient échappé pour XML. Twig l'affiche tel quel. Des données qui ne conviennent pas à
la symbologie lèvent l'`InvalidBarcode` de phil/barcode, et une option inconnue ou hors de sa plage son
`InvalidOption`, tous deux enveloppés dans le `RuntimeError` de Twig.

Avant d'imprimer une planche d'étiquettes, le `LabelFit` de phil/barcode vérifie qu'un code tient dans son étiquette et
se lira.
