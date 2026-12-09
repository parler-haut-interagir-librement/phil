# SkipLink

A link past the blocks repeated on every page, such as the header and the navigation, hidden until the keyboard reaches
it.

```twig {"preview":true}
<twig:SkipLink />
```

## Installation

::: installation

## Usage

```twig
<body>
    <twig:SkipLink text="Skip to main content" />
    <header>…</header>
    <main id="main">…</main>
</body>
```

`target` names another identifier, such as that of a search form: `<twig:SkipLink target="search" text="Skip to the
search" />`.

## Accessibility

The first link of the page, so that the first press of Tab shows it; it stays in the accessibility tree while hidden,
and phil-ux shows it with the focus (WCAG 2.4.1, 2.4.7). Following the link, the browser scrolls to the target and
starts the next press of Tab from it, without `tabindex` on the target.
