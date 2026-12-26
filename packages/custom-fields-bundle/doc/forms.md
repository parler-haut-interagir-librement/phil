# Forms

`CustomFieldsType` is the edit form of a record's custom fields, generated from its field set. Add it to the form of
the record, on the property that holds the stored values:

```php
use Phil\CustomFields\Audience;
use Phil\CustomFieldsBundle\Infrastructure\Form\CustomFieldsType;

$builder->add('fields', CustomFieldsType::class, [
    'schema' => 'course',
    'categories' => [$course->category, ...$course->category->ancestors()],
    'audience' => Audience::Staff,
]);
```

## Options

| Option | Default | What it does |
|---|---|---|
| `field_set` | `null` | The `FieldSet` of the record; or give `schema`. |
| `schema` | `null` | The name of the schema of the record; its field set is built with `categories` and `chosen`. |
| `categories` | `[]` | The record's category and the categories above it, for the kits that apply to them. |
| `chosen` | `[]` | The names of the kits chosen for the record. |
| `audience` | `Audience::Public` | The audience of the page, an `Audience` or `"public"` and `"staff"`. The staff audience needs the staff permission: see [Visibility](visibility.md). |
| `output` | `"stored"` | What a valid submission gives: `"stored"`, the stored values, or `"record"`, the `Record`. |
| `related` | `[]` | The related records of each relation, by name, for the aggregates of formulas. |

Exactly one of `field_set` and `schema` is given; anything else is refused with `InvalidOptionsException`.

## The fields

The form has one child per field the person may edit for the audience, in display order: public fields, restricted
fields whose permission the person holds, and, for the staff audience, internal fields and secret ones. A formula is
never a child. Each child's label is the field's label, as administrators wrote it, never translated.

| Type | Child | Attributes |
|---|---|---|
| Text | `TextType` | `maxlength` |
| Long text | `TextareaType` | `maxlength` |
| Integer | `TextType` | `inputmode="numeric"`, `min`, `max` |
| Decimal | `TextType`, the value kept as an exact string | `inputmode="decimal"`, `min`, `max` |
| Boolean | `CheckboxType` | |
| Date | `DateType`, one `type="date"` input, the value a `YYYY-MM-DD` string | `min`, `max` |
| Choice | `ChoiceType`, a select with an empty choice when the field is optional | |
| Multiple choice | `ChoiceType`, checkboxes | |
| Secret, of any type | `PasswordType`, always empty | `autocomplete="off"` |

A field is `required` in the browser when it is required without a default; a boolean and a secret never are.

## Conditional fields

A field whose condition — `shownWhen`, in `phil/custom-fields` — is not met is hidden. The form always has its child,
since the value it depends on may change as the form is filled: the page shows and hides its row. The row carries what a
script needs, `data-shown-when`, the key of the field it depends on, and `data-shown-when-values`, the JSON list of the
values that show it. The bundle ships no script: without one, every field is displayed.

Such a field is never `required` in the browser, which would refuse to send a form for a field nobody sees; the server
asks for it when it is shown.

## A submission

The data of the form is the record's stored values, by key. On submission:

1. the values the form does not show — an internal field on a public page, a restricted field whose permission the
   person lacks, a secret on a public page — keep the value they had;
2. a field its condition hides keeps the value it had, whatever is sent for it, and never refuses the form;
3. a secret left empty keeps its value;
4. values whose keys the field set no longer has, and formulas, are dropped;
5. the library's validator checks the whole record. Each violation is shown beside its field, worded in the
   translation domain `phil_custom_fields`, with the limit it crossed; a violation of a value the form does not show is
   shown on the form itself, without naming the field. A value a child could not read — a date that is not a date —
   shows the child's own message only.

A valid submission gives `Record::stored()`, ready for the JSON column. A field set with secret fields needs
`output: record`, since stored values leave secrets out: the form refuses `output: stored` for it. The `Record` gives
`stored()` for the column and `secrets()` for an encrypted store:

```php
$form = $this->createForm(CustomFieldsType::class, $course->fields + $vault->load($course->id), [
    'schema' => 'course',
    'output' => 'record',
    'audience' => Audience::Staff,
]);
$form->handleRequest($request);

if ($form->isSubmitted() && $form->isValid()) {
    $record = $form->getData();
    $course->fields = $record->stored();
    $vault->store($course->id, $record->secrets());
}
```

## The theme

With TwigBundle, the bundle adds `@PhilCustomFields/form/theme.html.twig` to the form themes. It renders the fields
grouped by section, in the order of each section's first field: the fields without a section as rows, each section as
a `fieldset` whose `legend` is the section. The form's own errors come first when it is the root form; in another form,
its row shows them. The view's `sections` variable lists the sections, each with its `label` and the keys of its
`children`, for a theme of your own.
