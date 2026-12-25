# Playground

An example whose props the reader changes, rendered again by the server at each choice.

```twig {"preview":true}
<twig:Playground id="try-a-button" title="A button" action="https://example.com/playground/button" :controls="[{name: 'disabled', type: 'bool', value: false}, {name: 'variant', type: 'choice', values: ['primary', 'danger'], value: 'primary'}]"><twig:Button>Save</twig:Button></twig:Playground>
```

## Installation

::: installation

## Usage

The page at `action` renders the same playground, with the same `id`, from the choices of its query, `props[variant]`:
the controller takes the scene and the code from it. It is a page like any other, which the button Apply opens where no
script runs.

```twig
{# templates/playground.html.twig #}
<twig:Playground id="button" title="Button" action="{{ path('playground') }}" :controls="controls" :code="code">
    <twig:Button :variant="variant">Save</twig:Button>
</twig:Playground>
```

`lang` is the language of the scene, where the example is not written in that of the page. Let the server accept the values it offers and no other: a choice is a text of the reader.

## Accessibility

A named form of labelled controls, each a checkbox or a select of the browser. A choice changes the scene beside it and
nothing else: the focus stays on the control, the scene is `aria-busy` while it is rendered, and a `status` says that it
was, or that it could not be.

## Texts

The words come from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page; the
application overrides any of them in its own catalog: `playground.controls`, `playground.apply`, `playground.unset`,
`playground.updated` and `playground.failed`.
