# Formulas

A formula field computes its value from other fields of the same record and from aggregates of related records. The
formula is parsed when its field is built, checked when its field set is built, and computed by the validator, after
every entered value is accepted.

```php
new Field('total', FieldType::Formula, 'Total', formula: 'price * quantity * (1 - discount / 100)', scale: 2)
```

## The language

| Element | Forms |
|---|---|
| Numbers | `42`, `3.25`; at most 32 characters |
| Constants | `true`, `false`, `null` |
| Fields | a key of the same field set: `price` |
| Arithmetic | `+`, `-`, `*`, `/`, `%`, unary `-`, parentheses |
| Comparisons | `==`, `!=`, `<`, `<=`, `>`, `>=`; they do not chain |
| Logic | `and`, `or`, `not` |
| Functions | `if(condition, then, else)`, `min(…)`, `max(…)` (1 to 16 values), `abs(x)`, `floor(x)`, `ceil(x)`, `round(x)`, `round(x, decimals)`, `coalesce(…)` (the first value that is not `null`) |
| Aggregates | `sum(relation.field)`, `avg(relation.field)`, `min(relation.field)`, `max(relation.field)`, `count(relation)` |

Precedence, from the loosest: `or`, `and`, `not`, comparisons, `+` and `-`, then `*`, `/` and `%`, then unary `-`.
Names of functions are lowercase; a name followed by `(` is a function, any other name is a field.

## Values

A formula reads integers, decimals (as floats), booleans and other formulas; a text, date or choice field cannot be
read, and building the field set says so. The result is rounded to the field's `scale`; with a scale of 0 it is an
integer.

Nothing throws while computing. A value of the wrong kind, a missing value, a division by zero or a result too large
to be finite gives `null`, and `null` carries through the arithmetic and the comparisons:

- `if` takes its `then` branch only on `true`; `null` and `false` take `else`, and the branch not taken is not
  computed;
- `and` is `false` as soon as one side is `false`, `or` is `true` as soon as one side is `true`, otherwise `null`
  wins;
- `==` and `!=` compare two numbers or two booleans; `<`, `<=`, `>`, `>=` compare two numbers; anything else is
  `null`;
- `min` and `max` skip `null` values and give `null` when a boolean is among them or no number is left;
- `round(x, n)` takes `n` from 0 to 10.

**Amounts of money.** Formulas compute with binary floating-point numbers: a result that falls on half a cent may be
rounded to the cent below, `7.5 * 83.71` giving `627.82` instead of `627.83`. Until formulas compute in exact decimals,
do not invoice from one: compute the amount in whole cents in the application.

## Related records

A field set declares its relations — the lessons of a course, the lines of an order — with the field set of the
related records:

```php
use Phil\CustomFields\Relation;

$lesson = new FieldSet([new Field('minutes', FieldType::Integer, 'Minutes')]);
$course = new FieldSet([
    new Field('length', FieldType::Formula, 'Length in hours', formula: 'sum(lessons.minutes) / 60', scale: 1),
    new Field('lessons_count', FieldType::Formula, 'Lessons', formula: 'count(lessons)', scale: 0),
], [new Relation('lessons', $lesson)]);

$record = $validator->validate($course, $input, ['lessons' => $lessonRecords])->record();
```

The related records are the `Record` values the validator gave for them. `sum` of no records is 0, `count` is their
number, and `avg`, `min` and `max` of no number are `null`; values that are not numbers are skipped. A related field
read by an aggregate is a number and never secret. A validation reads at most 10,000 records of a relation, which the
`maxRelated` argument of `Validator` changes, from 1 to 1,000,000.

## Order and cycles

A formula may read other formulas: the field set computes each after the formulas it reads, whatever their display
order (`FieldSet::$formulaOrder`). A formula that depends on itself, directly or through others, is refused with the
path of the cycle.

## Limits

A formula has at most 1,024 bytes, 256 nodes and 32 levels of nesting, and names of at most 64 characters; a parse
error gives `InvalidFormula`, whose `offset` is the byte where the parser stopped, for an editor's cursor. Parsing reads
each byte once, and computing visits each node once, plus once per related record for an aggregate. A formula calls
no PHP function of the application, reads no global state and has no loops.

`Formula::parse()` and `Formula::evaluate()` also work on their own, for a formula editor that tries a draft on sample
values: a missing value reads as `null`.
