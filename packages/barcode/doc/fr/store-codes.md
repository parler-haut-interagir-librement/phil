<!-- phil-dev source-sha256=31d2d278c27dfe9e4197b9928e808321717c425ac1236272f430ea5fd335e059 -->
# Codes de magasin

GS1 réserve les préfixes 02 et 20 à 29 d'un EAN-13, et le système de numérotation 2 d'un UPC-A, à l'usage à l'intérieur
d'une entreprise ou d'un magasin. Une balance écrit dans un tel code le prix ou le poids de ce qu'elle pèse ; une
étiquette de réduction y écrit un rabais. Chaque magasin, ou le bureau GS1 de son pays, choisit où vont les chiffres :
un `VariableMeasure\Layout` le dit par un masque qui nomme chaque chiffre du code, de gauche à droite.

| Lettre | Chiffre |
|---|---|
| `p` | le préfixe, l'un de ceux de la disposition |
| `i` | la référence de l'article, que connaît le catalogue |
| `c` | le chiffre de contrôle du prix d'une valeur de quatre ou cinq chiffres, facultatif |
| `v` | la valeur |
| `k` | le chiffre de contrôle propre au code, en dernier |

La valeur est un entier aux décimales de la disposition — un prix en cents à deux, un poids en grammes à trois —,
jamais un nombre à virgule flottante. `VariableMeasure::decimal()` l'écrit avec sa virgule décimale, pour un affichage
ou une colonne décimale.

```php
use Phil\Barcode\Gtin;
use Phil\Barcode\VariableMeasure\Layout;
use Phil\Barcode\VariableMeasure\MeasureKind;
use Phil\Barcode\VariableMeasure\VariableMeasureReader;

$reader = new VariableMeasureReader(
    new Layout('scale', ['2'], 'piiiiicvvvvk', MeasureKind::Price),            // a UPC-A from a scale
    new Layout('deli', ['20', '21'], 'ppiiiiivvvvvk', MeasureKind::Weight, 3), // an EAN-13, the weight in grams
    new Layout('markdown', ['29'], 'ppiiiiivvvvvk', MeasureKind::Discount),
);

$measure = $reader->read(Gtin::fromString('212345928752'));
$measure->itemReference;   // "12345"
$measure->value;           // 2875
$measure->decimal();       // "28.75"
$measure->lookup->scanned; // "212345000007": the code with its value set to zeros, as the catalogue stores it
```

Les dispositions sont essayées dans leur ordre ; la première dont la longueur et le préfixe concordent lit. Un code
qu'aucune disposition ne reconnaît est un article ordinaire : `read()` donne null. Une disposition dotée d'un chiffre de
contrôle du prix refuse, avec `InvalidBarcode`, une valeur dont le chiffre ne concorde pas : la caisse attrape un prix
mal lu même quand le chiffre de contrôle propre au code concorde encore. Le chiffre de contrôle du prix suit les tables
de pondération GS1 `2-`, `3`, `5+` et `5-` ; `PriceCheckDigit::of()` le calcule.

`write()` construit le code d'un article et d'une valeur, pour une imprimante d'étiquettes :

```php
$reader->write($layout, '12345', 2875)->scanned; // "212345928752"
```
