# Templates

With TwigBundle, the bundle adds its form theme, `@PhilFieldLayout/form/theme.html.twig`, to `twig.form_themes`. The
form renders with `{{ form(form) }}` or `form_start`, `form_widget` and `form_end` as any form.

## Markup

```html
<form data-controller="phil--field-layout-bundle--lock phil--form-logic--logic"
      data-phil--form-logic--logic-steps-value="[…]">
    <div id="course">
        <fieldset id="course-tab-general" data-field-layout-tab="general">
            <legend>General</legend>
            <div data-field-layout-row>
                <div data-field-layout-handle="title" data-form-logic-field="title" data-field-layout-width="4"
                     data-field-layout-state="editable">
                    <label for="course_title">Course title</label>
                    <input id="course_title" name="course[title]" aria-describedby="course_title-tip">
                    <p id="course_title-tip" data-field-layout-tip>Shown in the catalogue.</p>
                </div>
            </div>
        </fieldset>
    </div>
</form>
```

| Element | What it carries |
|---|---|
| `fieldset[data-field-layout-tab]` | A tab, its label as the legend, its id the form's id, `-tab-` and the tab's name. |
| `[data-field-layout-row]` | A row of quarters. |
| `[data-field-layout-handle]` | A placement: its handle, its width in quarters (`data-field-layout-width`, 1 to 4), its state (`editable`, `read_only` or `hidden`), and `hidden` when hidden. |
| `[data-field-layout-tip]`, `[data-field-layout-warning]` | The tip and the warning of the placement, after its help. |

The labels of the tabs and the label, instructions, tip and warning of each placement are translated in the form's
translation domain, unless it is `false`. A read-only placement renders its widget with `readonly`,
`aria-readonly="true"` and `data-field-layout-locked`. The widget is described by its help, its errors, its tip and its
warning, in that order, through `aria-describedby`.

Each placement's row is the bundle's block `phil_field_layout_entry_row`, its widget the field's own. A theme of the
application overrides `phil_field_layout_widget`, to show the tabs as tabs with the tabs recipe of the UX kit for
instance, or `phil_field_layout_entry_row`.

## Styles

The theme writes no class: the rows and widths are data attributes a stylesheet reads. A grid of four columns lays them
out:

```css
[data-field-layout-row] {
    display: grid;
    gap: var(--phil-space-md, 1rem);
    grid-template-columns: repeat(4, minmax(0, 1fr));
}

[data-field-layout-width="1"] { grid-column: span 1; }
[data-field-layout-width="2"] { grid-column: span 2; }
[data-field-layout-width="3"] { grid-column: span 3; }
[data-field-layout-width="4"] { grid-column: span 4; }

@media (width < 40rem) {
    [data-field-layout-handle] { grid-column: 1 / -1; }
}
```

## Accessibility

Each tab is a `fieldset` with its `legend`, read as a group. A hidden placement has the `hidden` attribute and its
controls disabled by the logic controller, so that assistive technology skips it and the browser sends nothing of it.
A read-only placement stays focusable and readable, announced as read-only, its value shown: a text is `readonly`, and
the lock controller keeps a checkbox, a radio button or a select from changing without disabling it.
