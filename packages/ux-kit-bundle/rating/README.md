# Rating

A note out of a number of stars: radio buttons with a name, a single image without one, in half stars.

```twig {"preview":true}
<twig:Rating label="Your note" name="note" :value="3" clearLabel="No note" />
```

## Installation

::: installation

## Usage

```twig
<twig:Rating label="Your note" name="note" :value="3" clearLabel="No note" />
```

In a form, a note between two stars is kept as a choice of its own, in words, until a star is chosen. `required` wins
over `clearLabel`. Read-only, the stars are drawn to the nearest half, and the exact note is read.

## Accessibility

The radio buttons give the keyboard and the form, in both directions; each star is read by `starLabel`. Read-only, the whole note is one image with one name. Stars keep a target of 2.75rem, and under forced colours a system colour tells them apart.

## Texts

The text comes from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page; the
application overrides it in its own catalog: `rating.star`. `starLabel` replaces it for a single page. `{value}` is
written in the language of the page: 3.5 is `3,5` in French.
