# Conditions and submissions

## The rules

`visible_when` and `editable_when` are rules of the JsonLogic subset of `phil/form-logic`: comparisons, `and`, `or`,
`!`, `in`, intervals, `missing` and simple arithmetic, bounded in size and depth. A rule reads variables by `var`:

```yaml
- { field: guest_name, visible_when: { var: bringing_guest } }
- { field: price, editable_when: { in: [{ var: role }, [editor, owner]] } }
```

## What a rule may read

A rule reads the handles placed before its own placement, in reading order — tab after tab, placement after
placement —, and the context variables the layout declares. A rule reading a later handle, its own, or a name that is
neither is refused when the layout is built. One pass in reading order then decides every placement, on the server and
in the browser alike. A variable with dots, such as `address.city`, is read by its first segment.

Context variables are what the layout depends on beside the form: whether the person editing is staff, the state of
the record. The application gives their values when it judges a submission; a declared variable it leaves out reads as
`null`, and any key it gives that the layout does not declare is ignored.

`FieldLayout::check()` checks the rules against the types of the fields and context variables, as a `Schema` of
`phil/form-logic` gives them: a rule comparing a choice with a value it never takes is refused then.

## In the browser

`FieldLayout::visibility()` gives the visibility rules as the `FormLogic` of `phil/form-logic`, whose Stimulus
controller shows and hides the fields as the form is filled; `FieldLayout::editability()` gives the rules to edit,
by handle, as JsonLogic, to lock fields the same way. What the browser shows is a convenience: the server decides.

## On the server

`LayoutJudge::judge($layout, $submitted, $stored, $context)` decides one submission, placement by placement in reading
order, and gives a `Decision`:

| The placement | Its state | Validated and written | The rules after it read |
|---|---|---|---|
| Shown and editable, its handle submitted | `PlacementState::Editable` | Yes, the submitted value | The submitted value |
| Shown and editable, its handle left out | `PlacementState::Editable` | No | The stored value |
| Shown, not editable | `PlacementState::ReadOnly` | No, whatever was submitted | The stored value |
| Hidden | `PlacementState::Hidden` | No | `null` |
| Hidden, always saved and editable, its handle submitted | `PlacementState::Hidden` | Yes, the submitted value | `null` |

`Decision::$values` holds the values to write, by handle, and nothing else of the submission: a key that is no handle
of the layout is dropped. `Decision::validated()` lists the same handles: nothing is written that is not validated,
and nothing is validated that the person could not see and change, except an always-saved placement. `state()`,
`isVisible()`, `isEditable()`, `hidden()` and `readOnly()` tell the rest.

A Symfony form submits every child, empty or not, so an application that passes the form's data validates every
editable placement. A hidden placement reads as `null` to the rules after it, as it does in the browser, whatever its
stored value.
