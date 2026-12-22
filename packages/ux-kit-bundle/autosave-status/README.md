# AutosaveStatus

The status of a form's draft, for the autosave controller of `phil/forms-autosave-bundle`: a polite live region the
controller writes what it did in — saved, restored, discarded —, and the notice of a restored draft or of a newer one
saved from another device or tab, hidden until then, with its buttons. It is written inside a form whose tag carries
the controller, which the option `autosave: true` of the form gives.

```twig {"preview":true}
<twig:AutosaveStatus />
```

## Installation

::: installation

## Usage

```twig
{{ form_start(form) }}
    <twig:AutosaveStatus />
    {{ form_widget(form) }}
{{ form_end(form) }}
```

## Texts

The words come from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page; the
application overrides any of them in its own catalog: `autosave_status.discard`, `autosave_status.dismiss` and
`autosave_status.use_server`. `discardLabel`, `dismissLabel` and `useServerLabel` replace one for a single page. They
are worded as those of `phil/forms-autosave-bundle`.
