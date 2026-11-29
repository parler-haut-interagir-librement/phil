<!-- phil-dev source-sha256=a8c5d41f09e49ebecb25a412e719243c2743b06840e08c5176c32a2f7633d358 -->
# Trousses

Une `Kit` est un groupe nommé de champs qui s'appliquent ensemble. Les catégories qu'elle nomme sont les identifiants
propres à l'application — une catégorie de cours, un type de produit, un groupe — et une trousse s'applique
automatiquement à tout enregistrement de l'une d'elles. Une trousse sans catégories s'applique seulement quand elle est
choisie pour un enregistrement.

```php
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Kit;
use Phil\CustomFields\Kits;

$kits = new Kits([
    new Kit('safety', 'Workplace safety', [
        new Field('certificate_expires', FieldType::Date, 'Certificate expires'),
        new Field('hours', FieldType::Decimal, 'Hours', scale: 1),
    ], categories: ['safety', 'health']),
    new Kit('continuing-education', 'Continuing education', [
        new Field('units', FieldType::Formula, 'Units', formula: 'hours / 10', scale: 1),
    ], categories: ['health']),
    new Kit('translation', 'Translation', [
        new Field('translator', FieldType::Text, 'Translator'),
    ]),
]);
```

Le nom d'une trousse est fait de lettres minuscules, de chiffres, de `_`, de `-` et de `.`, commence par une lettre ou
un chiffre et compte 64 caractères au plus. Une trousse apporte de 1 à 500 champs et nomme au plus 1 000 catégories ;
une application a au plus 200 trousses.

## L'ensemble de champs d'un enregistrement

```php
$fields = $kits->fieldSet(
    categories: ['health', 'training'],          // the record's category and the categories above it
    fields: [new Field('title', FieldType::Text, 'Title', required: true)],
    chosen: ['translation'],
);
// title, certificate_expires, hours, units, translator
```

Les champs propres à l'enregistrement viennent d'abord, puis les champs de chaque trousse qui s'applique à l'une de ses
catégories ou qui a été choisie pour lui, chaque trousse une seule fois, dans l'ordre de la liste `Kits`. Les
catégories sont comparées exactement : pour un arbre de catégories, l'application passe la catégorie de l'enregistrement
et ses ancêtres, de sorte qu'une trousse de `health` atteint les enregistrements de `health/nursing`.

Une clé apportée par deux trousses, ou par une trousse et l'enregistrement, est refusée avec `InvalidDefinition`, dont
les propriétés `field` et `kit` les nomment. Une trousse choisie qui n'existe pas est refusée avec `InvalidInput`. La
formule d'une trousse peut lire les champs de l'enregistrement et des autres trousses : l'ensemble de champs la vérifie
une fois tous les champs connus.

`Kits::applying()` liste les trousses qui s'appliquent à certaines catégories, pour une page de réglages qui montre
d'où vient un champ.
