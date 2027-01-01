# Elements

The base layer, `phil.base`, dresses the HTML elements without a class.

| Elements | What they get |
|---|---|
| `*`, `::before`, `::after` | `box-sizing: border-box` |
| `html` | The sans-serif stack, the body line height, the text and surface colours, the brand as `accent-color` |
| `body` | No margin, the body size |
| `h1` to `h6` | The text scale from `3xl` down to `sm`, the tight line height, balanced lines |
| `p`, `ul`, `ol`, `dl`, `blockquote`, `pre`, `figure`, `table` | A bottom margin of `md`; `p` with pretty wrapping |
| `hgroup` | Its children without margins: an eyebrow and its heading read as one |
| `a` | The link colour, an underline drawn from the font, thicker on hover |
| `:focus-visible` | A ring of `--phil-color-focus`, 3:1 on the surface |
| `img`, `svg`, `video`, `canvas`, `picture` | Blocks, never wider than their container; an `svg` directly in a line of text, a link, a heading or a cell stays in the line: give an icon its `width` and `height` |
| `figcaption`, `small` | The small size; captions muted, each `small` in one on a line of its own |
| `figure > details` | The long description of a figure, close under it |
| `hr` | A rule of the border colour |
| `code`, `kbd`, `samp`, `pre` | The monospace stack; `pre` scrolls on the raised surface |
| `blockquote` | A brand rule on its start side |
| `mark` | The warning tint |
| `dt`, `dd` | A medium term, its description flush with it |
| `kbd`, `abbr[title]` | A key on the raised surface; a dotted underline |
| `time` | Tabular figures: its digits keep their width when a script writes it again |
| `article` | A card: the surface, a border, a radius, a shadow and its padding. The one that holds the `h1` is the page itself and takes no frame |
| `output` | Tabular figures: a computed value keeps its width while it changes |
| `[role="group"]` around buttons, inputs or selects | A row that wraps; a group of anything else keeps its layout |
| `[aria-busy="true"]` | A ring over the region, which stays usable; not `html`, `body` nor a button, which has [its own](components.md#buttons) |
| `[hidden]` | Hidden, whatever display a class sets; `until-found` is left to the browser |

## Forms

| Elements | What they get |
|---|---|
| `fieldset`, `legend` | A rounded frame, a medium title |
| `label` | A block over its control; beside it, at touch-target height, when it wraps a check box or a radio |
| Text inputs, `date`, `search` and the like, `select`, `textarea` | Full width, the height of a touch target (2.75rem), the loud neutral border, 3:1 on the surface |
| `::placeholder` | The muted text colour |
| `checkbox`, `radio`, `range`, `date`, the pickers | The browser's own controls, in the brand through `accent-color` and the scheme through `color-scheme`; a check box or a radio is 24 CSS pixels |
| `select` without `multiple` or `size` | The customizable select where the browser supports `appearance: base-select`: its button reads as a field, its list (`::picker(select)`) as a raised panel with the theme's options, its check mark (`::checkmark`) in the brand; the keys, the typeahead and the roles stay the browser's. Elsewhere, and as a list box, the native select |
| `color`, `file` | A framed swatch; `::file-selector-button` as a quiet button |
| `:user-valid` | The success border |
| `:user-invalid`, `[aria-invalid="true"]` | The danger border, doubled so that it does not lean on colour alone |
| `:disabled` | Faded, a not-allowed cursor |

`:user-valid` and `:user-invalid` wait for the reader to touch the field, so a blank form opens without errors.

### Symfony's forms

The markup of `form_row` is dressed as Symfony writes it, with no form theme to install.

| Markup | What it gets |
|---|---|
| `form div` holding a `label` or a button | The space between two rows |
| `label.required` | A star, hidden from screen readers, since the field carries `required` |
| The errors, a plain `ul` after the label or first in the form | No bullets, small, in the danger colour |
| `.help-text` | Small and muted, under the widget |
| A check box row, label first | The box before its label, without touching the order of the source |
| Expanded choices, siblings in a `div` | A box and its label on each line |

## Buttons

`button`, `input` of type `submit`, `button` or `reset`, and `[role="button"]`: solid and in the brand, 2.75rem high,
faded when disabled or `aria-disabled`. Hovering or pressing mixes the fill towards the text colour. See
[Components](components.md) for the other looks.

## Tables

| Elements | What they get |
|---|---|
| `table` | Full width, collapsed, tabular figures |
| `caption` | Small, muted, at the start |
| `th`, `td` | Start-aligned, a line under each row |
| `thead th`, `tfoot` | A heavy line of the loud neutral, a medium weight |
| `figure:has(> table)` | Scrolls a table too wide for the page |

Striped rows are the class `isStriped`.

### Tables of data

The styles above assume one level of column headers, the shape a screen reader announces reliably:

- one row of column headers in the `thead`, each a `th` with `scope="col"`;
- a row header, a `th` with `scope="row"`, at the start of each row that has one;
- no header cell over several columns or rows — no `colspan` or `rowspan` on a `th` — and no `headers` attribute:
  screen readers announce merged and multi-level headers unevenly, some reading only the first part of a compound
  header, phones often none, and `headers` does not make up for it;
- columns that belong together become a table of their own, with its `caption`, or one more column;
- a row of totals in the `tfoot` puts its header in the first column alone, the other cells empty or holding their
  totals.

```html
<table>
  <caption>Credits by course</caption>
  <thead>
    <tr><th scope="col">Course</th><th scope="col">Completed</th><th scope="col">Credits</th></tr>
  </thead>
  <tbody>
    <tr><th scope="row">Fire safety</th><td>2026-11-22</td><td>1.5</td></tr>
  </tbody>
  <tfoot>
    <tr><th scope="row">Total</th><td></td><td>1.5</td></tr>
  </tfoot>
</table>
```

The rule `table-header-levels` of `phil/accessibility-check` warns on a merged header cell and on a `thead` of several
rows of headers.

## Dialogs and popovers

| Elements | What they get |
|---|---|
| `dialog` | The whole width, at most `--phil-panel-md` or `--phil-dialog-size`, at most the height of the screen with the bars of a phone's browser shown, in `svh`, scrolling inside; modal or not |
| `dialog > footer` | Its actions at the end of the line |
| `dialog::backdrop` | `--phil-color-backdrop` |
| `html:has(dialog:modal)` | Holds the page still behind a modal |
| `[popover]` | A panel, centred by the browser; those of the components stand [against their button](components.md#panels-placed-against-a-button) |

They fade in and out where the browser can animate the top layer.

## Disclosures, navigation and gauges

| Elements | What they get |
|---|---|
| `details`, `summary` | A summary tall enough to touch; the content opens to `height: auto` where the browser allows it |
| `nav` lists | No bullets, in a row that wraps |
| `nav a` | The height of a touch target |
| `nav a[aria-current]` | The text colour and a bold weight |
| `progress` | A rounded bar in the brand; an indeterminate one travels, and stands still under reduced motion |
| `meter` | The same, success, warning or danger as the browser judges the value |

Every direction is a logical property, so a right-to-left page needs nothing more. The only physical axis is the
scrolling of tables, tab bars, code and carousels, written `overflow-x` because `overflow-inline` is not yet in every
browser this stylesheet supports.

Under `prefers-reduced-motion: reduce`, or below a root that carries `data-motion="reduce"`, every animation and
transition ends at once, the pseudo-elements of a view transition included. A scroll-driven animation, whose duration
spreads over the scroll range whatever its length, is put back on the document timeline and ends at once too. These
declarations are `!important` in the base layer, which makes them win over every later layer and over the site's own
styles.

## Lists without bullets

Safari with VoiceOver stops announcing a list, and how many items it holds, once its bullets are gone, unless the list
is in a `nav` or carries `role="list"`. Every component that takes the bullets off a `ul` or an `ol` therefore wants a
role on it: `role="list"`, redundant in the other browsers and harmless there, or the role of the widget the list is.

| Component | On | Role |
|---|---|---|
| `stepper`, `timeline`, `podium-places`, `activity-calendar-days` | an `ol` | `list` |
| `file-input-list`, `item-group`, `hotspots-list`, `isCarousel` | a `ul` | `list` |
| `isGallery` | the `ul` it holds | `list` |
| `field-error` | the `ul` it is or holds, its bullets inherited | `list` |
| `chart-legend` | a `ul` | `list`, or `aria-hidden="true"` when a table carries the same data |
| `dropdown-menu-content`, `dropdown-menu-sub-content` | a `ul` of links, or a menu | `list`; `menu` around `menuitem` |
| `tree`, `tree-group` | a `ul` | `tree`, `group` |

The lists of a `nav` keep their semantics without a role. The errors Symfony writes under a field, a plain `ul` the
base dresses without bullets, carry none: the form theme decides, and one error alone loses little.

## The reader's display preferences

The page follows the system's media queries. An application that lets each reader choose writes the choice on the
root element, and the base layer applies it as it applies the query; without the attribute, the query decides.

| Attribute on the root | Same as | Effect |
|---|---|---|
| `data-theme="light"` or `"dark"` | `prefers-color-scheme` | The scheme, see [Themes](themes.md) |
| `data-motion="reduce"` | `prefers-reduced-motion: reduce` | Every animation and transition ends at once |
| `data-contrast="more"` | `prefers-contrast: more` | Muted text takes the text colour, borders the loud neutral border |
| `data-text-size="large"` or `"larger"` | the browser's text size | The root at 112.5 % or 125 %, so every size of the scale follows |

```twig
<html lang="{{ app.request.locale }}" data-motion="reduce" data-text-size="large">
```
