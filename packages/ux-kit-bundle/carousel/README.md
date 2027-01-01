# Carousel

Slides in a row, on native scroll snapping: they scroll by touch, trackpad and keyboard without JavaScript; the controller adds the buttons, the arrows and, on request, the automatic play. `::scroll-button()` being in one engine alone, the buttons do not rely on it.

```twig {"preview":true}
<twig:Carousel label="Photos">
    <twig:Carousel:Content>
        <twig:Carousel:Item>One</twig:Carousel:Item>
        <twig:Carousel:Item>Two</twig:Carousel:Item>
    </twig:Carousel:Content>
    <twig:Carousel:Previous />
    <twig:Carousel:Next />
</twig:Carousel>
```

## Installation

::: installation

## Usage

```twig
<twig:Carousel label="Photos">
    <twig:Carousel:Content>
        <twig:Carousel:Item>One</twig:Carousel:Item>
        <twig:Carousel:Item>Two</twig:Carousel:Item>
    </twig:Carousel:Content>
    <twig:Carousel:Previous />
    <twig:Carousel:Next />
</twig:Carousel>
```

## Accessibility

A named region, its slides announced as such and each named by its position, "2 of 5", or by its own `label`. The slides scroll in a group of the same name, which takes the focus: the arrows scroll it without a script too (WCAG 2.1.1). Automatic play has a pause button, holds while the carousel is hovered or focused, and never runs under `prefers-reduced-motion` (WCAG 2.2.2). At the first and the last slide, the button that leads nowhere is `aria-disabled` rather than `disabled`, and keeps the focus.

## Texts

The words come from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page;
the application overrides any of them in its own catalog: `carousel.label`, `carousel.role`, `carousel.pause`,
`carousel.play`, `carousel.slide`, `carousel.slide_role`, `carousel.previous` and `carousel.next`. `label`,
`roleDescription`, `pauseLabel`, `playLabel` and `slideLabel` replace one for a single page. The `roleDescription` of a
slide and the `text` of the buttons do so for their part.
