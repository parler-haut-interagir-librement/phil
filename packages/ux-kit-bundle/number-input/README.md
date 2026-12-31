# NumberInput

A number field with a button on each side.

```twig {"preview":true}
<twig:NumberInput label="Guests" name="guests" :value="2" :min="1" :max="8" />
```

## Installation

::: installation

## Usage

```twig
<twig:NumberInput label="Guests" name="guests" :value="2" :min="1" :max="8" />
```

## Accessibility

The field keeps its keyboard: the arrows, Page Up and Page Down as the browser gives them. As in the spin button of
WAI-ARIA, the buttons are for the pointer and left out of the Tab order, and stay hidden without a script.

A button that has no step left to give is `aria-disabled`, not `disabled`, so that the one just pressed keeps the focus:
with `:min="12" :max="30" :step="12"`, the last step is 24. Both are `disabled` with the field. With `step="any"`, each
adds or takes one, up to the limit.

## Texts

The words come from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page; the
application overrides any of them in its own catalog: `number_input.decrement` and `number_input.increment`.
`decrementLabel` and `incrementLabel` replace one for a single page.
