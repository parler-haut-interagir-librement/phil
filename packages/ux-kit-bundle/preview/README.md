# Preview

An example of a component: its scene, light or dark apart from the page, and its code to copy.

```twig {"preview":true}
<twig:Preview id="a-button" title="A button" code="<twig:Button>Save</twig:Button>"><twig:Button>Save</twig:Button></twig:Preview>
```

## Installation

::: installation

## Usage

### The code

`code` is shown as text, never rendered: the scene is the content of the component. It is coloured by
`phil/highlight-bundle`, in the language `language`, where the bundle is installed, and written plain elsewhere.

```twig
<twig:Preview id="alert" title="A warning" :code="source" :isOpen="true">
    <twig:Alert variant="warning">…</twig:Alert>
</twig:Preview>
```

`lang` is the language of the scene, where the example is not written in that of the page.

### A page the reader resizes

With `src`, the scene is a page of the site in a frame. Its media queries answer to the width of the frame, which three
buttons, the arrows and the pointer change, down to 320 pixels.

```twig
<twig:Preview id="card-frame" title="A card on a phone" src="/examples/card" />
```

The page must allow the site to frame it: `X-Frame-Options: DENY` and `frame-ancestors 'none'` refuse it, `SAMEORIGIN` and
`'self'` do not. The scheme of the scene reaches a page of the same origin alone.

## Accessibility

A section named by its title. The code scrolls at the keyboard, in a region named by its label and by the title. The
handle of the frame is a `separator` with its width in words: the arrows move it by 16 pixels, by 64 with Shift, Home and
End to its bounds; the three buttons do the same without a drag (WCAG 2.5.7). The handle, the buttons and the choice of
the scheme stay hidden without a script, which they need.

## Texts

The words come from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page; the
application overrides any of them in its own catalog: `preview.code`, `preview.theme`, `preview.width`,
`preview.widths`, `preview.full` and `preview.resize`.
