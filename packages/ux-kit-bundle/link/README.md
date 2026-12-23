# Link

A link that says in words what its colour or its window alone would say.

```twig {"preview":true}
<p>Read <twig:Link href="/guide">the guide</twig:Link>, or <twig:Link href="https://example.org" isExternal>the site of the project</twig:Link>.</p>
```

## Installation

::: installation

## Usage

```twig
<twig:Link href="/guide">The guide</twig:Link>
```

## Examples

### Alone

`isInline` is true by default: a link in a sentence stays underlined, never told from the text by its colour alone. A link that stands alone, in a menu or a list, is underlined under the pointer and the focus only.

```twig {"preview":true}
<twig:Link href="/guide" :isInline="false">The guide</twig:Link>
```

### To another site

`isExternal` opens a new window, with `rel="external noopener"`, and says so.

```twig {"preview":true}
<twig:Link href="https://example.org" isExternal>The site of the project</twig:Link>
```

### To a page still to be written

```twig {"preview":true}
<twig:Link href="/wiki/dragons" isWanted>Dragons</twig:Link>
```

## Accessibility

A real `a`, without a role nor a `title`. What `isExternal` and `isWanted` say is in its text, hidden from the eye and read by screen readers (WCAG 1.4.1, 3.2.5); a wanted link has dashes too, not only another colour. The words come from the catalogs `phil_ux_kit` of the bundle, in the language of the page.
