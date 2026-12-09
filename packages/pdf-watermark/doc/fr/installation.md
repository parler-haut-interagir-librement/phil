<!-- phil-dev source-sha256=2a86f27386e06cc79d8de7fc79eda875da5f58d280392f8a82afcc6ee79994d9 -->
# Installation

```sh
composer require phil/pdf-watermark
```

Le paquet demande PHP 8.5 ou une version plus récente avec les extensions `ctype`, `mbstring` et `zlib`. Il n'a
pas d'autre dépendance : aucun programme externe, aucun binaire à installer.

## Une première apposition

```php
use Phil\PdfWatermark\Exception\UnreadablePdf;
use Phil\PdfWatermark\Mark;
use Phil\PdfWatermark\Watermarker;

$watermarker = new Watermarker();

try {
    $stamped = $watermarker->stamp(file_get_contents($path), Mark::forBuyer($buyerName, $orderNumber));
} catch (UnreadablePdf $exception) {
    // Encrypted, damaged or without a page: deliver nothing, and look at the file.
}
```

`stamp()` lit tout le PDF en mémoire et rend tout le PDF marqué. Pour le même PDF et la même marque, il rend les mêmes
octets : mettez le résultat en cache sous la marque et la version du fichier, et servez-le de nouveau.

## La marque

`Mark::of()` prend de 1 à 200 caractères UTF-8, réduit les suites d'espaces et refuse un caractère de contrôle ;
`Mark::forBuyer()` écrit `nom · commande`. La page montre la marque en Windows-1252, l'encodage de l'Helvetica
standard : un caractère hors de celui-ci, `ł` ou un caractère CJC, s'imprime `?`. Les informations du document gardent
la marque entière en UTF-16, sous `/Watermark`.

## La ligne

Par défaut, la ligne fait 7 points de haut, à 18 points du bord, dans un gris de 0,45, en bas de chaque page.
`new Watermarker(size: 9, margin: 24.0, grey: 0.3)` les change, dans les bornes de 5 à 12 points, de 0 à 144 points et
de 0 à 1 ; `Edge::Top` la place en haut. Elle suit la page telle qu'elle s'affiche : dans la zone de recadrage, sinon
la zone de média, sinon une page US Letter, et tournée selon le `/Rotate` de la page.
