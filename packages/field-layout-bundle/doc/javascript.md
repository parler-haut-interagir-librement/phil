# JavaScript

When the root form has conditions, the form writes two controllers on its element, served as
[Installation](installation.md#the-stimulus-controllers) says:

```html
<form data-controller="phil--field-layout-bundle--lock phil--form-logic--logic"
      data-phil--form-logic--logic-steps-value="[…]">
```

## The logic controller

The steps are those of `phil/form-logic`, built by `BrowserRules` from the layout, in reading order: for each
placement, its editability as a computed variable of type `boolean` named `@editable:` and its handle, then its
visibility as a field condition. The logic controller shows and hides each `[data-form-logic-field]` wrapper as the
form is filled, disables the controls of a hidden one so that the browser does not send them, and dispatches what it
computed. The context variables are written in, as [Context](context.md#in-the-browser) says.

The controller reads a control by the name it answers: `course[title]` as `title`. The layout form is then the root form,
or a form whose children are named one level deep; a widget of several controls, a date in three selects for instance,
is read by each of its own names, and a condition on it reads it best as a single control.

## The lock controller

The lock controller listens to the logic controller's `change` event. For each `[data-field-layout-handle]` whose
variable `@editable:<handle>` it computed, it locks the placement when the variable is not true and unlocks it
otherwise:

- a locked control gets back the value it was rendered with, the stored one, as the server keeps it; a value put back
  makes the logic controller judge again;
- a text is `readonly`; a checkbox, a radio button or a select ignores the clicks and keys that would change it, the
  `Tab`, `Shift` and `Escape` keys aside;
- every locked control is marked `aria-readonly="true"` and `data-field-layout-locked`.

It dispatches `phil--field-layout-bundle--lock:change`, with the handles locked in `detail.locked`. A form whose
placements have no editability condition gets the logic controller alone, and a form without any condition neither.

A nested layout form writes nothing on the page's form: its view gives the attributes in `field_layout_attr`, for the
application to write on its own form element:

```twig
{{ form_start(form, {attr: form.layout.vars.field_layout_attr}) }}
```
