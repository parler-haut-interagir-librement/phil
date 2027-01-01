# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ux-css` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.9.1-alpha.

### Changed

- The dialogs, the image of the lightbox, the panels placed against a button and the sheets at the top or at the foot
  are at most as high as the screen with the bars of a phone's browser shown, in `svh`: they no longer jump while those
  bars come and go. A sheet on a side, as high as the screen, keeps `dvh`.

### Fixed

- A part of a page with its own `data-theme` takes the surface, the text colour and the accent of its scheme: it kept
  those of the page, on which its muted text could not be read. It now paints a background: `background: none` on it
  takes it away.
- A dark page, or a dark part of one, prints in the light scheme: it came out dark, or in pale grey on white where the
  browser leaves the backgrounds out.
- An `svg` in a line of text, a link, a heading or a cell stays in the line: it broke the line before and after it.
  Elsewhere it is still a block.
- `package.json` gives the version of the package: it still said 0.5.0.

## 0.9.0-alpha - 2026-12-26

### Added

- `ContrastRule` checks the states too: the fill of each role mixed towards the text under the pointer and when pressed,
  the text and the focus ring on a quiet fill. `State` names the state of a `Pair`, at rest by default, or disabled for
  a pair of the site, and a `Violation` says it. `Oklch::mixedWith()` and `Oklch::over()` compute the colours seen.
- The target of browsers, Baseline newly available, with a table of what only some browsers have and of what a page does
  without it.
- `isStandalone` and `isWanted`, on a link: one that stands alone, and one to a page still to be written.
- The place of a `popover-content`, a `dropdown-menu-content`, a `date-picker-panel` and a `tooltip-wrapper` with the
  attribute `popover`, by anchor positioning, against what opened it: `isTop`, `isBottom`, `isStart` and `isEnd` for the
  side, `isAlignedStart`, `isAlignedCenter` and `isAlignedEnd` along it. With no room there, it is pushed back into the
  screen, goes to the other side, or lies at the foot of the screen, as it does in a browser without anchors.
- The base dresses four more elements: `article` as a card, `output` in tabular figures, `[role="group"]` around
  controls as a row, and `[aria-busy="true"]` under a ring, still usable. The `article` that holds the `h1` is the page
  itself and takes no frame; an `article` that was bare until now, an answer or a review, gains one.
- `isSection`, with `isShallow` and `isDeep`, and `isMasonry` among the layout classes; `isTruncate`, `isBillboard`,
  `isLift`, `isAttention`, with `hasShake`, and `isEnter` among the utilities. None moves anything under reduced motion.
- The look of the `Preview` and `Playground` recipes of the kit, by their `data-slot`.
- A page of the custom properties the classes read, each with its default and whether a site sets it.

### Changed

- A checked `toggle` takes the loud border of the brand: its fill alone stood too close to the surface to tell it from
  one that is off (WCAG 1.4.11).
- A selected row of a table or `tree-item` takes the loud border of the brand, at 3:1, for the same reason. Every
  `tree-row` keeps the room of that border, one pixel on each side, so that nothing moves when it is selected.
- The colour of the `data-color` of a badge keeps its hue but moves its lightness as far as its text needs to reach
  4.5:1: a dark purple could not be read in the dark scheme, nor a yellow in the light one.

### Removed

- **Break.** `hasFloatingLabel`, `hasChartJs`, `isChartCanvas` and `isRelativeTime`, with the recipes or the markup of the
  kit that wrote them.
- **Break.** `[popover][data-placed]`, `--phil-tooltip-arrow-x` and `--phil-tooltip-arrow-y`, which a controller wrote
  with the place it had computed. The arrow of a tooltip needs its `tooltip-wrapper` and a
  `data-slot="tooltip-trigger"` in the `hasTooltip` box; the sides are written on the wrapper, no longer on the bubble.
- **Break.** `isTable`, `isTableHeader`, `isTableBody`, `isTableFooter`, `isTableRow`, `isTableHead`, `isTableCell` and
  `isTableCaption`: a table is dressed by its elements, and that of the kit by the `data-slot="table"` of the `table`. A
  selected row is any `tr` with `aria-selected="true"`. The header of a row, in the body, is centred like its cells.
- **Break.** `isDialog`, `isDialogHeader`, `isDialogTitle`, `isDialogDescription`, `isDialogFooter` and the same of
  `isSheet`, for the `data-slot` of each part; `isCollapsible`, `isCollapsibleTrigger` and `isCollapsibleContent`, for
  `details` and theirs; `isCredit`, `isLicense` and `isCreation`, for any `small` of a `figcaption`; `isDescription`,
  for the `details` of a `figure`. An `hr` needs no `isSeparator`, which stays for a `div` with a label. A `dialog`
  without a class is as wide as its panel size allows.
- **Break.** `isImage`: the base already makes a block of every `img`. The classes that go with it stay, on the `img`.
  In an `aspect-ratio`, a `before-after` or an `isProse`, what the image asks for wins over the box, as before.
- **Break.** `isCardHeader`, `isCardBody`, `isCardTitle`, `isCardDescription`, `isCardFooter` and `isCardAction`, for
  the `data-slot` of each part: `card-header`, `card-content`, `card-title`, `card-description`, `card-footer` and
  `card-action`. `isCard` stays, for a card that is not an `article`.
- **Break.** The classes of the components of the kit and of their parts, for the `data-slot` the recipes already write:
  `isAccordion…`, `isActivityCalendar…`, `isActivityLegend`, `hasActivityCalendar`, `isAlert…`, `isAspectRatio`,
  `isAvatar…`, `isBeforeAfter…`, `isBreadcrumb…`, `isButtonGroup…`, `isCarouselFrame` and its parts, `isChart…`,
  `isColorPicker…`, `isDatePicker…`, `isDropdown…`, `isEmpty…`, `isField…`, `isFileInput…`, `isHotspot…`, `isItem…`,
  `isKbdGroup`, `isNumberInput…`, `isPagination…`, `isPodium…`, `isPopover`, `isProgressRing…`, `isRating…`,
  `isScratchCard…`, `isScrollArea`, `isSeasonal…`, `isSkeleton`, `isSparkline…`, `isSpinner`, `isStepper…`, `isTab…`,
  `isTag…`, `isTimeline…`, `isToggle…`, `isTooltip…` and `isTree…`; `isSwitch`, for `role="switch"`. The tones, the
  sizes, the looks, the sides, the states and `isCarousel` stay. The rules read the `data-slot` under `:where()`:
  nothing changes in the look, and one class of a site overrides them. The [upgrade notes](UPGRADE.md) name the
  `data-slot` of each class and the steps for a site.

### Fixed

- `dist/social.css` no longer stops `asset-map:compile` in production: its opening comment gave an example of an import,
  which AssetMapper followed to a file that does not exist. A site that left the sheet out with `excluded_patterns` can
  drop that setting.
- A busy button whose label is in an element, as that of `AnimatedButton`, keeps its name for screen readers: the
  label is hidden by its opacity, no longer by `visibility: hidden`.
- Where the system forces its colours, what is pressed, current, checked or selected shows again, in the colours of a
  selection: a button, a toggle, a reaction, a page, a tab, a step, a row of a table or of a tree. `progress` and
  `meter`, which disappeared, have an edge and a value; the swatches of a colour picker, the legend of a chart and the
  levels of an activity calendar keep their colours; a busy button hides its label under its ring.
- A selected row keeps its fill in an `isStriped` table, where every other one took the fill of the stripes, and
  its colours under the pointer in a `hasHover` one, where the system forces them.

## 0.8.0-alpha - 2026-12-22

### Added

- `css/families/`: 25 more families, one sheet each, which a site imports on demand — the families of Tailwind CSS but
  the six the palette already has, which keep their hues, and `brown`, `camo`, `choco`, `jungle` and `sand` of Open
  Props. Each has the thirteen tones of the palette, numbered by their OKLCH lightness, within sRGB, and keeps the
  contrast rule with the palette and every other family; the hue and chroma follow its source, credited in the sheet
  (MIT License). Copied to `dist/families/` by `bin/build.php`.
- `css/social.css`: the colours of the brands, `--phil-social-<kind>` for each international kind of address of
  `phil/url`, after Open Props, Simple Icons for Instagram (`#FF0069`), and the guidelines of each platform; an element
  marked `data-url-type`, as `link_tag()` of `phil/url-bundle` writes it, paints the `svg` of its icon in the colour of
  the brand, with a halo where the brand alone falls below 3:1 on the surface, and in the colour of text in forced
  colours. Decorative: the text of the link keeps its colour. Copied to `dist/social.css`.
- `css/layers/base.css`: the `time` element, without a class, takes tabular figures: its digits keep their width when a
  script writes it again in the reader's zone, as the `Time` recipe of `phil/ux-kit-bundle` does.
- `css/layers/components.css`: a button marked `aria-busy="true"` shows the spinner of `isLoading` with no class, as the
  `Button` recipe of `phil/ux-kit-bundle` writes it.
- `css/tokens/palette.css`: tones `15` and `99` of `brand`, `red`, `green`, `amber`, `blue` and `violet`, which only
  `neutral` had: every hue has thirteen tones.

### Changed

- `css/layers/components.css`: the accordion is dressed by `data-slot="accordion"`, its `details` ruled off from each
  other, as the `Accordion` recipe of `phil/ux-kit-bundle` writes it, under `:where()`; `isAccordion`,
  `isAccordionItem`, `isAccordionTrigger` and `isAccordionContent` dress the same, at no specificity either, for markup
  written by hand.
- `css/layers/components.css`: the alert is dressed by `data-slot="alert"` and its parts by `alert-title`,
  `alert-description` and `alert-action`, under `:where()`; an icon first in it lies in a column with no class, where
  `hasIcon` did it. `isAlert`, `isAlertTitle`, `isAlertDescription` and `isAlertAction` dress the same, for markup
  written by hand until it uses the `Alert` recipe.
- `css/layers/base.css`: a `select` without `multiple` or `size` is the customizable select where the browser supports
  `appearance: base-select`: its button reads as a field, its list `::picker(select)` as a raised panel, its options
  at touch-target height, the selected one in medium weight with its `::checkmark` in the brand, its `::picker-icon`
  turned while it is open. The keys, the typeahead and the roles stay the browser's; elsewhere, the native select.
- `css/layers/components.css`: the small select is read from `data-slot="select"` and `data-size="sm"` under
  `:where()`, as the `Select` recipe of `phil/ux-kit-bundle` writes it.

### Removed

- `css/layers/components.css`: the classes of the select made of a popover, `isSelectTrigger`, `isSelectValue`,
  `isSelectIcon`, `isSelectContent`, `isSelectViewport`, `isSelectScroll`, `isSelectGroup`, `isSelectLabel`,
  `isSelectItem`, `isSelectItemText`, `isSelectIndicator` and `isSelectSeparator`: the `Select` recipe is now the
  native select, dressed by the base layer.

## 0.7.0-alpha - 2026-12-18

### Added

- `css/layers/components.css`: the error summary, `isErrorSummary`, the errors of a form gathered above it in the tone
  of danger, whatever tone class it carries, its focus ring on `:focus` since a script focuses it, and its title,
  `isErrorSummaryTitle`, above the list of its links.

### Changed

- The README shows the OpenSSF Scorecard badge.
- `doc/elements.md`: lists without bullets. Safari with VoiceOver stops announcing a list whose bullets are gone, unless
  it is in a `nav` or carries a role: the page names the role each component that takes the bullets off a `ul` or an
  `ol` wants, `role="list"` or that of its widget. The examples of `doc/components.md` follow it, the dropdown menu
  and a new example of the stepper, and a test checks both against `css/layers/components.css`.

## 0.6.2-alpha - 2026-12-11

### Fixed

- `css/layers/base.css`: reduced motion, under `prefers-reduced-motion: reduce` or below `data-motion="reduce"`, reaches
  the pseudo-elements of a view transition, `::view-transition-group(*)`, `::view-transition-old(*)` and
  `::view-transition-new(*)`, of the root or of a scoped transition, and stops a scroll-driven animation, put back on
  the document timeline by `animation-timeline: auto`: its duration of 0.01ms was spread over the whole scroll range.

## 0.6.1-alpha - 2026-11-26

### Added

- `css/layers/components.css`: the seasonal decor, `isSeasonalDecor`, which takes no room, its canvas laid over the page
  without taking a click, `isSeasonalDecorCanvas`, its poppy fixed in a lower corner, `isSeasonalDecorPoppy`, the button
  that closes it in the other, `isSeasonalDecorClose`, the eggs of a hunt, `isSeasonalEgg`, targets of 2.75rem, and its
  count, `isSeasonalDecorCounter`, hidden while empty; the canvas, the button and the eggs left out on paper.
- `css/layers/components.css`: the podium, `isPodium`, the second, the first and the third side by side in
  `isPodiumPlaces`, each `isPodiumPlace` by its `data-place`, its name, its score and its step, `isPodiumStep`, whose
  height tells the place; `data-state="waiting"` holds the steps and the names below and `rising` raises them, the third
  first, over 1.2 seconds, only without `prefers-reduced-motion: reduce`; a border on the steps under forced colours.
- `css/layers/components.css`: the scratch card, `isScratchCard`, its prize, `isScratchCardPrize`, under its cover,
  `isScratchCardCover`, scratched by a finger without scrolling, its button, `isScratchCardButton`, and its message,
  `isScratchCardMessage`, hidden while empty.
- The documentation of the elements gives the shape of a table of data the styles assume: one row of column headers
  with `scope="col"`, row headers with `scope="row"`, no header cell over several columns or rows and no `headers`
  attribute, a group of columns as a table of its own with its `caption`, a row of totals headed in its first column.
- `css/layers/components.css`: the button of the sounds of a celebration, `isCelebrationSound`, in small type, left out
  on paper.

## 0.6.0-alpha - 2026-11-24

### Added

- `css/layers/components.css`: the range of the date picker, `isDatePicker.hasRange`, its two fields in
  `isDatePickerPart` labels and its two months in `isDatePickerMonths`, each an `isDatePickerCalendar`, side by side
  where the panel holds both and stacked where it does not; the days of the range, marked by `data-range`, filled and
  underlined, its start and its end filled loud and bold, in the colours of the selection of the system under forced
  colours, the fill fading in only without `prefers-reduced-motion: reduce`.
- `css/tokens/palette.css`: `--phil-neutral-15`, `oklch(0.15 0.012 265)`, `#090B10`.
- `css/layers/components.css`: `isThemeSwitcher`, the group of the choice of the colour scheme, without the frame of a
  `fieldset`; `isStickyHeader`, a header kept at the top of the screen, the scroll padding of the root kept below it
  through `--phil-sticky-header-size`, and `hasHideOnScroll`, which slides it away while `data-hidden` is set, at once
  under `prefers-reduced-motion: reduce`; `isTimeline`, `isTimelineItem`, `isTimelineDate` and `isTimelineContent`,
  dated entries down a line with their markers, in the colour of the text under forced colours; `hasFloatingLabel`, a
  label inside its empty control that moves above it once the control has a value or the focus, without motion under
  `prefers-reduced-motion: reduce`.

### Changed

- The dark surface, `--phil-color-surface` in the dark scheme, is `--phil-neutral-15`: the text reaches 17:1 on it
  and the muted text 7.3:1, both above the 7:1 of success criterion 1.4.6.
- The heights of the screen are in `svh`, which stays put while the bars of a phone's browser come and go:
  `isFullHeight` at `100svh`, `isBleed` at `40svh` below 48rem, and the list of `isSelectViewport` within the screen.
  The dialogs, the sheets and the lightbox keep `dvh`, which they fill.
- `doc/themes.md` writes the reader's choice of scheme on the root, or nothing for the system's.

## 0.5.0-alpha - 2026-11-12

### Added

- `css/tokens/colors.css`: `--phil-color-veil`, black at 72 % in both schemes, and `--phil-color-on-veil`, the light
  text on it, which reaches 9:1 over a white picture.
- `css/layers/components.css`: `hasOverlayCaption`, a figure whose caption lies over the foot of its image on the veil;
  `isGallery.hasLayoutCarousel`, its figures in one row that scrolls and snaps, a marker per figure by `::scroll-marker`
  named by `attr(data-marker)`, and a button on each side by `::scroll-button()`, named by `attr(data-previous)` and
  `attr(data-next)`, where the browser draws them, right to left the button at the start standing on the right and
  pointing to it, that at its end to the left; `isHotspots`, `isHotspotsList` and `isHotspot`, the points over an
  image, placed by `hasHotspotX0` to `hasHotspotX100` and `hasHotspotY0` to `hasHotspotY100` in steps of five, or by a
  typed `attr()` of their `data-x` and `data-y`, a list under the image below 36rem; `isHero`, `hasHeroScreen`,
  `hasHeroLarge`, `hasHeroStart`, `hasHeroCenter`, `isHeroMedia` and `isHeroContent`; `isVideo`, kept at the ratio of its
  `width` and `height`; `isFigureGroup` with `hasTwoColumns`, `hasThreeColumns` and `hasFourColumns`.
- `css/layers/components.css`: the frames of an image drawn from the tokens, `hasRounded` (`--phil-image-radius`),
  `hasFramed` (`--phil-image-frame-width`, `--phil-image-frame-color`) and `hasRaised` (`--phil-image-shadow`); `hasToken`,
  a square box the picture covers, cropped to a disc inside a ring (`--phil-image-token-width`,
  `--phil-image-token-color`); `hasPixelated`, `image-rendering: pixelated`.
- `hasTransition`, the name of an image in a view transition: `--phil-image-transition`, set by a class of the site, or
  the `data-transition` of the image through a typed `attr()` where the browser reads one, Chromium 133 and later.
- The images on paper: a figure, an item of a gallery, a lightbox, an image with points and a hero never cut between two
  pages, a caption kept with its image, an image never taller than `--phil-image-print-height` (85% of the page) and
  shown whole unless it covers its box, a caption, the content of a hero or a point laid over an image printed with its
  veil, a carousel printed as the grid of a gallery without markers or buttons, a deferred gallery rendered whole, the
  close button and backdrop of a lightbox and the canvas of a celebration left out.
- `css/layers/components.css`: `isCelebration`, `isCelebrationMessage` and `isCelebrationCanvas`, the canvas of a
  celebration fixed over the whole page above its content, letting every click through, and never shown under reduced
  motion, whether the system asks for it or an ancestor carries `data-motion="reduce"`.
- `isAspectRatio` reads the ratio of its class, `hasRatio16x9`, `hasRatio4x3`, `hasRatio3x2`, `hasRatio1x1`,
  `hasRatio21x9`, `hasRatio3x4`, `hasRatio2x3` and `hasRatio9x16`, as an image does, or of its `data-ratio-width` and
  `data-ratio-height` through a typed `attr()` where the browser reads one, Chromium 133 and later; else
  `--phil-aspect-ratio`, else a square.
- `isBadge` reads the colour of its `data-color` through a typed `attr()` where the browser reads one, into
  `--phil-badge-color`.

### Changed

- An aspect ratio and the colour of a badge no longer need a `style` attribute, and hold under a strict Content
  Security Policy. `--phil-aspect-ratio` and `--phil-badge-color`, set by a class, still work everywhere; a ratio or a
  colour given only in a data attribute applies where the browser types `attr()`.
- The branch alias of `dev-main` is `0.5.x-dev`; `package.json` is at `0.5.0`.

### Fixed

- The dates of 0.3.0-alpha and 0.4.0-alpha, both released on 2026-11-11.

## 0.4.0-alpha - 2026-11-11

### Added

- `css/tokens/colors.css`: `--phil-color-placeholder-brand`, `-red`, `-green`, `-amber`, `-blue` and `-violet`, quiet
  tones in clear and in dark for the box of an image while it loads.
- `css/layers/components.css`: with `isImage`, `hasPlaceholderNeutral`, `hasPlaceholderBrand`, `hasPlaceholderRed`,
  `hasPlaceholderGreen`, `hasPlaceholderAmber`, `hasPlaceholderBlue`, `hasPlaceholderViolet`, and `hasPlaceholder`,
  which reads `--phil-image-placeholder` set by a class of the site; `hasPreview`, the blurred preview the kit paints
  laid out as the picture, covering or contained; `isDescription`, the disclosure of a long description under an
  image; `isGallery.isDeferred`, its cells rendered with `content-visibility: auto`, kept off screen at the ratio of
  their `data-width` and `data-height` read by a typed `attr()`, or in a square cell `--phil-gallery-column` high where
  the browser does not type it, their size remembered once rendered, and reaching into the gap by the width of the
  focus ring, which their paint containment would clip; where colours are forced, `isLightboxTrigger` keeps the frame
  of a system button.

### Changed

- The branch alias of `dev-main` is `0.4.x-dev`; `package.json` is at `0.4.0`.

## 0.3.0-alpha - 2026-11-11

### Added

- `css/layers/components.css`: `isCredit`, `isLicense` and `isCreation`, a line each under the caption of an image;
  `isGallery`, a container whose list lays its figures in a grid of columns `--phil-gallery-column` wide at least,
  read by a container query, its gap `--phil-gallery-gap` growing from 48rem; `isLightbox`, `isLightboxTrigger`, a
  button without a fill that keeps the focus ring, `isLightboxDialog`, a dialog as wide as the screen whose image is
  shown whole, and `isLightboxClose`, in its end corner.

### Changed

- The branch alias of `dev-main` is `0.3.x-dev`; `package.json` is at `0.3.0`.

## 0.2.0-alpha - 2026-11-11

### Added

- `css/layers/components.css`: `isImage`, an image of the content as a block, never wider than its container, its
  height following its width, for the `Image` and `Picture` components of the PHIL UX kit.
- With `isImage`: the layouts `hasLayoutFixed` and `hasLayoutFullWidth`; the ratios `hasRatio16x9`, `hasRatio4x3`,
  `hasRatio3x2`, `hasRatio1x1`, `hasRatio21x9`, `hasRatio3x4`, `hasRatio2x3`, `hasRatio9x16`, and `hasRatio`, which
  reads `--phil-image-ratio` set by a class of the site, never by an inline style; the fits `hasFitCover` and
  `hasFitContain`; the crops `hasPositionCenter`, `hasPositionTop`, `hasPositionBottom`, `hasPositionLeft` and
  `hasPositionRight`.

### Changed

- The branch alias of `dev-main` is `0.2.x-dev`; `package.json` is at `0.2.0`.

## 0.1.1-alpha - 2026-11-11

Published by mistake with the content of 0.1.0-alpha; use 0.2.0-alpha.

## 0.1.0-alpha - 2026-11-11

### Added

- `css/tokens/dimensions.css`: space, text, radius and shadow scales in t-shirt sizes (`--phil-space-3xs` to
  `--phil-space-4xl`, `--phil-text-xs` to `--phil-text-4xl` on a modular ratio), the global multipliers
  `--phil-scale`, `--phil-scale-space`, `--phil-scale-text` and `--phil-scale-radius`, system font stacks, line
  heights and measures, font weights, line widths, the heights of controls with a touch target of 2.75rem, the size of
  a check box, panel widths, stacking, the disabled opacity and the mixes of a hover and a press, the focus ring,
  durations and easings.
- `css/tokens/palette.css`: seven OKLCH hues — neutral, brand, red, green, amber, blue, violet — of eleven tones
  numbered by their lightness, 05 to 95, and the neutral 99; every tone in sRGB.
- `css/tokens/colors.css`: the colour roles in one theme, each `light-dark()` of two tones: the surface, the raised
  surface, the text, the muted text, the link, the focus ring, the border, the shadow, the backdrop and the five levels
  of an activity calendar; the fill/border/on ×
  quiet/loud grid of the roles brand, neutral, danger, success, warning and info. The page follows the system;
  `data-theme="light"`, `"default"` or `"dark"` chooses, on the root or on any element.
- `css/layers/base.css`: the classless base — box sizing, the page, headings, paragraphs, lists, `hgroup`, links,
  the focus ring, media, figures, `small`, `hr`, code, quotes, `mark`, `kbd`, `abbr`, `dt`, `dd`, `hidden`; forms —
  `fieldset`, `legend`, `label`, every type of `input`, `select`, `textarea`, `:disabled`, `:user-valid`,
  `:user-invalid`, `aria-invalid` — with the markup of Symfony's `form_row` dressed as it comes; `button` and its
  equivalents, reading six `--phil-tone-*` colours; tables with their overflow in a `figure`; `dialog`, modal or not,
  with its `::backdrop`, a popover having none, and fading in the top layer; `details` animated up to `height: auto`
  where the browser allows it;
  `nav` and `aria-current`; `progress`, `meter`; `[popover]` — and the reader's display preferences: the end
  of every animation under `prefers-reduced-motion` or `data-motion="reduce"`, the muted text and the borders at
  full contrast under `prefers-contrast: more` or `data-contrast="more"`, and the root at 112.5 % or 125 % under
  `data-text-size="large"` or `"larger"`.
- `css/layers/layout.css`: `isStack`, `isCluster`, `isCenter`, `isNarrow`, `isSplit` (two columns from 48rem),
  `isGrid`, `isFullHeight`, `isCover` with `isCoverBody`, `isBleed` and its slanted `hasEntrance`, each gap a custom
  property
  of its own.
- `css/layers/components.css`: `isEyebrow`, `isHeadline`, the clip reveal `isReveal` with its states `isRevealing`,
  `isPulsing` and `isCurrent` and the custom properties `--phil-reveal-size`, `--phil-reveal-duration` and
  `--phil-reveal-caret`, the pause/play button `isRevealToggle`, `isLogo`, `isProse`, the reaction `isReaction` with a
  touch target of 2.75rem and the picker `isReactionPicker` and `isReactionPickerPanel`; the tones `isPrimary`,
  `isNeutral`, `isDanger`, `isSuccess`, `isWarning` and `isInfo` on any component; the sizes `isSmall` and `isLarge`,
  inherited; the button looks `isButton`, `isSecondary`, `isGhost`, `isLink`, `isOutline`, `isLoading`, `hasIcon`,
  `isIconOnly` and
  `isButtonGroup`; `isBadge` and `isAlert` with `isLoud`; `isCard` with `isCardMedia`, `isCardBody`, `isCardTitle` and
  `isCardLink`; `isEmptyState`; `isTabs`; `isSheet` with `isStart`, `isTop` and `isBottom`; `isSwitch`; `isTooltip` with
  `hasTooltip`; `isDropdown` with `isDropdownMenu`; `isAccordion`; `isBreadcrumb`; `isPagination`; `isStepper` with
  `isDone`; `isCarousel`; `isSpinner`; `isSkeleton`; `isAvatar`; `isSeparator` with `isVertical`; `isActivityCalendar`;
  a class of its own for each part of the recipes of the kit, from `isCardHeader`, `isDialogClose`, `isSelectItem` or
  `isTabPanel` to `isTableRow`, listed in `doc/components.md`, the rules reading none of the recipes' data attributes;
  `isStriped`, `hasHover` and `isScrollable` for tables; `isQrCode` with `isQrCodeCaption`; the `hl-*` classes of
  highlighted code in colour roles; `.ujo-print-fallback`, the fallback of UJO (Universal JSON Output) media shown only
  on paper.
- `css/layers/utilities.css`: `isVisuallyHidden`, `isSkipLink`, `isMuted`, `isGrow`.
- `css/phil-ux.css`, the entry that orders the seven layers and imports each file into its own; `dist/phil-ux.css`,
  the same as one file; `dist/tokens.json`, the tokens in the format of the Design Tokens Community Group (2025.10),
  generated from the CSS, which stays the source; `bin/build.php`, which writes both, the tests failing while either
  is stale; `package.json` for npm, exporting `tokens.json`.
- `Color\Oklch`: an OKLCH colour read from CSS, converted to linear sRGB, its gamut, its WCAG relative luminance and
  the contrast ratio between two colours.
- `Token\TokenSheet`, `Token\Tone` and `Token\Scheme`: the custom properties of one or more stylesheets, the later
  winning; the tones of the palette, the roles of the grid, and a property resolved in a scheme through `var()`,
  their fallbacks and `light-dark()`.
- `Contrast\ContrastRule`, `Contrast\Pair` and `Contrast\Violation`: the contrast rule on a token sheet — tones 50
  apart at 4.5:1 and 40 apart at 3:1, every tone in sRGB, the pairs of the page, of the activity calendar and of the
  grid on both surfaces and in both schemes, and the pairs a site adds.
- `Stylesheet\StylesheetBundler`: the layered imports of an entry inlined as `@layer` blocks; an import outside the
  directory of the entry, absolute or climbing above it, refused.
- `Token\DesignTokens`, `Token\Calc` and `Token\Quantity`: the custom properties of a sheet as DTCG tokens — groups
  from the names, aliases from `var()`, colours, dimensions, durations, numbers, font weights and families, cubic
  Béziers and shadows, `calc()` computed within bounds, the dark value of `light-dark()` and the CSS as written in an
  extension, what has no type left out and named; the fuzz targets `calc` and `design-tokens`.
- `Exception\UxCssException`, `Exception\InvalidColor`, `Exception\UnreadableSheet`.
- `css/layers/components.css`: the classes of the recipes `ColorPicker`, `DatePicker`, `CopyButton`, `AnimatedButton`, `Tree`,
  `Rating`, `NumberInput`, `FileInput`, `Tag`, `RelativeTime`, `ProgressRing`, `Sparkline` and `BeforeAfter`; `isStepperItem`,
  `isStepperLabel`, `hasActivityCalendar`, `isActivityCalendarDay`, `isActivityCalendarBlank`, `isActivityLegend`; the
  arrow of
  `isTooltip`, on the edge named by `isTop`, `isBottom`, `isStart` or `isEnd`, in logical properties.
- `css/layers/components.css`: the classes of the recipes `AspectRatio`, `Collapsible`, `Kbd`, `Field`, `Item`,
  `ScrollArea`, `Toggle`, `ToggleGroup` and `RadioGroup` of the PHIL UX kit, of the blocks `LoginForm` and
  `SignupForm`, and of the charts: `isChart` and its parts, each series in a tone, the line of each tone but
  `isPrimary` in a dash of its own; `isHorizontal` and `isResponsive` on a field, `isHorizontal` and `isVertical` on a
  scroll area and a radio group.
