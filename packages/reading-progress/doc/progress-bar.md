# Progress bar

A reading bar that fills as the page scrolls needs no JavaScript: a scroll-driven animation moves it, and the browser
runs it off the main thread. The package ships no stylesheet; an application copies this recipe into its own.

```html
<div class="reading-progress" aria-hidden="true"></div>
```

```css
.reading-progress {
    position: fixed;
    inset-block-start: 0;
    inset-inline: 0;
    block-size: 0.25rem;
    background: currentColor;
    transform: scaleX(0);
    transform-origin: left center;
    animation: reading-progress linear both;
    animation-timeline: scroll(root block);
}

.reading-progress:dir(rtl) {
    transform-origin: right center;
}

@keyframes reading-progress {
    to {
        transform: scaleX(1);
    }
}

@supports not (animation-timeline: scroll()) {
    .reading-progress {
        display: none;
    }
}

@media (prefers-reduced-motion: reduce) {
    .reading-progress {
        display: none;
    }
}
```

- The bar is decorative: `aria-hidden="true"` keeps it out of assistive technologies, which read the percent in words
  instead.
- A browser without scroll-driven animations shows no bar rather than a bar stuck at 0.
- A reader who asks for reduced motion sees no bar, as for every other animation tied to scrolling; an application
  whose own setting forces reduced motion, such as a `data-motion="reduce"` attribute, hides it under that setting too.
- The bar follows the scroll of the page, not the stored progress: it shows where the reader is, not how far they
  got.

## The percent in words

Where the page shows how far the reader got, as in a list of chapters, it writes the stored percent in words, with a
`<progress>` element when a bar helps:

```html
<p>
    <progress max="100" value="64" aria-labelledby="chapter-3-read"></progress>
    <span id="chapter-3-read">64 % read</span>
</p>
```

The value is `Progress::$furthestPercent`; the words are translated by the application.
