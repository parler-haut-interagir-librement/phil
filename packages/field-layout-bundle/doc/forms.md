# Forms

`FieldLayoutType` builds an edit form from a layout: one child per placement, named by its handle, laid out in the tabs
and rows of the layout, with the label, instructions, tip and warning of its placement.

```php
use Phil\FieldLayoutBundle\Infrastructure\Form\FieldLayoutType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\NotBlank;

$form = $this->createForm(FieldLayoutType::class, $course->values(), [
    'layout' => 'course',
    'fields' => [
        'title' => [TextType::class, ['constraints' => [new NotBlank()]]],
        'price' => TextType::class,
        'topics' => [ChoiceType::class, ['choices' => $topics, 'multiple' => true, 'expanded' => true]],
    ],
    'context' => ['is_staff' => $this->isGranted('ROLE_ADMIN')],
]);
```

## Options

| Option | Default | What it does |
|---|---|---|
| `layout` | required | The layout, or the name of a layout of the configuration or of a source. |
| `fields` | required | The form type of each field the layout places, by field: a type class, or `[type class, options]`. Every field the layout places needs one, and no other is accepted. |
| `context` | `[]` | Values of context variables, by name, before those of the permissions and providers; see [Context](context.md). |

A field placed twice gives two children, under two handles, with the same type and options. The child's
`property_path` is its handle; the placement's label replaces the field's own, and its instructions become the child's
`help`. A placement without a label keeps the label of the field's options.

## Data

The data is an array of the record's values, by handle, and a valid submission gives the same array: the values written
replace those stored, and every other key of the array, of handles not written or outside the layout, is kept as it was.

## The judgement on the server

When a request comes, the layout is judged before any child reads it, whatever the browser showed, locked or sent:

- A placement whose visibility condition does not hold is hidden: it is neither read from the request, nor validated,
  nor written, and the conditions after it read it as `null`; when it is always saved and editable, its submitted value
  is read, validated and written all the same.
- A shown placement whose editability condition does not hold is read-only: its stored value is kept and read by the
  conditions after it, whatever was submitted.
- A shown, editable placement is read, validated and written with its submitted value.
- A handle the request leaves out keeps its stored value, except a checkbox and a multiple choice, which a browser
  leaves out when nothing is checked: they are read as unchecked and as no choice.

A child that is not written is rebuilt disabled, with its own type and options, for the rest of the submission: Symfony
neither reads it from the request, nor validates it, nor maps it to the data. Rendered again after a refused submission,
it is shown as the application built it, enabled unless its options disable it.

The conditions read the values as the browser's controllers read them, so that both decide alike: the submitted texts
as sent, an empty text as no value, a checkbox as true or false, the checked choices as a list. The stored values are
read the same way, from what the form renders: a date as its text, a checkbox as checked or not.

## The context variables

The conditions read the context variables the layout declares beside its handles. The form reads them once, when it is
built, from its `context` option, then from the permissions and the providers; see [Context](context.md).
