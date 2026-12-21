# Alert

A message that stands out: an error, a confirmation.

```twig {"preview":true}
<twig:Alert variant="danger">
    <twig:Alert:Title>Not saved</twig:Alert:Title>
    <twig:Alert:Description>The title is missing.</twig:Alert:Description>
</twig:Alert>
```

## Installation

::: installation

## Usage

```twig
<twig:Alert variant="danger">
    <twig:Alert:Title>Not saved</twig:Alert:Title>
    <twig:Alert:Description>The title is missing.</twig:Alert:Description>
</twig:Alert>

<twig:Alert variant="success" role="status">
    <twig:Alert:Description>The draft is saved.</twig:Alert:Description>
</twig:Alert>
```

`variant` takes the shared vocabulary of colours: `neutral` (the default), `primary`, `secondary`, which is neutral on
an alert, `success`, `warning` and `danger`. `destructive` is now `danger`, and `default` is `neutral`: an unknown value
fails the rendering where Twig is strict.

The alert and its parts are dressed by their `data-slot` in phil-ux, with no class; a colour writes its tone. An icon
placed first lies in a column of its own.

## Accessibility

The alert takes no role of its own: a notice rendered with the page is read in its flow, and a live region filled at
the load is announced by none. Give `role="status"` to a notice written after the load, and `role="alert"` only to an
urgent one, which interrupts what the reader hears. The title says the kind in words: the colour never says it alone.
