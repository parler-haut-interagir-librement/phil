# Select

The `select` element of the browser, to choose one option from a list, submitted with the form under its `name`. Where the browser supports `appearance: base-select`, phil-ux dresses its button and its list to the theme, and an option may hold markup such as an icon; elsewhere it is the select of the system. No JavaScript: the list, the keys, the typeahead and the announcements are the browser's.

```twig {"preview":true}
<twig:Select name="country" aria-label="Country">
    <twig:Select:Option value="">Choose a country</twig:Select:Option>
    <twig:Select:OptGroup label="North America">
        <twig:Select:Option value="ca" selected>Canada</twig:Select:Option>
        <twig:Select:Option value="mx">Mexico</twig:Select:Option>
    </twig:Select:OptGroup>
</twig:Select>
```

## Installation

::: installation

## Usage

```twig
<twig:Field for="country">
    <twig:Field:Label>Country</twig:Field:Label>
    <twig:Select name="country" size="sm" required>
        <twig:Select:Option value="">Choose a country</twig:Select:Option>
        <twig:Select:OptGroup label="North America">
            <twig:Select:Option value="ca">Canada</twig:Select:Option>
            <twig:Select:Option value="mx" disabled>Mexico</twig:Select:Option>
        </twig:Select:OptGroup>
    </twig:Select>
</twig:Field>
```

`size="sm"` writes `data-size="sm"`, which phil-ux reads; any other attribute, `name`, `required`, `disabled`, `multiple`, goes to the `select`. A `multiple` select, or one with a `size`, stays a native list box. Searching in the list, choosing as tags or loading the options with `fetch` belong to a combobox, not to this recipe.

## Accessibility

The browser gives the list its roles, its keys (the arrows, Home, End, Enter, Space, Escape, the first letters) and its announcements; name it with a `Label`, a `Field:Label` or `aria-label`. In a `Field`, it takes the field's identifier and its `aria-describedby` and `aria-invalid`.
