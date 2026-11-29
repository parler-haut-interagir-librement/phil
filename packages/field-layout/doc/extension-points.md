# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep layouts in YAML, JSON or a settings column | Parse them into arrays and call `ArrayLayoutReader::read()`; store `FieldLayout::toArray()` |
| Declare a layout beside a form class | Put `#[LayoutTab]` on the class and `#[Place]` on its properties, and call `AttributeLayoutReader::read()` |
| Reuse a group of placements | Declare a field set under `sets` and import it under a prefix, or call `FieldSet::import()` |
| Depend on who edits or on the record's state | Declare context variables and give their values to `LayoutJudge::judge()` |
| Check the rules against the field types | Build a `Schema` of `phil/form-logic` and call `FieldLayout::check()` |
| Show, hide and lock fields in the browser | Give `FieldLayout::visibility()` to the Stimulus controller of `phil/form-logic`, and replay `editability()` |
| Render the form | Build the form children from `FieldLayout::placements()` and lay them out by `Tab::rows()` |
| Read rules with other limits | Pass a `JsonLogicReader` of `phil/form-logic` to `ArrayLayoutReader` |

## What is stable

- The keys of the definition read by `ArrayLayoutReader` and written by `FieldLayout::toArray()`.
- The values of `Width` and `PlacementState`, fit for database columns.
- The order in which `LayoutJudge` decides and what it writes: changing them would change what a submission stores,
  so they change only with a minor version, said in the CHANGELOG.

## Exceptions

Every exception implements `Exception\FieldLayoutExceptionInterface`. `Exception\InvalidLayout` is a layout the package
refuses to build — a name out of shape, a handle placed twice, a rule reading a later handle, a key it does not know,
a rule that does not fit the types; its `handle` property names the placement, when there is one.
