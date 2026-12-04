<!-- phil-dev source-sha256=a1cd9399b26933efca41ebd77c00b86e3bae66a39ccbb266198e522166c91fc1 -->
# Codes

## Chiffres de contrôle

`CheckDigit::gs1()` calcule le chiffre de contrôle GS1 des chiffres de toute clé GS1 écrite sans lui — GTIN, SSCC,
GLN —, en partant de la droite, avec les poids 3 et 1 en alternance ; `CheckDigit::isValidGs1()` vérifie une clé qui se
termine par lui. `CheckDigit::isbn10()` calcule le caractère de contrôle d'un ISBN-10, `X` pour dix.

## GTIN

Un `Gtin` est lu à partir de 8, 12, 13 ou 14 chiffres, son chiffre de contrôle compris, et normalisé à ses quatorze
chiffres, `$value`, la forme que stocke un catalogue et par laquelle on compare deux codes. Le texte tel qu'il a été
lu reste dans `$scanned`, et `$length` dit comme quel GTIN il a été lu.

```php
use Phil\Barcode\Gtin;

$short = Gtin::fromUpcE('04252614');     // the UPC-E of a small package
$long = Gtin::fromString('042100005264'); // the UPC-A of the same article

$short->equals($long);  // true
$short->scanned;        // "04252614"
$long->toUpcE();        // "04252614"
Gtin::complete('400638133393')->scanned; // "4006381333931"
```

`toEan13()`, `toUpcA()`, `toUpcE()` et `toEan8()` donnent les autres formes du même numéro, ou null quand il n'en a
pas : un GTIN-14 dont le chiffre indicateur n'est pas zéro n'a pas d'EAN-13, un UPC-A dont les zéros tombent ailleurs
n'a pas d'UPC-E, et seul un GTIN lu comme un EAN-8 en est un. `isRestrictedCirculation()` dit si le numéro est réservé à
l'usage à l'intérieur d'une entreprise ou d'un magasin — préfixes 02 et 20 à 29 d'un EAN-13, système de numérotation 2
d'un UPC-A, EAN-8 commençant par 0 ou 2 — où un magasin écrit ses propres prix et poids ; voir
[Codes de magasin](store-codes.md).

## UPC-E et UPC-A

`UpcE::expand()` donne l'UPC-A d'un UPC-E : le système de numérotation, 0 ou 1, six chiffres dont le sixième dit où
vont les zéros, et le chiffre de contrôle de l'UPC-A. `UpcE::compress()` donne l'UPC-E d'un UPC-A, ou null quand ses
zéros ne peuvent pas être supprimés ; `UpcE::complete()` ajoute le chiffre de contrôle à sept chiffres. Un UPC-E écrit
à la longue, dont les chiffres auraient pu être supprimés autrement, se développe en son UPC-A et se comprime de
nouveau en la forme courte.

## ISBN

`Isbn::fromString()` lit un ISBN-10 ou un ISBN-13, écrit avec ou sans traits d'union, espaces et étiquette `ISBN`,
`ISBN-10` ou `ISBN-13`. Le texte saisi reste dans `$entered` ; les treize chiffres imprimés dans l'EAN-13 qui est
dessous sont `$isbn13` ; `$isbn10` est l'ISBN-10, null pour un ISBN 979, qui n'en a pas. Un ISBN-10 perd en chemin son
propre caractère de contrôle, l'EAN-13 en calculant un autre : `checkDigitChanged()` le dit, pour un avis qui montre
les deux et explique pourquoi le dernier caractère diffère.

```php
use Phil\Barcode\Isbn;

$isbn = Isbn::fromString('0-306-40615-2');
$isbn->isbn13;              // "9780306406157"
$isbn->checkDigitChanged(); // true
$isbn->toGtin()->value;     // "09780306406157"
```

Pour valider un ISBN dans un formulaire, la contrainte `Isbn` de Symfony est celle à employer.

## Symbologies

`Barcode::of()` construit le code d'une `Symbology` pour les données fournies, prêt pour un moteur de rendu : ses
modules, ses barres de garde et sa légende, chaque morceau placé en modules.

| Symbologie | Données | Légende |
|---|---|---|
| `Ean13` | 12 ou 13 chiffres | le premier chiffre à l'extérieur à gauche, puis deux groupes de six |
| `Ean8` | 7 ou 8 chiffres | deux groupes de quatre |
| `UpcA` | 11 ou 12 chiffres | le premier et le dernier chiffre à l'extérieur, deux groupes de cinq |
| `UpcE` | 8 chiffres, 7 sans le chiffre de contrôle, ou l'UPC-A dont il supprime les zéros | le système de numérotation et le chiffre de contrôle à l'extérieur |
| `Isbn10`, `Isbn13` | un ISBN tel qu'écrit | les chiffres de l'EAN-13, et `ISBN` avec l'ISBN-10 saisi, ou l'ISBN-13, au-dessus des barres |
| `Code128` | 1 à 128 caractères ASCII | le texte, ses caractères de contrôle remplacés par des espaces |
| `Gs1128` | une légende ou des données GS1, 48 caractères de données au plus | la légende, `(01)…(10)…` |

Un UPC-E est lu selon sa longueur : sept caractères sont un UPC-E sans son chiffre de contrôle, douze l'UPC-A qu'il
représente, toute autre longueur les huit chiffres d'un UPC-E ; chacun est refusé avec le message de sa propre forme.

Un Code 128 est écrit dans les jeux de caractères qui donnent le moins de symboles : chaque position est pesée dans les
jeux A, B et C à partir de la fin des données, de sorte qu'une suite de chiffres va au jeu C, qu'un caractère isolé de
l'autre jeu prend un décalage, et qu'un changement de jeu n'est fait que là où il économise un symbole. Le coût est
linéaire en fonction des données. Un GS1-128 est un Code 128 qui commence par FNC1 et écrit FNC1 pour chaque séparateur
de groupe de ses données.

`Barcode::text()` donne la légende sur une ligne et `Barcode::description()` ce qu'annonce un lecteur d'écran :
`EAN-13 4006381333931`, ou `ISBN 0306406152` pour un livre.

Chaque échec est une `Exception\InvalidBarcode` — mauvaise longueur, mauvais chiffre de contrôle, caractère hors de la
symbologie — dont le message cite au plus 64 caractères de l'entrée, ses caractères de contrôle échappés.
