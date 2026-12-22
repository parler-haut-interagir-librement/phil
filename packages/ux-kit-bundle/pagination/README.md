# Pagination

The links between the pages of a list.

```twig {"preview":true}
<twig:Pagination>
    <twig:Pagination:Content>
        <twig:Pagination:Item><twig:Pagination:Previous href="?page=1" /></twig:Pagination:Item>
        <twig:Pagination:Item><twig:Pagination:Link href="?page=2" :active="true">2</twig:Pagination:Link></twig:Pagination:Item>
        <twig:Pagination:Item><twig:Pagination:Ellipsis /></twig:Pagination:Item>
        <twig:Pagination:Item><twig:Pagination:Next href="?page=3" /></twig:Pagination:Item>
    </twig:Pagination:Content>
</twig:Pagination>
```

## Installation

::: installation

## Usage

```twig
<twig:Pagination>
    <twig:Pagination:Content>
        <twig:Pagination:Item><twig:Pagination:Previous href="?page=1" /></twig:Pagination:Item>
        <twig:Pagination:Item><twig:Pagination:Link href="?page=2" :active="true">2</twig:Pagination:Link></twig:Pagination:Item>
        <twig:Pagination:Item><twig:Pagination:Ellipsis /></twig:Pagination:Item>
        <twig:Pagination:Item><twig:Pagination:Next href="?page=3" /></twig:Pagination:Item>
    </twig:Pagination:Content>
</twig:Pagination>
```

## Accessibility

A `nav` named by `label`; the current page says `aria-current="page"`. On the first page, leave out the `href` of
`Pagination:Previous`, on the last one that of `Pagination:Next`, or give `null`: the link keeps its place, says
`aria-disabled="true"` and takes no focus.

## Texts

The words come from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page; the
application overrides any of them in its own catalog: `pagination.label`, `pagination.more`, `pagination.previous`,
`pagination.previous_label`, `pagination.next` and `pagination.next_label`. `label` and `text` replace one for a single
page. The `label` of a link holds its `text`, so that a voice command finds the words it shows (WCAG 2.5.3).
