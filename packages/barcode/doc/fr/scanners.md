<!-- phil-dev source-sha256=1777f0023ad835500da4408d85dc24edca5af7bae081ff0ab6f437f05bfbc5bf -->
# Lecteurs

Un lecteur à main réglé comme un clavier tape chaque code qu'il lit, souvent avec un préfixe avant lui et un retour
chariot après lui. `Scanner\ScannerInput` les retire et lit le code :

```php
use Phil\Barcode\Scanner\ScannerInput;

$input = new ScannerInput(prefix: '', suffix: "\r", groupSeparator: '~');
$scan = $input->read("0109506000134352"."10LOT7~17261231\r");

$scan->symbology;          // Symbology::Gs1128
$scan->code;               // the data, the group separator in place of "~"
$scan->elements->get('10'); // "LOT7"
$scan->gtin->value;        // "09506000134352"
```

Le préfixe et le suffixe font 16 octets au plus. Un lecteur qui ne peut pas taper le séparateur de groupe, l'octet
0x1D, tape un substitut de un à quatre caractères qui ne sont ni des chiffres ni des lettres ; il redevient le
séparateur de groupe.

## La symbologie

Quand le lecteur envoie d'abord un identifiant de symbologie AIM, il dit la symbologie :

| Identifiant | Lu comme |
|---|---|
| `]E0`, `]E3` | EAN-13, UPC-A envoyé en treize chiffres, UPC-E, ou ISBN-13 |
| `]E4` | EAN-8 |
| `]C0`, `]C2`, `]C4` | Code 128 |
| `]C1` | GS1-128, ses éléments lus |
| `]d2`, `]Q3`, `]e0`, `]J1` | données GS1 d'un code à deux dimensions ou d'un DataBar, ses éléments lus ; la symbologie est null |
| tout autre | un code à deux dimensions, ou une autre symbologie : un lien numérique ou des éléments GS1 sont lus, la symbologie est null |

Des chiffres annoncés comme EAN/UPC dont le chiffre de contrôle est faux sont refusés. Sans identifiant, le code se
dit lui-même :

- une adresse Web — le code commence par `http`, en majuscules ou en minuscules, avant tout autre essai — qui porte
  des éléments GS1 est un lien numérique GS1, lu depuis un code QR ; la symbologie est null ;
- un code qui contient le séparateur de groupe, ou commence par un identifiant entre parenthèses, est un GS1-128 ;
- treize chiffres sont un EAN-13, un ISBN-13 quand ils commencent par 978, ou 979 mais pas 9790, qui numérote la
  musique ;
- douze chiffres sont un UPC-A, dix — le dernier peut être `X` — un ISBN-10, huit un EAN-8 quand leur chiffre de
  contrôle est celui d'un EAN-8, sinon un UPC-E ;
- tout autre texte ASCII est un Code 128, qui ne porte aucun chiffre de contrôle propre : des chiffres dont le chiffre
  de contrôle est faux atterrissent là.

Un `Scan` garde le texte tel qu'il est arrivé dans `$raw`, le code dans `$code`, l'identifiant dans `$identifier`, et ce
que le code signifie : `$gtin`, `$isbn`, `$elements`. Un UPC-E garde ses huit chiffres dans `$gtin->scanned`. Un texte
de plus de 512 octets, vide une fois le préfixe et le suffixe retirés, ou hors de l'ASCII est refusé avec
`InvalidBarcode`.

Pour lire le prix ou le poids d'un code de magasin, passez `$scan->gtin` à un `VariableMeasureReader` ; voir
[Codes de magasin](store-codes.md).
