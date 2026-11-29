# Layouts

A `FieldLayout` is a list of `Tab` values, each a name, a label and a list of `Placement` values, and the names of the
context variables its conditions may read. It holds no field definition: a placement names the form field it renders,
which the application defines.

## Placements

| Setting | Meaning | Default |
|---|---|---|
| `field` | The form field the placement renders | — |
| `handle` | The key its value is kept under | The field |
| `width` | Its width, in quarters of its row: `Width::Quarter`, `Half`, `ThreeQuarters` or `Full` | `Full` |
| `label` | Its label, for this placement only | The field's own |
| `instructions`, `tip`, `warning` | Texts shown with it, for this placement only | None |
| `visibleWhen` | The rule under which it is shown | Always shown |
| `editableWhen` | The rule under which it is editable | Always editable |
| `alwaysSave` | Whether its value is written when it is hidden | `false` |

Fields, handles, tabs, field sets and context variables are named by a letter or `_`, then up to 63 letters, digits or
`_`. A label is a text of 1 to 255 characters; instructions, tips and warnings 1 to 2,000. The texts are given as they
are, to be translated and escaped where they are shown.

A handle is placed once in a layout and is never a context variable. To place a field twice — the same date picker for
a start and an end, or a price shown in two tabs and edited in one — give each placement a handle of its own; each
keeps its own value.

## Rows

`Tab::rows()` puts the placements of a tab in rows of four quarters, in order: a placement starts a new row when it does
not fit in what is left of the current one. A half, a quarter and a quarter share a row; a three-quarter placement
followed by a half takes two rows.

## Field sets

A `FieldSet` is a named list of placements imported into tabs, each import under its own prefix of a letter or `_`
then up to 31 letters, digits or `_`. `FieldSet::import('billing_')` gives the placements with their handles prefixed,
and the names their conditions read that are handles of the set prefixed too; the names of context variables and of
handles outside the set are kept. An address set imported under `billing_` and `shipping_` gives `billing_street` and
`shipping_street`, each with its own conditions.

## Declared by attributes

```php
use Phil\FieldLayout\Attribute\LayoutTab;
use Phil\FieldLayout\Attribute\Place;
use Phil\FieldLayout\AttributeLayoutReader;
use Phil\FieldLayout\Width;

#[LayoutTab('general', 'General')]
#[LayoutTab('pricing', 'Pricing')]
final class CourseForm
{
    #[Place('general', label: 'Course title', tip: 'Shown in the catalogue.')]
    #[Place('pricing', handle: 'title_in_pricing', width: Width::Half)]
    public string $title = '';

    #[Place('pricing', width: Width::Half, editableWhen: ['var' => 'is_staff'])]
    public ?int $price = null;
}

$layout = new AttributeLayoutReader()->read(CourseForm::class, ['is_staff']);
```

The tabs are read in the order of their `#[LayoutTab]` attributes; within each tab, the placements in the order of the
properties. A property placed in a tab the class does not declare, or a tab declared twice, is refused. The layout is
then built by `ArrayLayoutReader`, which checks it as any definition.

## The definition as arrays

`ArrayLayoutReader::read()` reads a definition as a YAML or JSON file, or a PHP array, gives it:

```yaml
context: [is_staff]
sets:
  address:
    - { field: street }
    - { field: city, width: 2, visible_when: { var: street } }
tabs:
  - name: general
    label: General
    fields:
      - { field: title, label: Course title, tip: Shown in the catalogue. }
      - { field: price, width: 2, editable_when: { var: is_staff } }
      - { import: address, prefix: billing_ }
```

A placement takes the keys `field`, `handle`, `width` (1 to 4), `label`, `instructions`, `tip`, `warning`,
`visible_when`, `editable_when` and `always_save`; an import takes `import` and `prefix`. Any other key, a value of the
wrong kind, an unknown field set or a rule outside the subset is refused with `InvalidLayout`, which names the
placement in `$handle` when there is one. A layout has 1 to 50 tabs, at most 50 context variables and at most 500
placements, imports included.

`FieldLayout::toArray()` writes the layout as a definition the reader reads back to the same layout, the imports in
place under their prefixes: what an application stores or caches.
