<!-- phil-dev source-sha256=36b156b56a1846ff9f5897f883a48fb1b694eb196076010aeb92ed1c2da5101f -->
# phil/barcode

**Imprimez et lisez les codes-barres d'une boutique : EAN, UPC, ISBN, Code 128 et GS1-128 en SVG pour les étiquettes, saisie d'un lecteur interprétée, codes de magasin portant un prix ou un poids, éléments GS1 vérifiés.**

phil/barcode est une bibliothèque PHP simple, sans aucun appel au réseau. Elle couvre ce dont une caisse, une réserve
et une planche d'étiquettes ont besoin en codes linéaires :

- **chiffres de contrôle et GTIN** : le chiffre de contrôle GS1 de chaque clé, un GTIN de 8, 12, 13 ou 14 chiffres
  normalisé à quatorze, l'UPC-E d'une étiquette et l'UPC-A du même article jugés égaux alors que chacun garde le texte
  lu, un ISBN-10 imprimé comme l'EAN-13 de son ISBN-13 avec l'identifiant saisi conservé ;
- **GS1** : identifiants d'application lus et écrits, de longueur fixe ou variable, FNC1 là où GS1 l'exige, la légende
  sous les barres vérifiée contre les données, et un lien numérique GS1 (*GS1 Digital Link*) — un GTIN dans une adresse
  Web lue depuis un code QR — lu par phil/url ;
- **codes de magasin** : les prix, poids, quantités et rabais qu'une balance ou une étiquette de réduction écrit dans
  les codes de préfixes 02 et 20 à 29, lus et écrits selon les dispositions propres au magasin, en entiers, jamais en
  nombres à virgule flottante ;
- **dessin** : SVG dimensionné en millimètres, avec ses zones de silence, sa légende et les barres de garde de la
  famille EAN/UPC ; l'étiquette vérifiée avant l'impression — zones de silence, hauteur des barres, largeur du module,
  taille ; PNG par GD lorsqu'il est chargé ;
- **saisie du lecteur** : ce qu'un lecteur à main tape comme un clavier, son préfixe, son suffixe et son substitut du
  séparateur de groupe retirés, la symbologie lue d'après son identifiant AIM ou d'après le code lui-même.

Le Code 128 choisit lui-même ses jeux de caractères A, B et C, pour le code le plus court. Les codes QR relèvent de
phil/qr-code, que ce paquet ne répète pas ; un lien numérique GS1 lu depuis l'un d'eux est lu ici.

## État

| Partie | État |
|---|---|
| `CheckDigit`, `Gtin`, `UpcE`, `Isbn` | Implémenté et testé |
| `Barcode` : EAN-13, EAN-8, UPC-A, UPC-E, ISBN-10, ISBN-13, Code 128, GS1-128 | Implémenté et testé |
| `Gs1\ElementString`, `Gs1\Element`, `Gs1\ApplicationIdentifiers`, `Gs1\DigitalLink` | Implémenté, testé et soumis au fuzzing |
| `VariableMeasure\VariableMeasureReader` et ses dispositions | Implémenté et testé |
| `Render\SvgRenderer`, `Render\LabelFit`, `Render\PngRenderer` | Implémenté et testé |
| `Scanner\ScannerInput` | Implémenté et testé |
| Codes à deux dimensions, DataBar, ITF-14, compléments EAN-2 et EAN-5 | Hors du paquet |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Codes](doc/fr/codes.md) | Chiffres de contrôle, GTIN, UPC-E et UPC-A, ISBN, et les symbologies dessinées. |
| [GS1](doc/fr/gs1.md) | Identifiants d'application, légendes et données, FNC1, liens numériques. |
| [Codes de magasin](doc/fr/store-codes.md) | Prix, poids et rabais écrits dans les codes de préfixes 02 et 20 à 29. |
| [Rendu](doc/fr/rendering.md) | SVG en millimètres, vérification de l'étiquette avant l'impression, PNG. |
| [Lecteurs](doc/fr/scanners.md) | Ce que tape un lecteur à main, et comment la symbologie est lue. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, ses cibles de fuzzing et son banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/barcode
```

```php
use Phil\Barcode\Barcode;
use Phil\Barcode\Render\SvgRenderer;
use Phil\Barcode\Scanner\ScannerInput;
use Phil\Barcode\Symbology;

$svg = new SvgRenderer()->render(Barcode::of(Symbology::Ean13, '400638133393')); // the check digit is added

$scan = new ScannerInput()->read('04252614');
echo $scan->symbology->label(), ' ', $scan->gtin->value, ' ', $scan->gtin->scanned;
```

```text
UPC-E 00042100005264 04252614
```

## Prérequis

PHP 8.5 ou une version plus récente, et phil/url. Le moteur de rendu PNG exige l'extension GD, que le paquet se contente
de suggérer.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
