# CopyButton

A button that copies a text, given or read from another element, and says so.

```twig {"preview":true}
<twig:CopyButton text="https://example.com/invite" />
```

## Installation

::: installation

## Usage

```twig
<twig:CopyButton text="https://example.com/invite" />
```

## Accessibility

What happened is written on the button and in a polite live region. The button stays hidden where the browser offers no clipboard, which needs a secure context.

## Texts

The words come from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page; the
application overrides any of them in its own catalog: `copy_button.label`, `copy_button.copied` and
`copy_button.failed`. `label`, `copiedLabel` and `failedLabel` replace one for a single page.
