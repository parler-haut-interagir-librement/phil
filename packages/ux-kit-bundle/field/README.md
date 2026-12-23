# Field

A form field: its label, its control, its help and its errors, together; and sets of fields under a legend.

```twig {"preview":true}
<twig:Field for="email" :described="true" :invalid="true">
    <twig:Field:Label>Email address</twig:Field:Label>
    <twig:Input type="email" name="email" />
    <twig:Field:Description>The address we write to.</twig:Field:Description>
    <twig:Field:Error :errors="['This address is already taken.']" />
</twig:Field>
```

## Installation

::: installation

## Usage

```twig
<twig:Field for="email" :described="true" :invalid="true">
    <twig:Field:Label>Email address</twig:Field:Label>
    <twig:Input type="email" name="email" />
    <twig:Field:Description>The address we write to.</twig:Field:Description>
    <twig:Field:Error :errors="['This address is already taken.']" />
</twig:Field>
```

## Accessibility

With `for`, the field ties its parts to its control: the label points at it, the description and the error take the
identifiers `<for>-description` and `<for>-error`, and an `Input`, a `Textarea`, a `Select`, a `Checkbox` or a
`Switch` inside takes the identifier, `aria-describedby` naming the description when `described` says one follows and
the error while the field is invalid, and `aria-invalid`; so do the field of a `NumberInput`, a `ColorPicker`, a
`FileInput` or a `DatePicker`, and the trigger of a `Select`. What the application writes on the control or the parts
wins. Without `for`, the application writes these attributes itself. A field links one control: for a `RadioGroup`,
the group takes the description and the state, and each radio button without an `id` takes `<for>-<value>`; name the
group with a `Field:Set` and its `Field:Legend` around the field. For loose radio buttons, put a field around each, in
a `Field:Set`. The error is written only when there is one, and the control names it; it has no role of its own: give it `role="alert"` when a script writes it later. A `Field:Set` is a
`fieldset`, its `Field:Legend` the name of the group. An `ErrorSummary` above the form gathers the errors of its fields.
