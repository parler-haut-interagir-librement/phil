# Components

What the classless base cannot guess, in the `phil.components` layer, and the utilities, last of all. Each class says
what the element is or has; the recipes of the PHIL UX kit write these names, and only Twig and Stimulus come with them.

A name that starts with `is` or `has` is a class. Any other, such as `tabs` or `date-picker-day`, is a value of
`data-slot`, which names a component or one of its parts: `<div data-slot="tabs">`. Its rules are under `:where()`, so
that one class of a site is enough to override them.

## Tones and sizes

A tone is a class that sets six colours — the fill, the border and the colour on that fill, each quiet or loud — on any
component that reads them. It works on a button, a badge and an alert alike, and a button inside a coloured notice keeps
its own.

| Tone | Role of the grid |
|---|---|
| `isPrimary` | brand |
| `isNeutral` | neutral |
| `isDanger` | danger |
| `isSuccess` | success |
| `isWarning` | warning |
| `isInfo` | info |

`isSmall` and `isLarge` set the height of the control (`--phil-control-sm` or `-lg`), its padding and its text size.
They are inherited: on a form or a toolbar, they size every control inside it.

## Buttons

A `button`, a submit input and an element of `role="button"` are solid and in the brand with no class; `isButton` gives
a link or a `summary` the same look. The classes combine: `isDanger isOutline` is a red outline.

| Class | What it does |
|---|---|
| `isButton` | The look of a button, on an element that is not one |
| `isPrimary` | The solid brand, the default said aloud |
| `isSecondary` | The quiet fill of the tone, neutral by default |
| `isGhost` | No fill until the pointer is on it, neutral by default |
| `isOutline` | A loud border and no fill, in the tone of the button |
| `isLink` | No fill and no border, underlined in the colour of links; on a badge too |
| `isDanger` | The danger tone, for what destroys |
| `isSmall`, `isLarge` | A control of 2rem or 3.25rem; the default is the touch target of 2.75rem |
| `isLoading` | A spinner over the content, which keeps its place; no pointer. On any positioned box, buttons hiding their label; a button marked `aria-busy="true"` takes it with no class |
| `hasIcon` | Sizes a child `svg` or `img` at 1.25em |
| `isIconOnly` | A square button, its name in `aria-label` |

`aria-pressed="true"` and `aria-current` turn a button to the quiet fill with a loud border, whatever its look. A hover
or a press mixes the fill towards the text colour, which raises its contrast with the label. The custom properties
`--phil-button-fill`, `--phil-button-fill-hover`, `--phil-button-fill-active`, `--phil-button-on` and
`--phil-button-border` change one button.

`button-group` joins buttons side by side, sharing their borders, the focused or pressed one above its neighbours;
`isVertical` stacks them. `button-group-text` is plain text among them, at their height.

## Badges and alerts

`isBadge`: a short status, neutral and quiet by default; `isLoud` makes it solid and `isOutline` keeps only its border.
Its colour and that of its border are `--phil-badge-color`, set by a class, or the colour of its `data-color`, read
through a typed `attr()` where the browser reads one, Chromium 133 and later: no `style` attribute. The colour of
`data-color` keeps its hue, darkened in the light scheme or lightened in the dark one as far as its text needs to reach
4.5:1; that of the class is used as written.

An alert, `data-slot="alert"`: a notice in the page, quiet, with a loud rule on its start side and links in its own
colour; its parts are `data-slot="alert-title"`, `"alert-description"` and `"alert-action"`, all under `:where()`, so
that a site overrides them without a fight. A tone class colours it, `isLoud` makes it solid, and an icon first in it
lies in a column of its own, with no class. Its `role` is the page's: none for a notice rendered with the page,
`status` for one written later, `alert` only for an urgent one.

```html
<div data-slot="alert" class="isWarning">
    <svg aria-hidden="true">…</svg>
    <p>The payment is late.</p>
</div>
```

`isErrorSummary`: the errors of a form gathered above it, in the tone of danger whatever tone class it carries, its
`isErrorSummaryTitle` above a list of links, one to each control. It takes the focus from a script once shown, so its
focus ring follows `:focus`, not only `:focus-visible`, which a browser may leave off after a click. It needs
`tabindex="-1"` and an inner `role="alert"`, which the `ErrorSummary` recipe of the PHIL UX kit writes.

```html
<div class="isErrorSummary" id="error-summary" tabindex="-1" aria-labelledby="error-summary-title">
    <div role="alert">
        <h2 class="isErrorSummaryTitle" id="error-summary-title">There is a problem</h2>
        <ul><li><a href="#email">Enter an email address</a></li></ul>
    </div>
</div>
```

## Cards and empty states

An `article` is a card, a surface with a border and a shadow; `isCard` makes one of a `section`, an `aside` or an `li`.
Its `isCardMedia` image takes the ratio of `--phil-card-media-ratio` (4 / 3), its `data-slot="card-content"` the space
left, and a direct `header` and `footer` of a Card or an `isCard` are ruled off. An `isCardLink` covers the whole card
and moves the focus ring to it.

`empty`: a dashed frame, a title and what to do about it, centred.

## Tabs

`tabs` holds an element of `role="tablist"`, its `role="tab"` buttons and `role="tabpanel"` panels; `aria-selected`
marks the tab, and the bar scrolls when it does not fit. The keyboard is the controller's.

## Sheets

`isSheet`, on a `dialog`: a panel against an edge, the end side by default, `isStart`, `isTop` or `isBottom` otherwise,
sliding in where the browser can animate the top layer. `--phil-dialog-size` is its width. On a side, it is as high as
the screen and follows the bars of a phone's browser, in `dvh`; at the top or at the foot, its height never moves with
them, in `svh`.

## Switches

An `input type="checkbox"` of `role="switch"`: a track and a thumb, in the brand when checked, following the writing
direction and repainted under forced colours.

## Tooltips

`tooltip-content`: the bubble, inverted. In a `popover` that is a `tooltip-wrapper`, a controller shows it and the
stylesheet places it (see [Panels placed against a button](#panels-placed-against-a-button)). Inside a `hasTooltip` box
it shows on hover and on focus without JavaScript; dismissing it with Escape takes the controller.

## Menus

`dropdown-menu`, on a `details` or a wrapper, holds a `dropdown-menu-content` that opens under its button, or a
`popover` [placed against it](#panels-placed-against-a-button). Its links, buttons and `role="menuitem"` are full-width
targets; an `hr` separates them. A list of links takes `role="list"`, a menu of `role="menuitem"` the role `menu` (see
[Lists without bullets](elements.md#lists-without-bullets)).

```html
<details data-slot="dropdown-menu">
    <summary class="isButton isSecondary">Actions</summary>
    <ul role="list" data-slot="dropdown-menu-content"><li><a href="/edit">Edit</a></li></ul>
</details>
```

## Panels placed against a button

A `popover-content`, a `dropdown-menu-content`, a `date-picker-panel` or a `tooltip-wrapper` with the attribute
`popover` stands against what opened it, by anchor positioning alone, and follows it while the page scrolls. The anchor
is the button that names the panel in `popovertarget`, or the `source` a script gives `showPopover()`.

| Class, on the panel | Where it goes |
|---|---|
| none | Under its button; a tooltip, over it; a submenu in a `dropdown-menu-sub`, beside its item |
| `isTop`, `isBottom` | Over it, under it (`isBottom` for a tooltip) |
| `isStart`, `isEnd` | Beside it, on the start or the end side of the reading direction |
| `isAlignedStart`, `isAlignedCenter`, `isAlignedEnd` | Its start edge on that of the button, its middle on the middle, its end edge on the end; not for a tooltip, always in the middle |

A panel with no room where it goes is pushed back into the screen, then goes to the other side; where no side holds it,
and in a browser without anchor positioning, it lies at the foot of the screen.

```html
<button type="button" popovertarget="filters">Filters</button>
<div id="filters" data-slot="popover-content" class="isAlignedStart" popover>…</div>
```

## Accordions

An element marked `data-slot="accordion"` holds `details` that read as one, ruled off from each other. A shared `name`
on them keeps one open at a time, natively.

## Paths through the pages

`breadcrumb`, on a `nav` holding a list: a separator between the items, drawn and hidden from screen readers.

`pagination`, on a `nav` holding a list of links or buttons, each a touch target; `aria-current` marks the page and
`aria-disabled="true"` a link that leads nowhere.

`stepper`, on an `ol role="list"`: numbered steps joined by a line, the current one `aria-current="step"`, the
finished ones `isDone`; they read downwards on a phone. `stepper-item` and `stepper-label` are the parts of a step.
The role keeps the count of the steps in Safari, which drops it with the bullets.

```html
<ol role="list" data-slot="stepper" aria-label="Order">
    <li data-slot="stepper-item" class="isDone"><span data-slot="stepper-label">Cart</span></li>
    <li data-slot="stepper-item" aria-current="step"><span data-slot="stepper-label">Delivery</span></li>
    <li data-slot="stepper-item"><span data-slot="stepper-label">Payment</span></li>
</ol>
```

## Waiting and placeholders

`spinner`: a ring the size of the text around it; give it `role="status"` and a name. `skeleton`: the pulsing place of
something still loading. Under reduced motion both stand still.

## Avatars, separators, carousels

`avatar`: a round picture, or initials on the quiet neutral, at the size of a control, so `isSmall` and `isLarge`
apply.

A separator is an `hr`; `isSeparator`, on a `div`, draws a rule on both sides of a short label. `isVertical` stands
either up inside a row.

`isCarousel`: slides in a row, snapped, each of width `--phil-carousel-item` (100 %), with `--phil-carousel-gap` between
them. The template makes it focusable, so the keyboard can scroll it.

## The activity calendar

`activity-calendar-days`: a cell per day, seven rows, as many columns as there are weeks. Each child says its level with
`data-level`, from 0 to 4, and its meaning with a title or a label: two levels apart reach 3:1, so the colour never
stands alone. `activity-calendar-day` is a day and `activity-calendar-blank` an empty cell before the first one;
`activity-calendar` holds the calendar and `activity-calendar-legend`, the five levels between two words.

## Tables

`isStriped` stripes the rows of a table, `hasHover` lights the one under the pointer, and `isScrollable` is the box that
scrolls a table too wide for the page, when a `figure` will not do. A selected row, `aria-selected="true"`, keeps its
own fill among the stripes and under the pointer. The classes assume a table of data with one level of column headers,
none merged: see [Tables of data](elements.md#tables-of-data).

## QR codes and highlighted code

`isQrCode` holds the drawing and its `isQrCodeCaption`.

The `hl-*` classes a highlighter writes (`hl-keyword`, `hl-string`, `hl-number`, `hl-comment`, `hl-function`, `hl-tag` and
their kin) each take a colour role read on a surface, through `--phil-hl-keyword`, `--phil-hl-string`, `--phil-hl-number`,
`--phil-hl-comment`, `--phil-hl-name` and `--phil-hl-markup`.

## UJO media on paper

UJO (Universal JSON Output) renders a frame, a video or a sound followed by `.ujo-print-fallback`: its poster, its title,
its address and a QR code. The stylesheet hides that fallback everywhere but on paper, and on paper shows it in place of
the player.

## The eyebrow

`isEyebrow`: a short label above a heading — "Coming soon", a category, a date —, small, muted and never a heading
of its own. With its heading in an `hgroup`, it reads as part of the title.

```html
<hgroup>
    <p class="isEyebrow">Coming soon</p>
    <h1 class="isHeadline">Studio</h1>
</hgroup>
```

## The headline and its clip reveal

`isHeadline`: a display heading, fluid from the `2xl` to the `4xl` text size.

`isReveal`: the words of a headline stacked in one box, the one marked `isCurrent` shown. Without JavaScript, it
stands still. The `animated-headline` controller of the PHIL UX kit drives it:

| State or property | Set by | Effect |
|---|---|---|
| `isRevealing` | The controller, while it drives the clip | The caret shows on the end side |
| `isPulsing` | The controller, while a word rests between two moves | The caret blinks |
| `isCurrent` | The template on the first word, then the controller | The word shown |
| `--phil-reveal-size` | The controller | The clip's width, transitioned |
| `--phil-reveal-duration` | The controller, from its value | The transition's duration |
| `--phil-reveal-caret` | The stylesheet, 0.06em | The caret's width |

Once the words have played through, the controller removes `isRevealing`, `isPulsing` and `--phil-reveal-size`: the
clip is back to its natural width. `isRevealToggle` is the pause/play button of a cycling headline: small text in the
heading's line, on the raised surface with a border, hidden while it has the `hidden` attribute.

Under `prefers-reduced-motion`, the clip keeps its natural width, the caret is hidden and nothing transitions. The
animated words are meant to be `aria-hidden`, with the whole headline in an `isVisuallyHidden` copy.

```html
<h1 class="isHeadline">
    <span class="isVisuallyHidden">We make sites, apps, games</span>
    <span aria-hidden="true">We make <span class="isReveal" aria-live="off">
        <span class="isCurrent">sites</span><span>apps</span><span>games</span>
    </span></span>
</h1>
```

## The logo

`isLogo`: an inline block whose image is `--phil-logo-size` high (3rem), its width from its ratio.

## The image

An `img` needs no class: the base makes it a block, never wider than its container, its height following its width, so
that the `width` and `height` written on it reserve its space at its ratio before it loads without stretching it
once the container is narrower.

A class on the `img` says the rest, never in a `style` attribute:

| Class | What it does |
|---|---|
| `hasLayoutFixed` | At its width whatever the container, `max-inline-size: none` |
| `hasLayoutFullWidth` | Across the whole container, `inline-size: 100%` |
| `hasRatio16x9`, `hasRatio4x3`, `hasRatio3x2`, `hasRatio1x1`, `hasRatio21x9`, `hasRatio3x4`, `hasRatio2x3`, `hasRatio9x16` | The ratio of its box |
| `hasRatio` | The ratio of `--phil-image-ratio`, which a class of the site sets |
| `hasFitCover`, `hasFitContain` | How the picture fills its box: cropped to cover it, or whole inside it |
| `hasPositionCenter`, `hasPositionTop`, `hasPositionBottom`, `hasPositionLeft`, `hasPositionRight` | Where the picture is cropped |

A ratio of its own comes from a class of the site's stylesheet, which a nonce-based Content Security Policy keeps,
where an inline `style` would be dropped:

```css
.isHeroPhoto {
    --phil-image-ratio: 5 / 2;
}
```

```html
<img class="hasRatio hasFitCover isHeroPhoto" src="/hall.jpg" alt="The hall" width="1500" height="1000">
```

Each `small` of a caption takes a line of its own: who made the image, its license, and how it was made.

```html
<figure>
    <img src="/bridge.jpg" alt="A bridge" width="800" height="600">
    <figcaption>The bridge at dusk<small>Photo: Ana Lima</small><small><a href="https://creativecommons.org/licenses/by/4.0/" rel="license">CC BY 4.0</a></small></figcaption>
</figure>
```

While the image loads, a placeholder paints its box in a quiet tone of the tokens, near the dominant colour of the
picture: `hasPlaceholderNeutral`, `hasPlaceholderBrand`, `hasPlaceholderRed`, `hasPlaceholderGreen`,
`hasPlaceholderAmber`, `hasPlaceholderBlue` or `hasPlaceholderViolet`, each a `--phil-color-placeholder-*` role in
clear and in dark; `hasPlaceholder` reads `--phil-image-placeholder`, set by a class of the site. The tone stays behind
a transparent picture once it has loaded: give it to photographs, not to logos.

`hasPreview` lays out the blurred preview the `image-preview` controller of the kit paints behind the image while it
loads, as the picture will be, covering its box or, with `hasFitContain`, inside it. The controller sets the background
through the CSSOM, which a strict Content Security Policy allows, where a `style` attribute would be dropped.

A `details` under the image and before its caption holds its long description; the image is
described by the paragraph inside.

```html
<figure>
    <img class="hasPlaceholderBlue" src="/chart.png" alt="Visits by month" width="800" height="600" aria-describedby="visits-description">
    <details><summary>Description</summary><p id="visits-description">Visits rose from 12 in January to 30 in February.</p></details>
</figure>
```

`hasOverlayCaption`, on the figure, lays its caption over the foot of the image, on `--phil-color-veil`, its text in
`--phil-color-on-veil`, which reaches 9:1 over a white picture; the figure is as wide as its image, a description stays
under both.

```html
<figure class="hasOverlayCaption">
    <img src="/hall.jpg" alt="The main hall" width="960" height="640">
    <figcaption>The main hall</figcaption>
</figure>
```

A frame comes from the tokens, on the image alone, never on its caption, and the classes go together:

| Class | What it does | Custom properties |
|---|---|---|
| `hasRounded` | Rounds its corners | `--phil-image-radius`, `--phil-radius-md` by default |
| `hasFramed` | Draws a line around it | `--phil-image-frame-width` and `--phil-image-frame-color`, `--phil-border-sm` and `--phil-color-border` by default |
| `hasRaised` | Lifts it from the page by a shadow | `--phil-image-shadow`, `--phil-shadow-md` by default |
| `hasToken` | A token, a pawn or an avatar: a square box, the picture covering it, cropped to a disc inside a ring | `--phil-image-token-width` and `--phil-image-token-color`, `--phil-border-lg` and `--phil-color-brand-border-loud` by default |
| `hasPixelated` | Pixel art, enlarged without blurring its pixels, `image-rendering: pixelated` | |

```html
<img class="hasToken hasRaised" src="/pawns/knight.png" alt="The knight" width="96" height="96">
```

`hasTransition` names the image in a view transition, so that it moves from one page to the next as one: the name is
`--phil-image-transition`, set by a class of the site, or, where the browser types `attr()`, Chromium 133 and later,
the `data-transition` of the image, a CSS identifier. Neither is a `style` attribute, which a strict Content Security
Policy would drop. A name stands once in a page: two images under the same name skip the transition. Give the image the
same name on both pages, on a list and on the page it leads to.

```html
<img class="hasTransition" src="/posters/42.jpg" alt="The poster of the festival" width="400" height="600" data-transition="poster-42">
```

On paper, a figure is never cut between two pages and its caption stays with its image; an image is never taller than
`--phil-image-print-height`, 85% of the page, and shows whole unless it covers its box; a caption, the content of a hero
or a point laid over an image prints with its veil, which a printer would otherwise drop under its light text; a
carousel prints as the grid of a gallery, every figure on paper, without its markers and buttons; a deferred gallery is
rendered whole; an open lightbox prints without its close button or backdrop, and the canvas of a celebration is left
out.

## The gallery

`isGallery`: a container whose list lays its figures in a grid of columns `--phil-gallery-column` wide at least (12rem),
as many as its own width holds, read by a container query rather than the width of the screen; the gap,
`--phil-gallery-gap`, grows once the gallery is 48rem wide. Each image fills its cell.

```html
<div class="isGallery">
    <ul role="list" aria-label="The festival">
        <li><img class="hasRatio1x1 hasFitCover" src="/stage.jpg" alt="The stage" width="800" height="600"></li>
    </ul>
</div>
```

`isDeferred`, on a long gallery, lets the browser skip the rendering of the figures off screen with
`content-visibility: auto`. Each `li` is kept meanwhile at the ratio of its `data-width` and `data-height`, which
`attr()` reads where the browser types it, Chromium 133 and later; elsewhere it is a square cell `--phil-gallery-column`
high, until it has been rendered once, after which its size is remembered. Neither counts the caption, which shows once
the figure is rendered. Each cell reaches into the gap by the width of the focus ring, which its paint containment would
otherwise clip.

```html
<div class="isGallery isDeferred">
    <ul role="list" aria-label="The archive">
        <li data-width="4" data-height="3"><img class="hasRatio4x3 hasFitCover" src="/stage.jpg" alt="The stage" width="800" height="600" loading="lazy" fetchpriority="low"></li>
    </ul>
</div>
```

`hasLayoutCarousel` lays the figures in one row that scrolls sideways and snaps on each, the keyboard scrolling it once
the list has the focus. Where the browser draws them, Chromium 135 and later, `::scroll-marker` gives each `li` a marker
under the row, named by its `data-marker`, and `::scroll-button()` a button on each side, half way down the row, named
by the `data-previous` and `data-next` of the list; elsewhere the row scrolls alone. Right to left, the row starts on
the right, and the button at its start stands on the right and points to it.

```html
<div class="isGallery hasLayoutCarousel">
    <ul role="list" aria-label="The strip" tabindex="0" data-previous="Previous" data-next="Next">
        <li data-marker="The stage"><img class="hasRatio1x1 hasFitCover" src="/stage.jpg" alt="The stage" width="800" height="600"></li>
    </ul>
</div>
```

## The lightbox

`isLightbox` holds `isLightboxTrigger`, the thumbnail's button, without a fill, with the focus ring and a zoom cursor,
and `isLightboxDialog`, a dialog as wide as the screen allows whose image is shown whole within its height; its close
button, `isLightboxClose`, sits in its end corner. Where colours are forced, the thumbnail's button keeps the frame of
a system button.

## Points over an image

`hotspots` holds an image and a `hotspots-list`, each point a `hotspot` laid over the image at its point, its link a
pill of `--phil-color-on-veil` text on `--phil-color-veil`, 24 pixels high at least. The place comes from `hasHotspotX`
and `hasHotspotY` followed by a multiple of five, `hasHotspotX0` to `hasHotspotX100`, which set `--phil-hotspot-x` and
`--phil-hotspot-y`; where the browser types `attr()`, Chromium 133 and later, the `data-x` and `data-y` of the point,
percentages without their sign, place it exactly. The place is from the left and from the top, the same right to left:
the list is laid out left to right, each link reading its words in their own direction. Under 36rem, the points read as
a list under the image.

```html
<div data-slot="hotspots">
    <img src="/plan.png" alt="The plan of the hall" width="800" height="400">
    <ul role="list" data-slot="hotspots-list" aria-label="Rooms">
        <li data-slot="hotspot" class="hasHotspotX75 hasHotspotY65" data-x="72.5" data-y="64"><a href="/bar">Bar</a></li>
    </ul>
</div>
```

## The hero

`isHero` stands 20rem high at least, `hasHeroScreen` the height of the screen, `hasHeroLarge` seven tenths of it; its
`isHeroMedia` lays the image under the whole box, covering it, and its `isHeroContent` lies over it on
`--phil-color-veil`, at the end of the height, or at its start with `hasHeroStart`, in its centre with `hasHeroCenter`.

## The video

`isVideo`: a video as wide as its width allows, never wider than its container, kept at the ratio of its `width` and
`height` while nothing is loaded.

## Several images under one caption

`isFigureGroup`: a grid of columns `--phil-figure-column` wide at least (10rem), as many as the container holds, or
two, three or four on every screen with `hasTwoColumns`, `hasThreeColumns` and `hasFourColumns`; each image fills its cell.

## Reactions

`isReaction`: one reaction, a target 2.75rem wide and tall whatever it holds, marked when its `aria-pressed` is true;
the recipes of the kit use it on a button, a summary or plain text. `isReactionPicker` holds the other reactions, and
`isReactionPickerPanel` lays them over what follows.

## Prose

`isProse`: long text written by people — a readable measure, the same gap between blocks (`--phil-prose-gap`), more
room before the headings, rounded media.

## The parts of the components

A part is dressed by its element or by its `data-slot`, whichever the table gives, so that a page written by hand and
the recipes of the PHIL UX kit read the same.

| Component | Parts |
|---|---|
| Alert | `alert-title`, `alert-description`, `alert-action` |
| Avatar | `avatar-image`, `avatar-fallback`, `avatar-badge`, on the edge of the picture; `avatar-group` overlaps them, `avatar-group-count` counts those left out |
| Card | The `data-slot` `card-header`, `card-title`, `card-description`, `card-action` at the end of the header, `card-content` and `card-footer`; `isSmall` on the card tightens them |
| Empty state | `empty-header`, `empty-icon`, `empty-title`, `empty-description`, `empty-content` |
| Tabs | The elements of `role="tablist"`, `role="tab"` and `role="tabpanel"`; on the panel, `isCurrent` says which one shows while a script is yet to run; `isVertical` on the `tabs` |
| Accordion | `accordion`, its `details`, their `summary` and what follows it |
| Dialog | A `dialog`; `hasDialog` keeps what opens it in the line; the `data-slot` `dialog-header`, `dialog-title`, `dialog-description` and `dialog-footer`, or the same of `alert-dialog-`; `isDialogClose` in the corner |
| Sheet | The `data-slot` `sheet-header`, `sheet-title`, `sheet-description` and `sheet-footer`; `isSheetClose` in the corner |
| Popover | `hasPopover` keeps what opens it in the line; `popover-content` is the panel, with `isTop`, `isStart`, `isEnd`, `isAlignedStart` or `isAlignedEnd` |
| Tooltip | `tooltip-wrapper`, the bare popover that holds the `tooltip-content`; `tooltip-arrow`, drawn on the edge facing the trigger where the browser has anchors; `isBottom`, `isStart` or `isEnd` on the wrapper, and `--phil-tooltip-offset` for more room |
| Dropdown menu | `dropdown-menu-item` with `isDanger` or `isInset`, `dropdown-menu-indicator`, `dropdown-menu-label`, `dropdown-menu-separator`, `dropdown-menu-group`, `dropdown-menu-radio-group`, `dropdown-menu-shortcut`, `dropdown-menu-sub` around its `dropdown-menu-sub-content`, `dropdown-menu-sub-icon` |
| Select | No class: the `select` is dressed by the base layer; the `data-slot` `select` with `data-size="sm"` takes the small size |
| Breadcrumb | `breadcrumb-list`, `breadcrumb-item`, `breadcrumb-link`, `breadcrumb-page`, `breadcrumb-ellipsis`; `breadcrumb-separator`, an item that replaces the drawn separator |
| Pagination | `pagination-content`, `pagination-item`, `pagination-link`, `pagination-ellipsis` |
| Carousel with buttons | `carousel` around `carousel-content`, which scrolls, `carousel-track` and `carousel-item`; `carousel-previous`, `carousel-next`, `carousel-toggle`; `isVertical`, `hasCenteredSlides` or `hasEndSlides` on the frame |
| Table | Its elements, no class: `data-slot="table"` on the `table` puts the caption under it, centres the cells and closes the last row without a rule; `aria-selected="true"` gives any `tr` the quiet fill of the brand and its loud border, at 3:1 |
| Aspect ratio | `aspect-ratio`, its picture or video covering it, kept to the ratio of its class, `hasRatio16x9`, `hasRatio4x3`, `hasRatio3x2`, `hasRatio1x1`, `hasRatio21x9`, `hasRatio3x4`, `hasRatio2x3`, `hasRatio9x16`, or of its `data-ratio-width` and `data-ratio-height` through a typed `attr()` where the browser reads one, else to `--phil-aspect-ratio`, else a square |
| Collapsible | A `details`; the `data-slot` `collapsible-trigger` keeps its summary as wide as its words, `collapsible-content` spaces what it opens |
| Keys | `kbd-group`, the `kbd` elements of one shortcut side by side; each key is dressed by the classless base |
| Field | `field`, stacked, or side by side with `isHorizontal`, or with `isResponsive` on a container of 40rem or wider; `isDanger` on it colours the borders of its control; `field-label`, `field-description`, `field-error`, `field-set`, `field-legend`, `field-group`, `field-content`, `field-title`, `field-separator` with a line on each side of its text |
| Item | `item`, with `isOutline`, `isMuted` or `isSmall`, lit under the pointer when it is a link; `item-media` with `hasIcon` or `hasImage`, `item-content`, `item-title`, `item-description`, `item-actions`, `item-header`, `item-footer`, `item-group`, `item-separator` |
| Scroll area | `scroll-area`, thin scroll bars, a focus ring when the keyboard scrolls it; `isVertical` or `isHorizontal` keeps it to one axis |
| Toggle | `toggle`, with `isOutline`, `isSmall` or `isLarge`: a label pressed when its `toggle-input` is checked, with the loud border of the brand, its focus ring around it; `toggle-group`, whose toggles are each a `toggle-group-item` |
| Radio group | `isRadioGroup`, each radio button beside its label; in a row that wraps with `isHorizontal` |
| Sign-in and sign-up | `isLoginForm`, `isSignupForm`, on an `isCard` of a reading width, the submit button across it; `isLoginFormForgot` |

## Utilities

| Class | What it does |
|---|---|
| `isVisuallyHidden` | Read by screen readers, not shown |
| `isSkipLink` | Hidden until it has the focus: the link past the navigation |
| `isMuted` | The muted text colour |
| `isGrow` | Grows to take the space left in a flex container |
| `isTruncate` | Cuts the text after two lines; `hasThreeLines`, `hasFourLines` and `hasFiveLines` keep more, `--phil-truncate-lines` any number. The cut goes while a link inside has the focus, and on paper |
| `isBillboard` | On the wrapper of a line of text: the size of its child follows the width it has, up to `--phil-billboard-size` |
| `isLift` | Raised under the pointer or with the focus; the shadow alone under reduced motion |
| `isAttention` | Beats once when it enters the page; with `hasShake`, it shakes once |
| `isEnter` | Fades in and rises once when it enters the page |

A text cut by `isTruncate` must stay within reach whole, in a `details` or on the page it links to: a `title` alone is
read neither by touch nor by the keyboard. None of these classes moves anything under reduced motion, where the element
is there at once. An animation says nothing to a screen reader: what `isAttention` points at is also written.

## Recipes of the kit of its own

Each recipe writes one of these names on each of its parts.

| Recipe | Classes and `data-slot` |
|---|---|
| Copy button | `isCopyButton`, `isCopyButtonTrigger` |
| Celebration | `isCelebration`, `isCelebrationSound`, the button of its sounds, pressed while they are on and left out on paper, `isCelebrationMessage`, `isCelebrationCanvas`, laid over the page without taking a click and never drawn under reduced motion |
| Seasonal decor | `seasonal-decor`, which takes no room; `seasonal-decor-canvas`, laid over the page without taking a click; `seasonal-decor-poppy`, fixed in a lower corner; `seasonal-decor-close`, the button that closes it, in the other; `seasonal-decor-egg`, an egg of the hunt, a target of 2.75rem; `seasonal-decor-counter`, hidden while empty |
| Podium | `podium`, `podium-places`, `podium-place` with `data-place` from 1 to 3, the second, the first and the third side by side; `podium-name`, `podium-score`, `podium-step`, its height by place; `podium-message`. `data-state="waiting"` holds the steps and the names below, `rising` raises them, the third first, only without reduced motion |
| Scratch card | `scratch-card`, `scratch-card-prize`, `scratch-card-cover`, the canvas over the prize, scratched without scrolling; `scratch-card-button`, `scratch-card-message`, hidden while empty |
| Animated button | `isAnimatedButton` with `hasShine`, `hasLift` or `hasArrow`; `isAnimatedButtonLabel`, `isAnimatedButtonArrow` |
| Tree | `tree`, `tree-item`, whose `aria-selected="true"` gives its `tree-row` the quiet fill of the brand and its loud border, at 3:1, `tree-toggle`, `tree-label`, `tree-group` |
| Rating | `rating`, with `isReadonly` for the note alone; `rating-legend`, `rating-stars`, `rating-star`, with `isFilled` or `isHalf` when read-only; `rating-icon`, `rating-clear` |
| Number input | `number-input`, `number-input-field`, `number-input-step` |
| File input | `file-input`, `file-input-zone`, with `isDragging` under a drag; `file-input-field`, `file-input-label`, `file-input-hint`, `file-input-list`, `file-input-item`, `file-input-error`, `file-input-clear` |
| Tag | `tag`, on which a tone applies; `tag-label`, `tag-remove` |
| Link | On an `a`: `isStandalone`, underlined under the pointer and the focus only; `isWanted`, dashed, a page still to be written |
| Progress ring | `progress-ring`, with `isIndeterminate` without a value; `progress-ring-image`, `progress-ring-track`, `progress-ring-value`, `progress-ring-text` |
| Sparkline | `sparkline`, `sparkline-line`, `sparkline-area`, `sparkline-dot` |
| Chart | `chart`, `chart-caption`, `chart-image`, `chart-grid`, `chart-axis`, `chart-tick`, `chart-series` and `chart-bar`, `chart-line`, `chart-legend`, `chart-swatch`, `chart-table`, `chart-data`. Each series, its line and its swatch take a tone — `isPrimary`, `isInfo`, `isSuccess`, `isWarning`, `isDanger`, `isNeutral` — and the line of each tone but `isPrimary` a dash of its own |
| BeforeAfter | `before-after`, `before-after-after`, `before-after-before`, `before-after-range`; the cut stands at `--phil-before-after-position` |
| Colour picker | `color-picker`, `color-picker-well`, `color-picker-value`, `color-picker-swatches`, `color-picker-swatch` |
| Date picker | `date-picker`, `date-picker-field`, `date-picker-trigger`, `date-picker-panel`, `date-picker-header`, `date-picker-heading`, `date-picker-month`, `date-picker-grid`, `date-picker-weekday`, `date-picker-day`; with `hasRange`, two fields in `date-picker-part` labels and two months in `date-picker-months`, each a `date-picker-calendar`, side by side where the panel holds both and stacked where it does not; the days of the range, marked by `data-range` (`start`, `within`, `end`), filled and underlined, the start and the end filled loud and bold |
| Theme switcher | `isThemeSwitcher`, a `fieldset` without a frame holding a `toggle-group` of three `toggle` labels, light, dark and the system's |
| Preview | No class, but the slots `preview`, `preview-bar`, `preview-title`, `preview-stage`, which takes the surface and the text of its own `data-theme`, `preview-frame` and `preview-handle`, a target of 1.5rem |
| Playground | No class, but the slots `playground`, `playground-controls`, its fields side by side, and `playground-status` |
| Sticky header | `isStickyHeader`, at the top of the screen while the page scrolls, the scroll padding of the root kept at `--phil-sticky-header-size` so that anchors and the focus stop below it; with `hasHideOnScroll`, slid away by `data-hidden` while the reader scrolls down, at once where motion is reduced |
| Timeline | `timeline`, `timeline-item` with its marker and the line to the next one, `timeline-date`, `timeline-content`; `--phil-timeline-marker` is the size of a marker |
