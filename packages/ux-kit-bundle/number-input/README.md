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

The field keeps its keyboard: the arrows, Page Up and Page Down as the browser gives them. As in the spin button of WAI-ARIA, the buttons are for the pointer and left out of the Tab order; they stop at the limits and stay hidden without a script.

## Texts

The words come from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page; the
application overrides any of them in its own catalog: `number_input.decrement` and `number_input.increment`.
`decrementLabel` and `incrementLabel` replace one for a single page.
