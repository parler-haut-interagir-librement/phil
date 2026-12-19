<!-- phil-dev source-sha256=4770935ee104bee30ad1f60bd768db4b7fea3a2d7fe3f8eac2fa46432a4482c3 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/barcode` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.2.1-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

## 0.2.0-alpha - 2026-12-15

### Ajouté

- `ElementString::suspectedLostSeparators()` : les éléments de longueur variable dont la valeur a peut-être avalé les
  éléments d'après, leur FNC1 perdu — la fin de la valeur se lit comme des éléments absents du code, et ce qui reste
  est encore une valeur de son identifiant —, un avertissement à montrer avant de se servir du code, jamais un refus.

### Modifié

- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `CheckDigit` : le chiffre de contrôle GS1 d'une clé de 1 à 32 chiffres, sa vérification, et le caractère de contrôle
  d'un ISBN-10.
- `Gtin` : un GTIN de 8, 12, 13 ou 14 chiffres normalisé à quatorze, le texte lu conservé ; complété par son chiffre de
  contrôle ; lu depuis un UPC-E ; ses formes EAN-13, UPC-A, UPC-E et EAN-8 ; l'égalité quelle que soit la forme lue ;
  les numéros à diffusion restreinte.
- `UpcE` : un UPC-E développé en son UPC-A, un UPC-A compressé en son UPC-E, le chiffre de contrôle de sept chiffres.
- `Isbn` : un ISBN-10 ou un ISBN-13 écrit avec des traits d'union, des espaces ou un libellé, le texte saisi conservé ;
  son ISBN-13 et son ISBN-10, son GTIN, et si le caractère de contrôle a changé en passant à l'EAN-13.
- `Barcode` et `Symbology` : EAN-13, EAN-8, UPC-A, UPC-E, ISBN-10, ISBN-13, Code 128 et GS1-128, avec leurs modules,
  leurs barres de garde et leur légende ; un UPC-E lu selon sa longueur, sept caractères sans le chiffre de contrôle ou
  les douze de son UPC-A ; le Code 128 dans les jeux de codes qui donnent le moins de symboles ; les
  zones de silence, la largeur de module minimale et la hauteur de barre minimale de chaque symbologie ; `text()` et
  `description()`.
- GS1 : `ApplicationIdentifier`, `ApplicationIdentifiers` et `ValueFormat`, les identifiants des articles commerciaux,
  des unités logistiques, des lots, des dates, des mesures, des montants, des emplacements et de l'usage interne, avec
  leurs longueurs, leurs caractères, leurs chiffres de contrôle, leurs dates et leurs décimales ; `Element` ;
  `ElementString`, lu depuis une légende ou des données et écrit vers elles avec FNC1 là où GS1 l'exige, 512 octets et
  32 éléments au plus, et `legendMatches()`, la légende vérifiée contre les données dans n'importe quel ordre.
- `DigitalLink` : un lien numérique GS1 (*GS1 Digital Link*) lu par phil/url, sa clé primaire, ses qualificatifs et ses
  éléments de requête, les noms abrégés, un GTIN court complété à quatorze.
- Codes de magasin : `Layout`, `MeasureKind`, `VariableMeasure`, `VariableMeasureReader` et `PriceCheckDigit`, les prix,
  poids, quantités et rabais lus depuis les codes des préfixes 02 et 20 à 29 et écrits vers eux en entiers, le chiffre
  de contrôle de prix de quatre ou cinq chiffres vérifié.
- Rendu : `RenderOptions` et `SvgRenderer`, un SVG dimensionné en millimètres avec ses zones de silence, ses barres de
  garde, sa légende et un titre, chaque texte échappé ; `LabelFit` et `FitProblem`, l'étiquette vérifiée avant
  l'impression, chaque longueur prise au millième de millimètre ; `PngRenderer`, un PNG par GD, que le paquet suggère.
- `ScannerInput` et `Scan` : ce que tape un lecteur à main, son préfixe, son suffixe et le substitut du séparateur de
  groupe retirés, la symbologie lue depuis l'identifiant AIM ou depuis le code, un lien numérique essayé seulement sur
  un code qui commence par `http`, son GTIN, son ISBN ou ses éléments GS1.
- `InvalidBarcode` et `InvalidOption`, sous `BarcodeException`.
- Les cibles de fuzzing `gs1` et `code128`, et le banc d'essai `BarcodeBench` ; les mutants qu'Infection ne peut tuer
  nommés dans `phil-dev.php`.
- La documentation dans `doc/` : installation, codes, GS1, codes de magasin, rendu, lecteurs, points d'extension, tests
  et référence.
- `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php` ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
