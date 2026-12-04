<!-- phil-dev source-sha256=a1e17b3c32a7f5de6957f3dca35b829fd754dfb12e0501a8c45818b170d6da61 -->
# Rendu

## SVG

`Render\SvgRenderer` dessine un `Barcode` comme une image SVG autonome dimensionnée en millimètres, pour l'impression :

- un fond clair avec les zones de silence ;
- chaque suite sombre de modules est un rectangle aux bords nets ;
- les barres de garde de la famille EAN/UPC descendent dans la légende, et le premier et le dernier chiffre d'un UPC-A
  sont à l'extérieur ;
- la légende dans une police à chasse fixe, et la ligne `ISBN` d'un livre au-dessus des barres ;
- `role="img"` et un `<title>` qu'annoncent les lecteurs d'écran, la description du code sauf si un titre est donné.

Chaque texte qu'il écrit est échappé pour XML, ses caractères de contrôle remplacés par des espaces.

```php
use Phil\Barcode\Barcode;
use Phil\Barcode\Render\RenderOptions;
use Phil\Barcode\Render\SvgRenderer;
use Phil\Barcode\Symbology;

$svg = new SvgRenderer(new RenderOptions(moduleWidth: 0.264, dark: '#1a1a1a'))
    ->render(Barcode::of(Symbology::Ean13, '4006381333931'), 'Rice, 1 kg');
```

`RenderOptions` règle la taille et les couleurs :

| Option | Valeur par défaut | Plage |
|---|---|---|
| `moduleWidth` | 0,33 mm, le nominal de l'EAN | 0,1 à 2 mm |
| `barHeight` | le minimum qu'exige la norme de la symbologie à cette largeur de module ; au moins 12,7 mm pour le Code 128 et le GS1-128 | 2 à 200 mm |
| `quietZone` | celle de la norme de chaque côté : 11 et 7 modules pour un EAN-13, 7 et 7 pour un EAN-8, 9 et 9 pour un UPC-A, 9 et 7 pour un UPC-E, 10 pour le Code 128 | 0 à 50 modules |
| `text` | `true` | |
| `fontSize` | huit modules, 1,5 mm au moins | 1 à 20 mm |
| `dark`, `light` | `#000000`, `#ffffff` | `#rrggbb` |

La hauteur de barre minimale de la famille EAN/UPC garde ses proportions nominales — 69,24 modules, 55,24 pour un
EAN-8 —, GS1 déconseillant les barres raccourcies ; le Code 128 et le GS1-128 exigent 15 % de la largeur du symbole,
zones de silence comprises, et 6,35 mm au moins.

## La vérification de l'étiquette

Avant l'impression d'une planche d'étiquettes, `Render\LabelFit::check()` mesure le rectangle qu'occupe un code avec les
options données, zones de silence et légende comprises, contre l'étiquette, et énumère ce qui nuit à la lecture :

| Problème | Quand |
|---|---|
| `QuietZoneTooNarrow` | une zone de silence est plus étroite que ne l'exige la norme |
| `BarsTooShort` | les barres sont plus courtes que ne l'exige la norme à cette largeur de module |
| `ModuleTooNarrow` | le module est plus étroit que ce qu'un lecteur de caisse est sûr de lire : 0,264 mm pour la famille EAN/UPC, 0,25 mm pour le GS1-128, 0,19 mm pour le Code 128 |
| `TooWide`, `TooTall` | le code est plus grand que l'étiquette |

Chaque longueur est prise au millième de millimètre, plus fin que le point d'aucune imprimante : `$fit->width` et
`$fit->height` sont donnés ainsi, et des barres qui atteignent la hauteur minimale à cette précision passent.

```php
use Phil\Barcode\Render\LabelFit;

$fit = LabelFit::check($barcode, $options, labelWidth: 38.0, labelHeight: 21.0);

if (!$fit->fits()) {
    // $fit->problems, $fit->width, $fit->height
}
```

## PNG

`Render\PngRenderer` dessine les barres et les zones de silence en PNG avec l'extension GD de PHP, à une résolution de
72 à 2400 points par pouce, chaque module faisant un nombre entier de pixels pour qu'aucune barre ne soit floue ;
`modulePixels()` donne ce nombre. La légende est laissée au SVG, les polices propres à GD étant trop grossières pour
l'impression. Une image de plus de 20 000 pixels de large est refusée.
