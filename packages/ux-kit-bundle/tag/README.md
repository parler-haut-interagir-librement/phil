# Tag

A short label, which a button can take away.

```twig {"preview":true}
<twig:Tag label="Symfony" :removable="true" name="tags[]" />
```

## Installation

::: installation

## Usage

```twig
<twig:Tag label="Symfony" :removable="true" name="tags[]" />
```

## Accessibility

The button is named by `removeLabel` and stays hidden without a script. Once the tag is gone, the focus goes to the tag beside it, or to the list. `tag:remove` can be cancelled, for a server to answer first.

## Texts

The text comes from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page; the
application overrides it in its own catalog: `tag.remove`. `removeLabel` replaces it for a single page. `{label}` is the
label of the tag.
