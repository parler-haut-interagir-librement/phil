# Profiles

An `ImportProfile` describes what a file of one importable type holds. It is a value: built in code, or read back from
the JSON it wrote.

```php
use Phil\ImportWizard\Profile\Column;
use Phil\ImportWizard\Profile\ColumnType;
use Phil\ImportWizard\Profile\ImportProfile;
use Phil\ImportWizard\Profile\Reference;
use Phil\ImportWizard\Rule\DateOrder;

$profile = new ImportProfile('membership', [
    new Column('email', ColumnType::Email, required: true, aliases: ['courriel', 'e-mail']),
    new Column('club_code', required: true, maxLength: 32, reference: new Reference('club')),
    new Column('level', choices: ['bronze', 'silver', 'gold']),
    new Column('starts_on', ColumnType::Date),
    new Column('ends_on', ColumnType::Date),
], naturalKey: ['email', 'club_code'], rules: [new DateOrder('starts_on', 'ends_on')]);
```

## Types

The type of a column says how a cell is read. A cell is trimmed first; an empty cell is null.

| Type | Reads | Value |
|---|---|---|
| `Text` | anything | the text as written |
| `Integer` | at most 18 digits, an optional sign | `int` |
| `Decimal` | digits, an optional sign and fraction after `.` or `,` | the text, with `.`: no digit lost to a float |
| `Boolean` | `1`, `true`, `yes`, `y`, `oui`, `o` and `0`, `false`, `no`, `n`, `non`, in any case | `bool` |
| `Date` | `YYYY-MM-DD`, a date that exists | `DateTimeImmutable` at midnight UTC |
| `Email` | an address of at most 254 characters | the address in lower case |

## Checks

- `required`: an empty cell is refused.
- `maxLength`: a longer text is refused, counted in characters.
- `choices`: a text column takes one of the values listed, matched in any case and kept as listed.
- `reference`: the value is the natural key of a record of the type named — see below.
- `missing`: up to 32 cells that mean the value is unknown, matched trimmed and in any case — see below.

A column has a `header`, the one its template writes, its name by default, and up to 32 `aliases`, the other headers
it is recognised by.

## Unknown values

A supplier may write `ND` for a quantity it must still confirm. The `missing` cells of a column say so for that
column only: a `Text` column without them keeps `ND` as a collection code, while the quantity of the same row is
unknown.

```php
new Column('collection');
new Column('quantity', ColumnType::Integer, missing: ['ND', 'n/a']);
```

A cell marked unknown is left out of the values of the row and named in `PlannedRow::$unknown` and
`PreviewLine::$unknown`: the preview shows "quantity unknown", and an update keeps the quantity the record holds,
where an empty cell would clear it. A quantity of `0` stays a stock of zero. A required column marked unknown is refused
with `Reason::Unknown`.

## The natural key

The natural key names the required columns whose values identify a record. A row whose key a record already has
updates that record; any other row creates one. Two rows of a file with the same key are not both written: the second
is refused, naming the line of the first. A key of several columns is read in the order of the profile, its values as
text — a date as `YYYY-MM-DD`, yes and no as `1` and `0`.

An update carries the columns the file maps, an empty cell as null: the target clears that value. The columns the file
does not map are not in the row, and `PlannedRow::has()` tells them apart, so that the target leaves them as they are.

## References

A column with a `Reference` holds the natural key of a record of another type, or of the same type: a person's unit, a
unit's parent. The planner looks for that record:

1. in the file, when the reference is to the type of the profile — whatever the line, above or below;
2. among the records the target already holds, through `KeyLookup::existing()`.

A reference found nowhere refuses the row. So does a row that is its own parent, a cycle of references — each row of
the cycle is refused, naming the next —, and a row whose record of the file is refused, naming its line. A reference to
the profile's own type requires a natural key of one column.

## Rules across a row

A `RowRule` checks the cells of a row together, once each cell has been read without error. `DateOrder` refuses an end
date before its start date, when both are given. An application adds its own rules: see
[Extension points](extension-points.md#rules).

## The mapping

A `ColumnMapping` says which header of a file fills which column. The planner uses, in this order, the mapping it is
given, the one the profile keeps, and a guess for every required or optional column still unmapped among the headers
still free. The guess compares each header with the column's name, header and aliases, folded: lower case, the accents
of Latin letters removed, every character that is not a letter or a digit dropped — `Nom de famille`, `nom-de-famille`
and `NOMDEFAMILLE` read alike. A header fills one column; the first header that matches wins. A header mapped to no
column is ignored.

```php
$mapping = $plan->mapping->with('Mail pro', 'email')->without('Notes');
$plan = $planner->plan($source, $profile, $target, $mapping);
```

A required column that no header fills stops the plan with `MappingIncomplete`, whose `columns` lists them: the person
who imports picks their headers, and the file is planned again.

## One row per record and group

Some suppliers write one row per book and one column per warehouse and field: `Québec_stock`, `Lévis_reserved`,
`Lévis_stock`, `Québec_reserved`. A `Pivot` in the profile reads such a file as one row per book and warehouse: each
header is split at its last separator, the group goes under the pivot's header, each field under its own.

```php
use Phil\ImportWizard\Profile\Pivot;

$profile = new ImportProfile('stock', [
    new Column('reference', required: true),
    new Column('warehouse', required: true, aliases: ['Dépôt']),
    new Column('quantity', ColumnType::Integer, aliases: ['stock']),
    new Column('reserved', ColumnType::Integer),
], naturalKey: ['reference', 'warehouse'], pivot: new Pivot('Dépôt', ['stock', 'reserved']));
```

With `L17,12,1,4,3` under the headers above, the plan has two rows for L17: 12 in stock and 3 reserved in Québec, 4 and
1 in Lévis. The groups and fields are matched folded, so moving the columns keeps the same associations. A group whose
cells are all blank on a row gives no row. Each row is numbered anew; its `origin` keeps the line of the file and the
group. A file that already has the pivot's header and fields — a file of rejected rows — is read as it is.

`PivotedRowSource` refuses a file with no header of a group and field, and a header that is not pivoted but reads as
the pivot's header or a field.

## The total of a delivery note

A `Total` names a whole-number column and the label of the row that declares its total, `Total des exemplaires` at the
foot of a delivery note. That row, found by any cell that reads as the label, folded, is neither written nor refused:
`ImportPlan::$total`, a `TotalCheck`, compares its number with the sum of the column over the rows written.

```php
use Phil\ImportWizard\Profile\Total;

$profile = new ImportProfile('receipt', $columns, ['reference'], total: new Total('quantity', 'Total des exemplaires'));
$check = $plan->total; // 24 computed, 26 declared: difference() is 2, matches() false
```

A sum checks the file whole: each quantity may be valid while one is wrong. A second total row is refused with
`Reason::SecondTotal`; a total row whose cell is not a whole number declares nothing, and `difference()` is null.

## Serialising

`toArray()` and `toJson()` write the profile — format, type, columns, natural key, rules, mapping, pivot and total —, and
`fromArray()` and `fromJson()` read it back the same, refusing data of the wrong shape with an `InvalidProfile` that
names the field. JSON is read up to 1 MiB and 16 levels deep. A rule an application adds is read back when its class
is passed:

```php
$json = $profile->withMapping($plan->mapping)->toJson();
$profile = ImportProfile::fromJson($json, ruleTypes: [ClubSeasonRule::class]);
```

A profile keeps a mapping of headers, never a value of a file.
