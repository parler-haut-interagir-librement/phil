# Fields

A `Field` has a key, a type and a label, and options that suit its type. The key is lowercase letters, digits and
`_`, from a letter, 63 characters at most: it names the value in a record and in formulas. `and`, `or`, `not`,
`true`, `false` and `null` are refused as keys.

| Option | Role |
|---|---|
| `required` | A field without value is a violation, unless it has a default. |
| `default` | The value of a field left empty, read as the field's type when the field is built. |
| `choices` | The values of a choice or multiple-choice field, in display order, each once, 1 to 1,000 of them. |
| `min`, `max` | The bounds of the type, below. |
| `scale` | The decimals of a decimal field and of a formula's result, 0 to 10; 2 by default. |
| `formula` | What a formula field computes: see [Formulas](formulas.md). |
| `visibility`, `permission` | Who sees the value: see [Visibility](visibility.md). |
| `section` | The group the field is shown in, for the application's forms. |
| `shownWhen` | The value of another field that shows this one: see [Conditions](#conditions). |
| `removedIn` | The version of the application that removes the field: see [Deprecated fields](#deprecated-fields). |

## Types and values

| Type | Accepted input | Kept as | `min` and `max` |
|---|---|---|---|
| `Text` | a UTF-8 string without line breaks nor control characters other than tab | the string | characters, 255 at most by default, 65,535 at most |
| `LongText` | a UTF-8 string; line breaks and tabs allowed, other control characters refused | the string | characters, 65,535 by default, 1,000,000 at most |
| `Integer` | an integer, or a string of at most 18 digits with an optional `-` | an integer | numbers |
| `Decimal` | a string such as `12.5` or `-0.25` (at most 18 digits before the point), an integer or a finite float | a string with exactly `scale` decimals: `12.50` | numbers |
| `Boolean` | `true`, `false`, `1`, `0`, `'1'`, `'0'`, `'true'`, `'false'` | a boolean | none |
| `Date` | a `YYYY-MM-DD` string of a real day, or a `DateTimeInterface` | `YYYY-MM-DD` | `YYYY-MM-DD` dates |
| `Choice` | one of the choices, compared exactly | the string | none |
| `MultiChoice` | a list of choices, each at most once | the list, in the order given | numbers of choices |
| `Formula` | nothing: a value given is refused | the result, an integer, a float, a boolean or `null` | none |

A decimal with more decimals than its scale is refused (`too_precise`), unless the extra decimals are zeros: `1.2500`
reads as `1.25`. A minus zero reads as zero. Dates are compared as `YYYY-MM-DD` strings, which sorts them by day; no
time zone is involved.

## Missing values

`null`, `''`, `[]` and a key left out are a field without value: it takes its default, else it is `null`, and a
required field without default is a `required` violation. A default of `''` or `[]` is no default. A formula or a
secret field has no default.

## Conditions

A field with a `Condition` is shown only when another field of the set has one of the values it names:

```php
use Phil\CustomFields\Condition;

$guest = new FieldSet([
    new Field('diet', FieldType::Choice, 'Diet', choices: ['none', 'vegan', 'allergy']),
    new Field('allergy', FieldType::Text, 'Which allergy?', required: true, shownWhen: new Condition('diet', 'allergy')),
]);

$validation = $validator->validate($guest, $input, stored: $entity->fields);
$validation->hidden;                        // ['allergy'] unless the diet is "allergy"
$validation->record()->isShown('allergy');
```

- The values are read as the other field reads them, so that `1.5` and `"1.50"` are the same decimal. For a multiple
  choice, one of its choices is enough. A field without value shows nothing: a box that waits to be unchecked needs its
  `false`, or a default.
- A hidden field is not read. What is entered for it is ignored, it is never a violation, its value is `null`, its
  default is not taken, and formulas read it as a field without value. A hidden formula is not computed.
- A field that depends on a hidden field, or on one whose value is refused, is hidden too.
- Give the values the record had as `stored`, and a hidden field keeps its own: `stored()` and `secrets()` give it back,
  as it was, for the day the field is shown again. Without them it is left out, and saving the record loses it.

The field set refuses a condition that reads an unknown field, a formula or a secret, that waits for a value the other
field does not accept, or that depends on itself, through other fields included. Showing a field tells the value it
depends on: when that one is internal or restricted, the field has the same visibility and the same permission, or is a
secret that depends on an internal field.

The page shows and hides the fields as the form is filled; the server decides again when it is sent.

## Deprecated fields

`removedIn` names the version of the application that removes a field. The field works as before, which leaves the time
to move its values; `FieldSet::deprecated()` lists such fields, for a migration, a settings page or a test that fails
once the version is out:

```php
new Field('fax', FieldType::Text, 'Fax', removedIn: '3.0');
```

The library does not compare versions: the text is yours. Make the field optional, so that nobody has to fill a value on
its way out.

## Violations

| Code | When |
|---|---|
| `required` | A required field without value nor default. |
| `unknown` | A key the field set does not have. |
| `invalid` | A value of the wrong type or format. |
| `too_short`, `too_long` | Fewer or more characters or choices than the bounds; the limit is the bound. |
| `below_minimum`, `above_maximum` | A number or a date beyond the bounds; the limit is the bound. |
| `not_a_choice` | A value that is not one of the choices. |
| `duplicate` | A choice given twice. |
| `too_precise` | More decimals than the scale; the limit is the scale. |
| `computed` | A value given for a formula. |

Every field is checked, and every violation is reported, so that a form shows them all at once.
