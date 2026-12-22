# Accordion

Sections that open and close, on `details` and `summary`, with no script: the browser keeps one open at a time through
the `name` its items share.

```twig {"preview":true}
<twig:Accordion id="faq" defaultValue="price">
    <twig:Accordion:Item value="price">
        <twig:Accordion:Trigger>Is it free?</twig:Accordion:Trigger>
        <twig:Accordion:Content>Yes.</twig:Accordion:Content>
    </twig:Accordion:Item>
    <twig:Accordion:Item value="where">
        <twig:Accordion:Trigger>Where?</twig:Accordion:Trigger>
        <twig:Accordion:Content>In Montreal.</twig:Accordion:Content>
    </twig:Accordion:Item>
</twig:Accordion>
```

## Installation

::: installation

## Usage

```twig
<twig:Accordion id="faq" defaultValue="price">
    <twig:Accordion:Item value="price">
        <twig:Accordion:Trigger>Is it free?</twig:Accordion:Trigger>
        <twig:Accordion:Content>Yes.</twig:Accordion:Content>
    </twig:Accordion:Item>
    <twig:Accordion:Item value="where">
        <twig:Accordion:Trigger>Where?</twig:Accordion:Trigger>
        <twig:Accordion:Content>In Montreal.</twig:Accordion:Content>
    </twig:Accordion:Item>
</twig:Accordion>
```

`multiple` lets several stay open: the items then share no `name`. `defaultValue` opens one item, or several given as a
list; `open` on an item opens it too.

The accordion and its parts are dressed by their `data-slot` in phil-ux, with no class; a `class` given is written on
them.

## Accessibility

Each `summary` is a button the browser focuses and toggles with Enter and Space, in the order of the page. No arrow
key moves between the summaries: Tab does, as on any disclosure. Each content is a `region` named by its summary. A
disabled item is `inert`: it can neither be focused nor opened.

The props, states, edge cases and tests of the component are in its [`component.json`](component.json).
