# Kits

A `Kit` is a named group of fields that apply together. The categories it names are the application's own
identifiers — a course category, a product type, a group — and a kit applies automatically to every record of one of
them. A kit without categories applies only when it is chosen for a record.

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

A kit name is lowercase letters, digits, `_`, `-` and `.`, from a letter or a digit, 64 characters at most. A kit
brings 1 to 500 fields and names at most 1,000 categories; an application has at most 200 kits.

## The field set of one record

```php
$fields = $kits->fieldSet(
    categories: ['health', 'training'],          // the record's category and the categories above it
    fields: [new Field('title', FieldType::Text, 'Title', required: true)],
    chosen: ['translation'],
);
// title, certificate_expires, hours, units, translator
```

The record's own fields come first, then the fields of every kit that applies to one of its categories or was chosen
for it, each kit once, in the order of the `Kits` list. Categories are matched exactly: for a tree of categories, the
application passes the record's category and its ancestors, so that a kit of `health` reaches the records of
`health/nursing`.

A key brought by two kits, or by a kit and the record, is refused with `InvalidDefinition`, whose `field` and `kit`
properties name them. A chosen kit that does not exist is refused with `InvalidInput`. A formula of a kit may read the
fields of the record and of the other kits: the field set checks it once every field is known.

`Kits::applying()` lists the kits that apply to some categories, for a settings page that shows where a field comes
from.
