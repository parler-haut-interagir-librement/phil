# Templates

With Twig, two functions read the custom fields of a record:

| Function | Gives |
|---|---|
| `custom_field_set(schema, categories = [], chosen = [])` | The `FieldSet` of a record of the schema, with the kits of its categories and the chosen ones. |
| `custom_field_values(field_set, stored, audience = 'public')` | The values the person of the request sees, a list of `ShownValue`, in display order. |

```twig
{% set fields = custom_field_set('course', [course.category]) %}

{{ include('@PhilCustomFields/values.html.twig', {values: custom_field_values(fields, course.fields)}) }}
```

`custom_field_values()` reads the stored values back with the library's validator, formulas computed, and keeps the
values the person sees for the audience — public fields, restricted fields whose permission they hold, and, for the
staff audience, internal fields —, empty values left out. A secret is never in it. An audience other than `public` and
`staff` is a Twig runtime error. The staff audience needs the staff permission, as in forms: see
[Visibility](visibility.md).

Each `ShownValue` has the `field` — its `label`, `type`, `section` — and the `value`, typed by its field: a string for a
text, a choice, a decimal (`"12.50"`) and a date (`"2026-11-29"`), an integer, a boolean, a list of strings for a
multiple choice, and an integer, a float or a boolean for a formula.

## A definition that changed

The values were checked when they were written; the definition may have changed since. A value the definition now
refuses — a choice removed, a bound tightened —, or whose key it no longer has, is left out rather than shown. When a
required value is then missing, the formulas are not computed and are left out, the other values staying.

## The values template

`@PhilCustomFields/values.html.twig` shows the values as a description list per section, in a
`<div class="custom-fields">`, the section as a heading: the field's label as the term, the value as the description,
a boolean as "Yes" or "No" of the translation domain `phil_custom_fields`, a multiple choice joined by commas.
`heading_level` sets the level of the section headings, 3 by default:

```twig
{{ include('@PhilCustomFields/values.html.twig', {values: values, heading_level: 2}) }}
```

Dates and numbers are shown as stored; a template of your own formats them with the filters of `twig/intl-extra`.

## In PHP

`FieldValues` gives the same values to a controller, a feed or an export:

```php
use Phil\CustomFields\Audience;
use Phil\CustomFieldsBundle\Application\FieldValues;

$values->shown($fieldSet, $course->fields, Audience::Public);  // list<ShownValue>, what a page shows
$values->read($fieldSet, $course->fields);                      // every value that is not secret, by key
$values->validate($fieldSet, $request->toArray());              // Validation, for an API
```
