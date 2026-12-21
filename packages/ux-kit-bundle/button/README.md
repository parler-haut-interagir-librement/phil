# Button

A button, or a link that looks like one with `as="a"`.

```twig {"preview":true}
<twig:Button variant="secondary">Save</twig:Button>
```

## Installation

::: installation

## Usage

```twig
<twig:Button type="submit">Save</twig:Button>
<twig:Button type="submit" variant="danger">Delete the project</twig:Button>
<twig:Button as="a" href="/events" variant="link">All events</twig:Button>
<twig:Button variant="ghost" size="sm" aria-pressed="true">Month</twig:Button>
<twig:Button :loading="true">Sending</twig:Button>
```

`variant` takes the shared vocabulary of colours: `primary` (the default), `secondary`, `success`, `warning`, `danger`
and `neutral`. `outline`, `ghost` and `link` are looks, kept in `variant` until they become props of their own.
`destructive` is now `danger`, and `default` is `primary`: an unknown value fails the rendering where Twig is strict.

A button is dressed by its element in phil-ux: the primary one writes no class, the others the class of their colour.
A link takes `isButton`, since nothing tells the stylesheet it should look like a button.

## Accessibility

A toggle takes `aria-pressed`, a link to the page shown `aria-current`: any attribute reaches the element. With
`loading` the button says `aria-busy` and stays enabled, keeping its focus and its name. `danger` is a colour: the
label says what is destroyed, and an action that cannot be undone asks through `AlertDialog`. A button of size `icon`
needs an `aria-label`.
