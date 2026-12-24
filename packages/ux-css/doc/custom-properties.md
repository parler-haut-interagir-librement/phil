# Custom properties

The classes read their measures and their colours from [tokens](tokens.md), and some from a property of their own, listed
here. “Yes”: a site sets it, on an element or by a class of its own. “No”: the stylesheet uses it for itself, and it may
change or go in any version.

## Layout

| Property | What it is | Default | To set |
|---|---|---|---|
| `--phil-stack-gap` | The gap of `isStack` | `--phil-space-md` | Yes |
| `--phil-cluster-gap` | The gap of `isCluster` | `--phil-space-sm` | Yes |
| `--phil-grid-min` | The least width of a column of `isGrid` and `isMasonry` | `--phil-panel-sm` | Yes |
| `--phil-grid-gap` | The gap of `isGrid` and `isMasonry` | `--phil-space-md` | Yes |
| `--phil-section-space` | The space above and below an `isSection` | `--phil-space-3xl` | Yes |
| `--phil-center-measure` | The greatest width of `isCenter` and `isNarrow` | `--phil-measure` | Yes |
| `--phil-center-gutter` | The margin inside `isCenter` | `0` | Yes |
| `--phil-split-gap` | The gap of `isSplit` | `0` | Yes |
| `--phil-cover-gap` | The gap of `isCover` | `--phil-space-md` | Yes |
| `--phil-cover-padding` | The padding of `isCover` | `--phil-space-lg` | Yes |
| `--phil-bleed-min-size` | The least height of `isBleed` | `40svh` | Yes |
| `--phil-truncate-lines` | The lines `isTruncate` keeps | `2` | Yes |
| `--phil-billboard-size` | The greatest text size of `isBillboard`; above its default, check that a zoom of 200% still enlarges the text | 2.5 × `--phil-text-xl` | Yes |

## Tones, buttons and controls

| Property | What it is | Default | To set |
|---|---|---|---|
| `--phil-tone-fill-loud` | The loud fill of the tone. A class that sets the six is a tone of the site | the neutral, the brand on a button | Yes |
| `--phil-tone-fill-quiet` | Its quiet fill | the neutral, the brand on a button | Yes |
| `--phil-tone-border-loud` | Its loud border | the neutral, the brand on a button | Yes |
| `--phil-tone-border-quiet` | Its quiet border | the neutral, the brand on a button | Yes |
| `--phil-tone-on-loud` | The text on its loud fill | the neutral, the brand on a button | Yes |
| `--phil-tone-on-quiet` | The text on its quiet fill | the neutral, the brand on a button | Yes |
| `--phil-button-fill` | The fill of a button | `--phil-tone-fill-loud` | Yes |
| `--phil-button-fill-hover` | Its fill under the pointer | mixed with the text | Yes |
| `--phil-button-fill-active` | Its fill when pressed | mixed with the text | Yes |
| `--phil-button-on` | Its text | `--phil-tone-on-loud` | Yes |
| `--phil-button-border` | Its border | `transparent` | Yes |
| `--phil-control-size` | The height of a control | `--phil-control-md` | Yes |
| `--phil-control-padding` | The padding of a control along the line; `--phil-space-sm` for a field | `--phil-space-md` | Yes |
| `--phil-control-border` | The border of a field, that of its state once checked | `--phil-color-neutral-border-loud` | No |
| `--phil-spinner-color` | The colour of the ring that turns | `currentcolor` | Yes |
| `--phil-switch-inset` | The space around the thumb of a switch | `--phil-space-3xs` | No |
| `--phil-switch-thumb` | Its thumb | `--phil-color-neutral-on-loud` | No |
| `--phil-switch-track` | Its track | `--phil-color-neutral-fill-loud` | No |
| `--phil-rating-on` | A star of the note | `--phil-color-brand-fill-loud` | No |
| `--phil-rating-off` | A star past the note | `--phil-color-neutral-border-loud` | No |

## Images

| Property | What it is | Default | To set |
|---|---|---|---|
| `--phil-aspect-ratio` | The ratio of `aspect-ratio` | `1` | Yes |
| `--phil-image-ratio` | The ratio of `hasRatio` | `auto` | Yes |
| `--phil-image-placeholder` | The tone behind an image that loads, with `hasPlaceholder` | `--phil-color-surface-raised` | Yes |
| `--phil-image-radius` | The corners of `hasRounded` | `--phil-radius-md` | Yes |
| `--phil-image-frame-width` | The width of the line of `hasFramed` | `--phil-border-sm` | Yes |
| `--phil-image-frame-color` | Its colour | `--phil-color-border` | Yes |
| `--phil-image-shadow` | The shadow of `hasRaised` | `--phil-shadow-md` | Yes |
| `--phil-image-token-width` | The width of the ring of `hasToken` | `--phil-border-lg` | Yes |
| `--phil-image-token-color` | Its colour | `--phil-color-brand-border-loud` | Yes |
| `--phil-image-transition` | The name of the image in a view transition | `none` | Yes |
| `--phil-image-print-height` | The greatest height of an image on paper | `85vh` | Yes |
| `--phil-logo-size` | The height of `isLogo` | `3rem` | Yes |
| `--phil-figure-column` | The least width of an image among several under one caption | `10rem` | Yes |
| `--phil-card-media-ratio` | The ratio of `isCardMedia` | `4 / 3` | Yes |
| `--phil-gallery-column` | The least width of a column of `isGallery` | `12rem` | Yes |
| `--phil-gallery-gap` | Its gap | `--phil-space-md` | Yes |
| `--phil-gallery-markers` | The room of the markers of a gallery laid out as a carousel | computed | No |
| `--phil-gallery-ring` | The room of the focus ring around its images | computed | No |
| `--phil-hotspot-x` | The place of a hotspot across the image, which its class or its `data-x` gives | `50%` | Yes |
| `--phil-hotspot-y` | Its place down the image | `50%` | Yes |
| `--phil-before-after-position` | Where the cut of `before-after` stands, which its controller writes | `50%` | Yes |
| `--phil-before-after-handle` | The size of its handle | `--phil-control-sm` | No |

## Content

| Property | What it is | Default | To set |
|---|---|---|---|
| `--phil-prose-gap` | The gap of `isProse` | `--phil-space-md` | Yes |
| `--phil-reveal-size` | The width of the word of a headline, which its controller writes | `auto` | No |
| `--phil-reveal-caret` | The width of its caret | `0.06em` | Yes |
| `--phil-reveal-duration` | The time a word takes | `--phil-duration-lg` | Yes |
| `--phil-badge-color` | The text and the border of a badge, set by a class of the site | `--phil-tone-on-quiet` | Yes |
| `--phil-badge-own` | The colour read from the attribute | `data-color` | No |
| `--phil-hl-keyword` | A keyword in highlighted code | `--phil-color-brand-on-quiet` | Yes |
| `--phil-hl-string` | A string | `--phil-color-success-on-quiet` | Yes |
| `--phil-hl-number` | A number | `--phil-color-warning-on-quiet` | Yes |
| `--phil-hl-comment` | A comment | `--phil-color-text-muted` | Yes |
| `--phil-hl-name` | A name | `--phil-color-info-on-quiet` | Yes |
| `--phil-hl-markup` | A tag | `--phil-color-danger-on-quiet` | Yes |
| `--phil-timeline-marker` | The size of a marker of `timeline` | `--phil-space-sm` | Yes |
| `--phil-step-size` | The size of the marker of a step | `--phil-control-sm` | No |
| `--phil-activity-cell` | The side of a day of `activity-calendar-days` | `--phil-space-sm` | Yes |
| `--phil-carousel-item` | The width of a slide | `100%` | Yes |
| `--phil-carousel-gap` | The gap between slides | `--phil-space-md` | Yes |
| `--phil-carousel-size` | The greatest height of a vertical carousel | `--phil-panel-sm` | Yes |

## Panels

| Property | What it is | Default | To set |
|---|---|---|---|
| `--phil-dialog-size` | The width of a dialog or of a sheet | `--phil-panel-md` | Yes |
| `--phil-sheet-offset` | Where a sheet comes from, by its side | `100% 0` | No |
| `--phil-sticky-header-size` | The height of a sticky header, under which an anchor stops | `--phil-control-lg` | Yes |
| `--phil-anchored-side` | The side of a panel placed against its button, set by `isTop`, `isStart`… | `self-block-end` | No |
| `--phil-anchored-opposite` | The other side | `self-block-start` | No |
| `--phil-anchored-align` | Its place along that side, set by `isAlignedStart`… | `span-all` | No |
| `--phil-tooltip-offset` | The space between a tooltip and its button | `0px` | Yes |
| `--phil-tooltip-arrow` | The size of its arrow | `--phil-space-xs` | No |
| `--phil-tooltip-gap` | The offset and the arrow together | computed | No |
| `--phil-tooltip-edge` | Where the arrow stands across the gap | computed | No |
| `--phil-tooltip-middle` | Where it stands along the button | computed | No |
