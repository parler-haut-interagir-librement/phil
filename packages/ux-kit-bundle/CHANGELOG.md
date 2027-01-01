# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ux-kit-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.11.1-alpha.

### Changed

- The development requirements accept `phil/almanac` 0.3, the minor version its main branch opens, as well as 0.2.
- `BrowserTestCase` skips the tests of a suite, with the reason, when no Chrome session starts, where they failed. Set
  `failOnSkipped="true"` in the configuration of a browser suite, so that a run that checked nothing is not a success.
- Requires `symfony/filesystem` `^8.2.3`, a development requirement until now.

### Fixed

- `Celebration` plays again once its sounds are on: a method of its controller, `context()`, was hidden by the `context`
  Stimulus sets on every controller. Turning the sounds on, then each celebration, threw "this.context is not a
  function", and neither drew nor said the message, those `Podium` and `ScratchCard` ask for included. The method is
  `audioContext()`. A copy of the recipe takes the new controller.
- The installation guide says that `ux:install` needs `symfony/http-client` to download the kit, and shows how to
  install several recipes, which the command takes one at a time.
- `phil:ux-kit:migrate-images` escaped twice what a template had escaped: `&amp;` became `&amp;amp;` in a text
  alternative, and an address lost its parameters. A value holding a Twig block, or both kinds of quotes, is now left
  for a person to rewrite.
- `phil:ux-kit:migrate-images --write` could leave half of a template when the disk was full, after saying it was
  rewritten. A template is now written beside the one it replaces, then renamed over it, its mode and a symbolic link to
  it kept. One that cannot be written stays whole and is named, the others are rewritten, and the command fails.
- `Rating`: a note between two stars, such as 2.5, is offered and checked in a form, where it was lost when the form
  was sent; with `required`, the choice of no star is no longer offered, which let 0 through; read-only, the stars
  show the nearest half, 2.99 as three.
- `Celebration`: a second celebration no longer drops the message of the first, nor the reveal of a drum roll: they
  are said together; a message given twice is said each time; the celebrations get discreet when the session storage
  is full too; with `autoplay` and an empty first message, the next one shows without JavaScript.
- `Celebration` ends after its `duration` on a slow device too, where it lasted up to several times as long: a frame
  counts for the time it took, and the pieces move as far. The time the tab is hidden still does not count.
- `Carousel`: the button pressed up to the last slide keeps the focus, which went back to the top of the page. It is
  `aria-disabled` rather than `disabled`: a rule or a test of your own on `:disabled` takes `[aria-disabled="true"]`. A
  copy of the recipe takes the new controller.
- `phil:ux-kit:migrate-images` doubles the backslash of a text, which a component reads as an escape: `C:\new` lost it.
- `ThemeSwitcher`: where the browser refuses the storage, the scheme chosen is kept when the switcher comes back in
  the same page, after a Turbo visit for instance. A storage emptied in another tab, by `localStorage.clear()`, gives the
  scheme of the system back at once.
- `StickyHeader`: when the header grows, on a narrower window or a zoom, the element that has the focus is scrolled
  out from under it.
- `image_check()` reports a text alternative that holds only spaces.
- `Image`, `Picture` and `Figure` keep the `lang` they are given: it reaches the text alternative, the caption, the
  credit, the license and the description, and not the words of the catalogs.
- `NumberInput`: with `step="any"`, the buttons add or take one, up to the limit, where they did nothing. A button that
  has no step left to give says so, as `+` at 24 for 12 to 30 by 12, and no longer sends `input` and `change` for
  nothing. It is `aria-disabled` rather than `disabled`, and keeps the focus it lost when pressed up to the limit: a
  rule of your own on `:disabled` takes `[aria-disabled="true"]` too. A copy of the recipe takes the controller and its
  core, where `stepped()` replaces `blocked()`.
- `ErrorSummary`: a link no longer leaves the focus out of the screen when the control is far below the legend of its
  set.
- `Video`: a track given twice is written once, and one track only is the default; a private language, such as
  `x-elvish` or `fr-x-joual`, is kept.

## 0.11.0-alpha - 2026-12-26

### Changed

- **Break.** The functions and constants a controller of the kit exported are in the core beside it: `moved` in
  `tabs_core.js`, `iso`, `parse` and `weeks` in `date_picker_core.js`, `hiddenAfter` in `sticky_header_core.js`, and so
  on for each; `stored()` of `ThemeSwitcher` takes a function that gives the storage, then the key. A copy of a recipe
  takes its controller and its core together. Nothing changes in the page.
- **Break.** The words of `Image`, `Picture`, `Lightbox`, `Gallery`, `Video`, `Carousel`, `ReactionPicker`, `Podium`,
  `ScratchCard`, `AnimatedHeadline`, `Celebration` and `SeasonalDecor` come from the `phil_ux_kit` catalogs too: no
  recipe writes English in a French page any more. Their props, `closeLabel`, `descriptionLabel`, `slideLabel`,
  `counter` and the others, are `null` by default; the English words are unchanged. The creation of an image is said in
  the language of the page (`Créé à l’aide de l’IA générative`), as are what a carousel and its slides are announced as,
  and the name of a `Carousel:Item` outside a `Carousel`. The controller of `AnimatedHeadline` holds no English text any
  more: a template of its own gives it `pauseLabel` and `playLabel`. These recipes require `symfony/translation`, the
  bundle registered and `symfony/ux-twig-component` `^3.9`; those with a controller, `symfony/stimulus-bundle` `^3.9`;
  `Image`, `phil/ux-kit-bundle` `^0.11`, whose catalogs hold its words.

- The slides of `Carousel` scroll in a group that carries its name and takes the focus, which the region no longer does:
  the arrows scroll it without the controller too (WCAG 2.1.1). A copy of the recipe takes `Carousel` and
  `Carousel:Content` together.
- **Break.** `RelativeTime` writes the moment whole through ICU, in the language of the page: `dateStyle`, `timeStyle` and
  `timezone` replace `format`, which wrote `Y-m-d H:i`. It writes no class nor `title` any more: once the time from now is
  written, the date follows it in hidden text. The controller reads the nearest `lang` and takes its words from the core
  `relative_time_core.js`. The recipe requires `twig/intl-extra`.
- **Break.** `Dialog`, `Sheet` and `Lightbox` no longer close on a click outside, which could lose what they hold:
  `closedby="closerequest"` by default, and `closedby="any"` with `isLightDismiss`.
- **Break.** `Field:Error` and the error of `LoginForm` take no `role="alert"` any more: an error rendered with the page is
  read through its control, which names it; a page that writes one later gives it the role.
- **Break.** `Popover`, `DropdownMenu` and its submenu, `Tooltip` and `DatePicker` are placed by the stylesheet alone, by
  anchor positioning, against the button that opened them: the controllers compute no place any more, and `placement()`,
  `sideClasses()`, `data-placed` and the listeners of `scroll` and `resize` are gone. `side` and `align` become classes,
  `isTop`, `isStart`, `isAlignedEnd`…, that need `phil/ux-css` `^0.9`: a copy of a recipe takes its templates, its
  controllers and the stylesheet together. A panel no side of the screen holds, and any in a browser without anchors,
  lies at the foot of the screen.
- **Break.** `side="left"` and `side="right"` of `Popover`, `DropdownMenu` and `Tooltip` are the start and the end of the
  reading direction, as for `Sheet`: right to left, `left` is on the right.
- **Break.** `Tooltip` has no `content` nor `arrow` target, no `contentSelector` nor `arrowSelector` value, and its arrow
  no identifier.
- Every recipe requires `symfony/ux-twig-component` and `symfony/stimulus-bundle` at `^3.9`, and the kit `phil/ux-css` at
  `^0.9`: `^0.6.3` left out every version since 0.7. The bundle requires the `intl` extension of PHP.
- **Break.** The recipes no longer write a class for what the stylesheet reads from the element or from the `data-slot`:
  `Image`, `Table`, `Collapsible`, a horizontal `Separator`, a `Card` of the default size and the parts of `Card`,
  `Dialog`, `AlertDialog`, `Sheet`, `LoginForm` and `SignupForm` lose theirs, whose names and replacements the changelog
  of `phil/ux-css` gives. A page styled by one of them reads the element or the `data-slot` instead. A copy of a recipe
  installed earlier keeps its look with `phil/ux-css` 0.9: its elements and its `data-slot` are the same. `LoginForm`
  and `SignupForm` are to be installed again: their parts had no `data-slot`.
- **Break.** The recipes no longer write a class for a component or a part that its `data-slot` names already: the
  [upgrade notes](https://github.com/ph-il/ux-css/blob/main/UPGRADE.md) of `phil/ux-css` list them, component by
  component. The tones, the sizes, the looks, the sides and the states stay classes, and the `data-slot` do not change.
  The recipes and `phil/ux-css` 0.9 go together: install the copies again, the templates, the controllers and the cores
  of a recipe at once.
- **Break.** The controller of `DatePicker` gives the cells it creates the `data-slot` `date-picker-day` and
  `date-picker-weekday`, and that of `FileInput` gives each file of its list `file-input-item`: the attributes
  `data-date-picker-day-class`, `data-date-picker-weekday-class` and `data-file-input-item-class` are gone.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Added

- A core in plain JavaScript for every recipe with a behaviour, without Stimulus nor any dependency, which takes what it
  needs as arguments: what a key does, where the focus goes, what is kept of the files given. The controller plugs it
  into the page; another framework or a web component may take the core alone.
- `assets/listbox_core.js` and `assets/toolbar_core.js`: the keys and the moves of a list box with a single choice and of
  a toolbar, for an editor, until their recipes come.
- `phil_ux_kit()`, the name of a component of the kit for the templates of a bundle, in the subdirectory of the
  `ux_toolkit` configuration or of `phil_ux_kit.components.subdirectory`; one function in place of the copy each bundle
  held.
- A bundle declares the recipes its templates call under `extra.phil-ux-kit.recipes` of its `composer.json`. When the
  container is built, a warning lists those the application has not installed, the packages that call them and the
  `ux:install` commands to copy; `phil_ux_kit.recipes.check` turns it off.
- `@PhilUxKit/layout.html.twig`, the page the templates of a bundle extend: the stylesheet, the link to the content and
  `main`, in the language of the request, without a style of its own.
- The `Link` recipe: `isExternal` and `isWanted` say in hidden words that a link opens a new window or that its page is
  still to be written; `isInline` at false for a link that stands alone.
- The `Highlight` recipe, the filter `highlight_terms` and the core `highlight_core.js`: the words searched for in `mark`
  elements, whatever their case, their accents and their ligatures.
- The filters `signed`, `value_change`, `number_compact`, `bytes` and `duration_long`, written by ICU.
- The `component.json` of every recipe: its props, variants, controller, messages, accessibility, states, edge cases,
  tests and known issues, checked against its templates.
- The target of browsers of the recipes, Baseline newly available, in the installation guide.
- axe-core audits every recipe in the browser tests, and the contrast of every text again under the pointer, pressed and
  focused; the suite also checks the states under forced colours. The look follows `phil/ux-css` 0.9.
- The `Playground` recipe: an example whose props the reader changes, rendered again by the server at each choice, by a
  button without a script.
- The `component.json` of a recipe says `"required": true` for a prop without a default.
- The `Preview` recipe, for the pages that show components: a scene, light or dark apart from the page, and its code to
  copy; with `src`, a page of the site in a frame resized by three buttons, by the keys or by dragging. The core
  `preview_core.js` knows nothing of the frame, for another splitter.
- `ThemeSwitcher` with `isScoped`: the scheme of one part of the page, light or dark, on the element whose id is `scope`,
  nothing kept in the browser.
- [The showcase](doc/showcase.md): the pages of the recipes, off by default, their routes imported by the application.
  Each recipe has its example rendered, its variants, its playground, its props and its files, read from its README and
  its manifests; the section `showcase` of a `component.json` says what the page cannot guess.
- The prop `lang` of `Preview` and `Playground`, the language of the scene, and the block `body` of
  `@PhilUxKit/layout.html.twig`, all that `body` holds.
- [Pitfalls](doc/pitfalls.md), what component kits often get wrong and the rules of this one; a test keeps `innerHTML`
  and its likes out of every script of the kit.

### Removed

- **Break.** The `FloatingLabel` recipe: the label of a field stays above it.
- **Break.** The `ChartJs` recipe, which brought the script of a third party: `Chart` and `Sparkline` draw without one, and
  `phil/svg-chart` on the server.

### Fixed

- `DatePicker` takes a day the calendar does not have, such as `2026-02-30`, for no date, instead of March 2.
- `BrowserTestCase::open()` shows a page that moves, whatever the machine or Panther says of `prefers-reduced-motion`:
  run without `PANTHER_NO_REDUCED_MOTION`, a suite failed on everything it meant to watch moving. A test that wants
  reduced motion asks for it with `emulate()`, new in the class as `command()` is, which a suite no longer writes
  itself: a private method of either name in a class that extends it is to be removed.
- `RelativeTime` past its `limit` while the page is open shows the date again; it kept the last time from now.
- The days of `ActivityCalendar` no longer repeat their label in a `title`.
- The examples of `AlertDialog` name a variant `Button` has, `danger`: they failed with `destructive`.
- Two `Tabs` of the same values on a page no longer share the identifiers of their tabs and panels, once each has an
  `id`.
- A `Tooltip` and an open submenu follow what opened them while the page scrolls; they stayed where it had been.

## 0.10.0-alpha - 2026-12-22

### Added

- The `Time` recipe: a date, a time or both, written whole by ICU in the language of the page (`format_datetime` of
  `twig/intl-extra`) in the styles of `dateStyle` and `timeStyle`, inside a `time` whose `datetime` is the instant, or
  the day for a date alone, without a class, dressed by the base of `phil/ux-css`; never `Y-m-d` or `H:i` written by
  hand. `hasZone` names the zone after the time, short or long; `locale` writes another language, in `lang`. With
  `isLocal`, the controller `time` writes the moment again in the zone of the browser and says it is the reader's time;
  without a script, the server's time stays with its zone named. Its words come from the core `time_core.js`, without
  Stimulus or the DOM, tested on its own. Nothing is written for a missing moment. The recipe's `component.json`
  describes its props, states, edge cases and tests.
- The catalogs of the `phil_ux_kit` domain, in English and in French, under `translations/`: the bundle gives the
  words of the recipes to the application, which overrides any of them in its own catalog. `Time` is the first to use
  them, through `|trans`.
- The `component.json` of `Button` and of `Alert`, checked against their templates like that of `Time`.
- The page of the browser tests shows each colour and look of `Button`, each `Alert` with and without a role, and
  `Time`, its controller registered: axe-core audits them in each mode, against WCAG 2.2 A and AA, and the suite checks
  the roles of the alerts, their dressing without a class, and a busy button keeping its focus.

### Changed

- **Break.** The words of `Dialog`, `Sheet`, `Breadcrumb`, `SkipLink`, `ThemeSwitcher`, `CopyButton`, `Spinner`,
  `AutosaveStatus`, `Tag`, `NumberInput`, `FileInput`, `ColorPicker`, `DatePicker` and `Rating` come from the
  `phil_ux_kit` catalogs, in English and in French, through `|trans`, so that a page in French no longer reads `Close` or
  `Previous month`: their props, `closeLabel`, `label`, `starLabel` and the others, are `null` by default. The English
  words are unchanged. The note of `Rating` is written in the language of the page (`3,5 sur 5`), and the names of the
  ends of a range of `DatePicker` in that of its dates, `locale`; its controller holds no English text any more. These
  recipes require `symfony/translation`, the bundle registered, without which the key of the message is written, and
  `symfony/ux-twig-component` `^3.9`; those with a controller, `symfony/stimulus-bundle` `^3.9`.
- **Break.** The words of `Pagination` come from the `phil_ux_kit` catalogs, in English and in French, through `|trans`:
  `label` and `text` are `null` by default, and the recipe requires `symfony/translation` and the bundle. In English,
  the links read `Previous page` and `Next page` rather than `Go to previous page` and `Go to next page`.
  `Pagination:Previous` and `Pagination:Next` without an `href`, or with a null or empty one, write `role="link"` and
  `aria-disabled="true"`: the end of the list keeps its place, out of the focus. The recipe requires
  `symfony/ux-twig-component` `^3.9`, and its `component.json` describes it.
- **Break.** `Select` is the `select` element of the browser, customizable where `phil/ux-css` turns on
  `appearance: base-select`: the list made of a popover, its hidden `select` and the controller `select` are gone, and
  so are the parts `Select:Trigger`, `Select:Value`, `Select:Content`, `Select:Group`, `Select:Label`, `Select:Item`
  and `Select:Separator` and the props `id`, `name`, `value`, `disabled`, `required` and `open`, now attributes of the
  `select`. Its options are `Select:Option`, chosen by `selected`, and `Select:OptGroup`; `size="sm"` writes
  `data-size="sm"` and no class. Inside a `Field` with `for`, it takes the field's identifier and links. The recipe
  requires `symfony/ux-twig-component` `^3.9` alone, and its `component.json` describes it.
- **Break.** `Accordion` keeps one item open through the `name` its `details` share, the browser's exclusive
  accordion, with no script (DA-09): the controller `accordion` is gone, with the arrows, Home and End it added between
  the summaries; Tab moves between them, Enter and Space open them. The `orientation` prop, which only steered those
  keys, is gone too. The accordion and its parts write no class nor Stimulus attribute any more, dressed by their
  `data-slot` in `phil/ux-css`; `data-disabled` is gone, the disabled item stays `inert`. The recipe requires
  `symfony/ux-twig-component` `^3.9` alone, and its `component.json` describes it.
- **Break.** `Button` takes the shared vocabulary of colours in `variant`: `primary` (the default), `secondary`,
  `success`, `warning`, `danger` and `neutral`. `destructive` becomes `danger` and `default` becomes `primary`, without
  an alias: an unknown value fails the rendering where Twig is strict. `outline`, `ghost` and `link` stay in `variant`
  until they become props of their own. The primary button writes no class, dressed by its element; a link keeps
  `isButton`. `data-variant` and `data-size` are gone. `loading` writes `aria-busy="true"` alone, without `isLoading`,
  and the button stays enabled. `AlertDialog:Action` is `primary` by default.
- **Break.** `Alert` takes the shared vocabulary of colours in `variant`: `neutral` (the default), `primary`,
  `secondary`, `success`, `warning` and `danger`; `destructive` becomes `danger` and `default` becomes `neutral`,
  without an alias. It takes no role of its own any more: a notice rendered with the page is read in its flow, the page giving
  `role="status"` to one written later and `role="alert"` only to an urgent one. The alert and its parts are dressed by
  their `data-slot`, without `isAlert`, `isAlertTitle`, `isAlertDescription` or `isAlertAction`; `data-variant` is gone.
- The manifests of `Button`, `Alert` and `Time` require `symfony/ux-twig-component`, and `Time`
  `symfony/stimulus-bundle`, at `^3.9`.
- The test of the page of the browser tests accepts a part dressed by its element, a button, or by its `data-slot`.
- The development requirements take `phil/structured-data` 0.2, the minor version published on 2026-12-18, and no
  earlier one.

### Removed

- **Break.** The `NativeSelect` recipe, merged into `Select`: `NativeSelect`, `NativeSelect:Option` and
  `NativeSelect:OptGroup` become `Select`, `Select:Option` and `Select:OptGroup`, and their `data-slot` `select`,
  `select-option` and `select-optgroup`.
- The companion kit `phil/ux-kit-shadcn`, abandoned: the kit no longer promises the props and controllers of the Shadcn
  kit, only its names; the PHIL bundles draw with this kit alone.

### Fixed

- `LoginForm` no longer takes the focus by default: it stays at the start of the page, where the skip link is the first
  stop of the keyboard (WCAG 2.4.1); `:autofocus="true"` puts it in the form, on a page that is only the form. The
  browser test of `SkipLink` failed at the first Tab, the focus already on the password of the form of the page.
- `BrowserTestCase::open()` empties the session storage of the page before the next one: what a page counts, as the
  celebrations of the session, no longer carries over from one test to the next. The test of the effects drawn since
  the wave plays each in full: from the fourth of a session, a few reactions or hands could come into view for less
  than a reading of the canvas takes, or not at all, and it timed out one run in three.
- `phil:ux-kit:migrate-images` shows an element with its accents whole: in a process that had set a UTF-8 locale on
  macOS, the second byte of `à` was read as a space, and the line printed was not valid UTF-8.
- A festivity whose timezone differs from the clock's starts at its midnight around a change of time, when the clock
  runs in a timezone that has one: it was an hour off.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.
- The origin of a `srcset` and `phil:ux-kit:migrate-images` cut at the spaces of HTML alone, named, whatever the
  locale: in a process that had set a UTF-8 locale on macOS, `\s` read the second byte of `à` as a space, so that
  `/à//tracker.example.com/a.jpg` held an address of another host and was refused, and an unquoted value holding `à` was
  cut and its image left without a proposal. The no-break space is no space of HTML either.

## 0.9.1-alpha - 2026-12-18

### Added

- The `for` of `Field` ties the field of a `NumberInput`, a `ColorPicker`, a `FileInput` or a `DatePicker`, both fields
  of a range alike, and the trigger of a `Select`: each takes the identifier, unless its `id` is given, and the
  field's `aria-describedby` and `aria-invalid`. A `RadioGroup` takes `aria-describedby` and `aria-invalid`, and each of
  its radio buttons without an `id` takes `<for>-<value>`, the first one's being the key of an `ErrorSummary`.
- The page of the browser tests shows an `ErrorSummary` over a field of each control `for` ties, which axe-core audits
  in each mode; its links focus the first radio button of a group and the trigger of a select.

### Changed

- The package is now called `phil/ux-kit-bundle`, as its class `PhilUxKitBundle` and its type `symfony-bundle` say: its
  namespace is `Phil\UxKitBundle\`, and the kit installs with
  `--kit=github.com/parler-haut-interagir-librement/ux-kit-bundle`. The recipes, the `phil_ux_kit` configuration and the
  `phil:ux-kit:migrate-images` command keep their names. `phil/ux-kit` is no longer released; there is no alias.
- `ErrorSummary` carries the `isErrorSummary` class of phil-ux, its title `isErrorSummaryTitle`, instead of
  `isAlert isDanger` and `isAlertTitle`: the summary keeps the tone of danger and shows its focus ring once a script
  focuses it, even after a click.
- The `id` of `DatePicker` and of `Select` is optional: the `for` of a `Field` around it, else `date-picker` and
  `select`.
- The archive keeps `tests/`, which the autoload-dev of `composer.json` names, as `phil-dev check-packages` requires; the
  README shows the OpenSSF Scorecard badge.
- `AutosaveStatus` targets the controller `phil--forms-autosave-bundle--autosave` of `phil/forms-autosave-bundle`,
  the new name of `phil/forms-autosave`.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.
- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Fixed

- `manifest.json` requires `phil/ux-css:^0.6.3@dev`, the version that brings `isErrorSummary`: `^0.5@dev` held the
  kit to the 0.5 versions of phil-ux, without the classes of the recipes added since, such as `isSeasonalDecor`.
- `Video` writes the `??` that finds its default track in parentheses: Twig 3.15 deprecates a `??` next to another
  operator without them, whose precedence changes in Twig 4. A test parses every template of the recipes and fails on
  any deprecation of Twig.

### Security

- Requires `symfony/http-foundation` and `symfony/http-kernel` 8.2.2: the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`.

## 0.9.0-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-image`, `symfony/ux-twig-component`), for its hardening of the requests the
  components answer; earlier versions are no longer accepted.

### Added

- The `SkipLink` recipe: a link past the blocks repeated on every page, to `#main` by default, first in the body and
  hidden until the keyboard reaches it, with the `isSkipLink` class of phil-ux (WCAG 2.4.1).
- Each slide of a `Carousel` is named by its position, "2 of 5" (WAI-ARIA Authoring Practices, carousel):
  `slideLabel` on `Carousel` holds the template, `{index}` and `{count}` replaced; a `Carousel:Item` with `index` and
  `count` is named by the template, the others by the `carousel` controller once connected; `label` on the item, or an
  `aria-label` written by the application, wins.

## 0.8.0-alpha - 2026-12-08

### Added

- `Field` ties its parts to its control with `for`: `Field:Label` points at it, `Field:Description` and `Field:Error`
  take the identifiers `<for>-description` and `<for>-error`, and an `Input`, a `Textarea`, a `NativeSelect`, a
  `Checkbox` or a `Switch` inside takes the identifier, `aria-describedby` naming the description when `described` is
  set and the error while `invalid`, and `aria-invalid` (WCAG 1.3.1, 3.3.1). What the application writes wins.
- The `ErrorSummary` recipe: the errors of a form gathered above it, each a link to its control, focused once shown;
  its `error-summary` controller focuses the control of a link and scrolls the legend of its set, or else its label,
  into view.
- `ux_image_props(src, options)` in Twig: the `src`, `srcset`, `sizes`, `sources`, `width`, `height`, `layout` and `fit`
  of the `Image`, `Picture` and `Hero` recipes from the engine of `symfony/ux-image` 3.8, experimental: its provider,
  its presets, its quality, its formats and its widths, a source of each type for a `Picture`, a pinned `format` for an
  `Image`, and `priority` for the main image of a page, loaded at once and preloaded. The recipes keep their markup made
  of classes, without the `style` attribute that Symfony's components write and a strict `Content-Security-Policy`
  drops. The width and the height are required, given or set by a preset; the function says when Symfony UX Image is
  missing. `UxImageProps` gives the same props in PHP.

### Changed

- The development requirements include `symfony/ux-image` 3.8, which is suggested.
- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.
- `seasonal_decor()` without a moment reads the `clock` service, no longer the system's time: `Festivities` takes a
  PSR-20 clock last, optional, Symfony's `Clock::get()` without one. `psr/clock` and `symfony/clock` are required.

### Fixed

- An all-day `Timeline:Item` writes the day of its date in the timezone of that date, not converted to the timezone
  of Twig: `2026-03-01` stayed the 1st of March in `datetime` and in its text, where a Twig timezone east of the one
  of PHP showed the 28th of February.

## 0.7.1-alpha - 2026-11-26

### Added

- The recipe `SeasonalDecor`: a decor for the holidays, drawn over the page for a few seconds on a canvas, then gone,
  a still picture where motion is reduced: `snow`, `hearts`, `clovers`, `eggs`, `bats`, `leaves`, `petals`, `lanterns`,
  `maple-leaves` and `fleurs-de-lis`; and `poppy`, a poppy fixed in a corner, never animated, for a day of remembrance.
  Decorative and hidden from screen readers; a button closes it, remembered for the holiday in the local storage; with
  `eggs`, eggs hide in the elements marked `data-egg-nest` for a hunt played by mouse or keyboard, counted in a polite
  live region and remembered from page to page, the last one celebrated; the keys of `code`, the Konami code by default,
  play the `Celebration` of the page. Nothing but a sober decor where the person chose `data-celebrations="none"`.
- `seasonal_decor()` in Twig, and `Festivities` in PHP: the holiday of a day, from the rules of phil/almanac in
  `phil_ux_kit.seasonal.holidays`, a sober holiday first, then the first of the list, its decor and an id for its year;
  the seasonal decor is off until `phil_ux_kit.seasonal.enabled` turns it on. Nine holidays by default: winter holidays,
  Lunar New Year, Valentine's Day, St. Patrick's Day, spring, Easter, autumn, Halloween and Remembrance Day.
- The recipe `Podium`: the first three of a ranking on their steps, in their order for screen readers and side by side
  on the screen, rising one after the other, the winner last, when the podium comes into view or by its action; then
  its message is said and, with `effect`, the `Celebration` of the page plays. Standing from the start where motion is
  reduced.
- The recipe `ScratchCard`: a prize decided by the server under a cover painted on a canvas and scratched away by a
  mouse, a finger or a pen, or revealed at once by its button, by the keyboard; hidden from screen readers and the
  keyboard while covered, then said in a polite live region and given the focus, and, with `effect`, celebrated.
- In the README of `Celebration`, the examples a demo renders: a gallery, one button for each of the effects,
  nothing playing until one is pressed; the button and the words in turn as live examples too.
- Eight effects of `Celebration`: `wave`, the children of `focus`, or of `main`, lifted one after the other by the Web
  Animations API, nothing drawn; `rocket`, taking off from under `focus` with a trail of sparks; `rainbow`, drawn from
  one edge to the other; `drum-roll`, its sticks striking before sparks on `focus`, its message said when the roll ends;
  `applause`, hands clapping; `reactions`, the reaction of the prop `reaction`, of a param or of an event raining;
  `shapes`, confetti in the images of the prop `shapes`; and `mascot`, the image of the prop `mascot`, or a little
  figure, hopping across the screen. The images load once, into bitmaps the worker paints, and `autoplay` waits for them.
- Sounds for `Celebration`, made by the Web Audio API without a file: with `sounds`, a button turns them on and off,
  `aria-pressed`, kept in the local storage; silent until then, never before a gesture on the page, and none where the
  person chose `data-celebrations="none"`. A chime, or pops, a roll and a cymbal, claps or a whoosh by effect.
- `vibrate` on `Celebration`: a short vibration, 600 milliseconds at most, where `navigator.vibrate()` exists and
  something is drawn.
- `celebrate()` and `CelebrationStream::render()` take a `reaction`, written as an attribute of the stream.

### Changed

- The `effect` of `Celebration` names its nineteen values in its type, `'confetti'|'fireworks'|…|'mascot'`, so that a
  demo or a playground offers each of them.

## 0.7.0-alpha - 2026-11-25

### Added

- On `Celebration`: the choice of each person, `data-celebrations` on the root or an ancestor, `all` by default,
  `discreet`, 30 % of the pieces for 60 % of the run, or `none`, the message alone, on top of reduced motion; its README
  shows the choice of phil/settings-bundle that writes it. The celebrations of a session of the tab tire: the first
  three in full, the next three with half their pieces, the others discreet, counted in the session storage or by the
  page. A device of four cores or fewer, of two gigabytes or less, or saving data draws fewer pieces.
- On `Celebration`: `messages`, words said in turn when there is no `message`, one at random each time, never the same
  twice in a row; `celebration_messages()` gives eight in the language of the request, English or French.
- On `Celebration`: the colours of the theme read again when the colour scheme or an attribute of the root changes
  while it plays; the canvas handed to a worker as an `OffscreenCanvas` and painted off the main thread where the
  browser allows it, `celebration_worker.js` beside the controller, on the page otherwise.
- `celebrate()` in Twig, and `CelebrationStream` in PHP: a `<turbo-stream action="celebrate">` that plays the
  `Celebration` of the page with a message, an effect and a focus, in a Turbo Stream response, on a Mercure topic or in
  the page, so that a bundle celebrates without JavaScript; the controller renders it with Turbo, and plays the streams
  already in the page without it.
- On `Celebration`: nine effects, `lasers`, thin beams rising from the bottom in waves half a second apart, each fading
  in and swinging at half a turn a second at most, never a fill of the screen, under the three flashes of WCAG 2.3.1;
  `balloons` and `bubbles`, which a click bursts; `shooting-stars`; `streamers`; `coins`, which bounce; `aurora`, a calm
  veil; `spotlight`, the page dimmed around what `focus` names; and `trophy`, which comes down where `focus` names.

### Changed

- The page of recipes of the browser suites, `RecipesPage`, copies every module beside the controllers, so that a
  controller imports its own.
- The development requirements take `twig/html-extra` 3.31.1 or later, which fixes the advisories of its sandbox
  published on 2026-11-24.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.6.0-alpha - 2026-11-24

### Added

- On `DatePicker`: `range`, two date fields of the browser, the start and the end, each under its label, `startLabel`
  and `endLabel`, the end named by `endName` and given by `endValue`, which work alone without JavaScript, the `min` of
  the end kept at the start by the template and by the controller; the button opens two months side by side, stacked
  where the screen is narrow, the first day chosen being the start and the second the end, swapped when the end comes
  first, the range previewed under the pointer and the focus, each of its days `aria-selected`, its first and last day
  named with `rangeStartLabel` and `rangeEndLabel` and the start announced by a live region; the keyboard of the date
  picker of WAI-ARIA goes from one month to the other, mirrored right to left. Styled by `hasRange`,
  `isDatePickerPart`, `isDatePickerMonths` and `isDatePickerCalendar` of phil-ux 0.6.
- The recipe `ThemeSwitcher`: the choice of the colour scheme, light, dark or the system's, three `isToggle` radio
  buttons in an `isThemeSwitcher` group named by its legend, hidden until the controller `theme-switcher` runs; the
  choice kept in the `localStorage` of the browser under `storageKey`, written on the root as `data-theme`, taken away
  for the system's, followed from another tab, announced by `theme-switcher:change`. `ThemeSwitcher:Script`, in the
  head, writes the stored scheme before the first paint, so that the page never flashes in the other one; its text
  never changes, allowed by its hash or by the nonce of the request.
- The recipe `StickyHeader`: a `header` of class `isStickyHeader` at the top of the screen, the controller
  `sticky-header` keeping `--phil-sticky-header-size` on the root at its height, which the scroll padding reads, so
  that anchors and the focus stop below it. With `hideOnScroll`, it slides away while the reader scrolls down and comes
  back when they scroll up; hidden, it is `inert` and marked `data-hidden`, its links out of reach. It never slides
  away where motion is reduced nor while it holds the focus.
- The recipe `Timeline`: an `ol` of class `isTimeline` and its `Timeline:Item` entries, each a `time` and its content,
  the date by day or by moment, in the format given or as a label.
- The recipe `FloatingLabel`: an input, or a text of several lines, whose `label` sits inside the empty control and
  moves above it once the control holds a value or has the focus, without motion where motion is reduced.

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- The browser suite audits with axe-core 4.14.1, which no longer reports `target-size` where a target is spaced
  enough.
- Requires the latest minor of each dependency (`twig/twig` 3.31), and of each development requirement
  (`symfony/ux-twig-component` 3.8, `liip/imagine-bundle` 2.19, `twig/extra-bundle` 3.31, `twig/html-extra` 3.31).

## 0.5.0-alpha - 2026-11-12

### Added

- On `Image` and `Picture`: `captionPosition`, `below` by default, or `overlay`, which lays the caption, its credit, its
  license and its creation over the foot of the image on a veil dark enough for light text whatever the picture, the
  figure of class `hasOverlayCaption`, as wide as its image, a description staying under both; `Image:Figure` takes it.
- On `Image` and `Picture`: `frame`, a frame drawn from the tokens of phil-ux, words separated by spaces, `rounded`
  (`hasRounded`), `framed` (`hasFramed`) and `raised` (`hasRaised`), or `token` (`hasToken`), the picture covering a
  square box cropped to a disc inside a ring, for a pawn or an avatar; an unknown word is left out.
- On `Image` and `Picture`: `pixelated`, pixel art enlarged without blurring its pixels (`hasPixelated`).
- On `Image` and `Picture`: `transition`, the name of the image in a view transition, written in `data-transition`
  with the class `hasTransition`, which phil-ux reads into `view-transition-name` through a typed `attr()`, never a
  `style` attribute; a name that is no CSS identifier, or a keyword of `view-transition-name`, is left out. The image
  README shows its use with Turbo 8 and with cross-document view transitions, and its limit: a name stands once in a
  page.
- On `Image` and `Picture`: `structured`, which describes the image as a schema.org `ImageObject` through
  `image_json_ld()` and `phil/structured-data`, suggested: its absolute address, made by Symfony's `UrlHelper` and read
  by `phil/url`, its width and height, caption, credit as `creditText`, license address and creation as
  `digitalSourceType`; added to the graph of the page when a `NodeCollector` gathers one, written otherwise in a JSON-LD
  script of its own before the image, without a nonce.
- On `Gallery`: `layout="carousel"`, its figures in one row that scrolls and snaps without a script, the list of class
  `hasLayoutCarousel` reached by the keyboard through `tabindex="0"`; where the browser draws them, a marker per figure
  by `::scroll-marker`, named by the `data-marker` of its `li`, the text alternative of its image or its rank, and a
  button on each side by `::scroll-button()`, named by `previousLabel` and `nextLabel` through the `data-previous` and
  `data-next` of the list; `captionPosition`, carried to each `Picture`.
- `Gallery` carries `frame` and `pixelated` to every image, and each image its own `transition`; `Lightbox` carries
  `frame` and `transition` to its thumbnail and `pixelated` to both its images; `Hotspots` carries `frame`, never a
  token, and `pixelated`.
- The recipe `Hotspots`: an image of the `image` recipe with points of interest, a list of links named by `label` over
  it, each point placed by the classes `hasHotspotX0` to `hasHotspotX100` and `hasHotspotY0` to `hasHotspotY100`, to
  the nearest five per cent, and by its `data-x` and `data-y`, read exactly by a typed `attr()` where the browser does,
  never by an inline style; a point without words, without an address, with a refused address or without a place left
  out; the caption, credit and license in a figure.
- The recipe `Hero`: an image across the whole box that stays a real image, a `Picture` laid out `full-width` and
  covering, `priority` by default, so loaded at once, fetched first and preloaded through WebLink; `size` (`screen`,
  `large`, `auto`) and `align` (`start`, `center`, `end`); its content over the image on a veil.
- The recipe `Video`: a `video` with the controls of the browser, `preload="none"` by default or `metadata`, never an
  autoplay, its poster checked as an image, its sources and WebVTT tracks (`captions` by default, `subtitles`,
  `descriptions`, `chapters`) checked by `image_origin()`, a `data:` source or track refused, a link to the first source
  for a browser that plays no video; `transcript` and `transcriptLabel`, a disclosure the video is described by; the
  caption, credit, license and creation in a figure.
- The recipe `Figure`: several images in a grid of class `isFigureGroup`, as many columns as the container allows or
  `columns` (`2`, `3`, `4`), under one caption, credit, license and creation.
- `image_filters()`, when LiipImagine is installed: the `src`, `srcset`, `sources`, `width` and `height` of a `Picture`
  from the filter sets applied to one image, each set a candidate of the width its last resizing filter gives, or of
  the one the template gives; the sets of AVIF and WebP make the sources, the others the fallback, whose widest set
  gives `src`, and the size of the image when it crops exactly. `liip/imagine-bundle` is suggested; `ImageFiltersPass`
  leaves the bridge out when the bundle is not registered.
- `picture_props()` and the interface `Phil\UxKit\Application\Contract\PicturePropsProvider`, which autoconfiguration
  tags `phil_ux_kit.picture_props`: the props of a `Picture` for an object of the application, from the first provider
  that supports it, kept to those that describe the image, a map of options handed to it.
- The recipe `Celebration`: a message said in a polite live region, and confetti or fireworks (`effect`) drawn over the
  page on a canvas by its new Stimulus controller `celebration`, without a library, in the colours of the tokens of
  phil-ux resolved through the CSSOM, so those of the theme; it plays as soon as the page shows it with `autoplay`, on
  the DOM event `celebrate` dispatched anywhere on the page, its `detail` giving the `message` and the `effect` of this
  time, and by the action `celebration#play`, whose params do the same; a block `content` holds what plays it. Where
  motion is reduced, by the system or by `data-motion="reduce"`, only the message shows. No sound; the canvas, cloned
  from a `template`, hidden from screen readers and set over the page through the CSSOM without taking a click, safe
  under a strict Content Security Policy; `duration` kept between 600 and 4000 milliseconds, held while the tab is
  hidden; one animation at a time; fireworks burst twice a second at most; the canvas and its bitmap removed at the end
  or when the element leaves the page; the events `celebration:start` and `celebration:end`.
- `phil:ux-kit:migrate-images`, with the Console component: the `Image` and `Picture` recipes proposed in place of the
  `img` and `picture` elements of the Twig templates of a project, or what stands in the way of each; `--write`
  rewrites the proposals only. `Phil\UxKit\Application\ImageMigration` and `ImageMigrationFinding`.
- `doc/images.md`: choosing `layout` and `sizes`, case by case, and the checklist of the largest contentful paint; in
  French in `doc/fr/images.md`. The image README says how the image behaves under a strict policy and on paper; the
  celebration README, under a strict policy.
- `RecipesPage` copies the files of the `media` directory of the resources under `media/` of the web root: the browser
  suite plays a two-second WebM clip with its WebVTT captions.
- `RecipesPage` writes each mode under a strict Content Security Policy too, `strict.html`, `strict-dark.html` and
  `strict-rtl.html`: `default-src 'self'`, no `'unsafe-inline'` for scripts or styles, the inline scripts the page
  runs allowed by a nonce of its own, `img-src 'self' data:`, in a `meta` element first in the head, with a watcher,
  `strict.js`, that lists in `window.violations` what the browser refuses; the template reads `strict`; the `page.css`
  of the resources, when there is one, is copied beside the page. `RecipesPage::POLICY` is the policy.
- `BrowserTestCase::strictModes()`, the modes under the strict policy, on which `open()` and the end of a test fail on
  anything the browser refused; `isStrict()`; `isRightToLeft()` knows `strict-rtl.html`.
- The browser suite audits with axe-core, in clear, in dark and right to left, the caption over its image, the gallery
  laid out as a carousel, the image with its points, the hero, the video, the figure of several images, the frames and
  the celebration; it checks the caption on the foot of its image, the row of the carousel scrolled at the arrows, each
  point at its place and under the image on a phone, the hero covered by its image, the video fetching nothing before it
  is played and playing its file, the figure in its columns, the frames, the token, the pixel art and a view transition
  moving an image under its name, the images on paper, the medium emulated, and the images right to left: a caption, a
  gallery and a carousel starting on the right, the button at the start of a carousel pointing to the right, the close
  button of a lightbox in the top left corner; and the celebration: the message said, the canvas shown then removed,
  nothing drawn under reduced motion, the event `celebrate` and the button of the demonstration.
- The browser suite runs every test of the images and of the celebration under the strict policy too, finds nothing
  refused on any strict page and sees a `style` attribute written afterwards refused.
- Visual tests: each layout of the images, an image `fixed`, `constrained`, `full-width` and cropped to a ratio, a
  gallery in a grid and a figure of three columns, compared in the browser suite with a reference screenshot kept in
  `tests/Browser/screenshots/`, a few hundred bytes each. `Phil\UxKit\Test\Screenshots` compares, on GD, a screenshot
  shrunk to a scale of its CSS width with its reference, pixel by pixel within a threshold, the share of changed pixels
  within a tolerance; `BrowserTestCase::assertLooksLike()` and `screenshots()`, the directory of a suite's references, a
  missing one written and the test marked incomplete, all of them written again with `PHIL_UX_UPDATE_SCREENSHOTS=1`.
- `tests/Benchmark/GalleryBench.php`: the rendering of a gallery of 100 images with PHPBench, in a grid, with lightboxes,
  deferred and with the sources of `Picture`.
- `ext-gd`, for the screenshots, and `symfony/console`, for the command, as development requirements, and suggested;
  `symfony/yaml` as a development requirement, for the routes the functional tests of LiipImagine load when the package
  is installed on its own.

### Changed

- `AspectRatio` writes no `style` attribute: a common ratio is a class, `hasRatio16x9` and the others, any other its
  width and height in `data-ratio-width` and `data-ratio-height`, which phil-ux reads through a typed `attr()`.
- `Badge` writes its `color` in `data-color`, never in a `style` attribute.
- Both hold under a strict Content Security Policy, and stand on the strict pages of the browser suite, which measures
  the ratio and reads the colour.
- The page of the browser suite has no `style` attribute left, its own rules in `tests/Browser/resources/page.css`.
- The image recipe requires `phil/ux-kit:^0.5@dev`; `manifest.json` requires `phil/ux-css:^0.5@dev`; the branch alias of
  `dev-main` is `0.5.x-dev`.

### Fixed

- The dates of 0.3.0-alpha and 0.4.0-alpha, both released on 2026-11-11.

## 0.4.0-alpha - 2026-11-11

### Added

- On `Image` and `Picture`: `deferred`, `fetchpriority="low"` for an image far below the fold, `priority` winning over
  it; `placeholder`, the colour of the box while the image loads, a quiet tone of the tokens (`neutral`, `brand`,
  `red`, `green`, `amber`, `blue`, `violet`) or `custom`, written as the classes `hasPlaceholderBlue` and the others,
  never as a style; `preview`, a tiny raster image inline in base 64, handed with the class `hasPreview` to the new
  Stimulus controller `image-preview` of the recipe, which paints it blurred, in an inline SVG at the ratio of the
  image, behind the image through the CSSOM until it has loaded or failed, safe under a strict Content Security
  Policy; `description` and `descriptionLabel`, a long description in a `details` of class `isDescription` after the
  image and before its caption, the image described by its text through `aria-describedby`, beside a description of
  the page, under the identifier of the image followed by `-description` or one of its own.
- On `Picture` and `Logo`: `forced`, the variant drawn for forced colours, offered first where `forced-colors` is
  active, as a URL, a map of densities or sources of their own types on `Picture`; never preloaded.
- On `Gallery`: `deferred`, its figures off screen skipped with `content-visibility: auto` through the class
  `isDeferred`, each `li` carrying the `data-width` and `data-height` of its crop or of its image, and its images
  fetched last; `placeholder` for every image; `preview`, `description` and `id` per image; `descriptionLabel`.
- On `Lightbox`: `deferred`, `placeholder` and `preview` for the thumbnail; `description` and `descriptionLabel`, the
  description after the thumbnail, outside its button, which it describes.
- On `Logo`: `priority`, `layout`, `aspect`, `fit` and `position`, carried to its `Picture`. On `ComingSoon`:
  `logoWidth`, `logoHeight`, `logoPriority`, `logoLayout`, `logoAspect`, `logoFit` and `logoPosition`, carried to its
  `Logo`, and `illustrationLoading`, carried to its `Illustration`, so that the page can preload its logo and load its
  illustration at once; by default, the page is unchanged.
- `image_check()`, called by `Image`: while `phil_ux_kit.image.check` is on, by default with the debug of the kernel,
  `ImageTextCheck` finds a text alternative that is the name of the file (read by `phil/url`, `@2x`, `@480w` and the
  digest of AssetMapper set aside), a word that only says it is an image or a text that starts by saying so, in English
  and in French, and a missing width or height, and each is logged as a warning on the `phil_ux_kit` channel; the page
  is unchanged.
- The browser suite audits with axe-core the picture with its variant for forced colours, its placeholder and its
  description, the image with its preview and the deferred gallery with a lightbox open; it checks the ratio of the
  figures a deferred gallery skips and its focus ring, the preview painted until its image arrives, and the variant
  shown where colours are forced.

### Changed

- The image recipe copies the `image-preview` controller and requires `symfony/stimulus-bundle` and
  `phil/ux-kit:^0.4@dev`; `Image:Figure` makes a figure for a description alone, and writes its `figcaption` only with
  a caption, a credit, a license or a creation.
- `composer.json` requires `psr/log`, for the warnings of `image_check()`; `manifest.json` requires
  `phil/ux-css:^0.4@dev`; the branch alias of `dev-main` is `0.4.x-dev`.

## 0.3.0-alpha - 2026-11-11

### Added

- `PhilUxKitBundle`, the package being a Symfony bundle: the Twig functions the image recipes call, configured under
  `phil_ux_kit.image` (`hosts`, `allow_localhost`). `image_origin()` says where the image at an address, or every
  candidate of a `srcset`, comes from: `local` for a relative path, a `data:image/` one or the page's own origin,
  `external` for a host of the list or under one, read by `phil/url`, `refused` for any other host, credentials, an IP
  address, `localhost` unless allowed, or any other scheme. `image_sources()` gives the `src`, `srcset`, `sources`,
  `width` and `height` of a `Picture` from the files of one image among the assets of AssetMapper (`logo.avif`,
  `logo@2x.avif`, `logo.webp`, `logo.png`…), with the options `densities`, `widths`, `formats` and `fallbacks`.
- On `Image` and `Picture`: `preload`, the main image preloaded through `preload()` of Symfony WebLink with its
  `imagesrcset`, `imagesizes`, `fetchpriority`, `crossorigin` and `referrerpolicy`, by default with `priority`; a
  `Picture` preloads its first source with its `type`, and nothing with a media query. `credit`, `license` with
  `licenseHref` (`rel="license"`), `creation`, a code of the IPTC Digital Source Type vocabulary or an enum whose value
  is one, and `creationLabel`, written under the caption in `small` elements of classes `isCredit`, `isLicense` and
  `isCreation`, through the new `Image:Figure` component.
- On `Picture` and `Logo`: `dark`, offered where `prefers-color-scheme` is dark, and `still`, the still image of an
  animated one, offered where `prefers-reduced-motion` is reduce, each a URL, a map of densities, or sources of their
  own types on `Picture`, written before the other sources.
- The recipe `Gallery`: a list named by `label` in a `div` of class `isGallery`, its figures in a grid that follows its
  container, `aspect`, `fit` and `sizes` for every image, each opened in a `Lightbox` with `lightbox`.
- The recipe `Lightbox`: a thumbnail in a button that opens a native modal `dialog` by `command="show-modal"` and
  `commandfor`, closed by Escape, its button and `closedby="any"`, its Stimulus controller `lightbox` standing in
  where the browser runs neither; the full image shown whole, the caption under both, the labels as props.
- The browser suite audits the images with axe-core 4.14.0, against the rules of WCAG 2.2 A and AA, in clear, in dark
  and right to left; it opens a lightbox, lays out a gallery and follows the colour scheme and the motion of the
  system.

### Changed

- The image recipe refuses an image of another host unless `phil_ux_kit.image.hosts` lists it, and fetches one of a
  listed host with `referrerpolicy="no-referrer"`; it requires `phil/ux-kit` and `symfony/web-link`. `priority` now
  also preloads the image.
- `manifest.json` requires `phil/ux-css:^0.3@dev`; `composer.json` declares the package a `symfony-bundle`, requires
  `phil/url` and the Symfony components of the bundle, and autoloads `Phil\UxKit\` from `src/`; the branch alias of
  `dev-main` is `0.3.x-dev`.

## 0.2.0-alpha - 2026-11-11

### Added

- The recipe `image`, under the prop names of Symfony UX Image, without a service, JavaScript or inline style: `Image`,
  one `img` of class `isImage`, and `Picture`, its `sources` (`{type, srcset, sizes, media}`, AVIF first) before that
  `img`; `src`, `alt`, `width` and `height` required, an empty `alt` making the image decorative, its `title` and
  `aria-*` attributes then left out; `srcset` as HTML writes it or a map of densities, or of widths with `sizes`;
  `sizes` after `auto,` while the image loads lazily; `loading="lazy"` and `decoding="async"` by default, `priority`
  giving `loading="eager"` and `fetchpriority="high"`; `caption`, a `figure` with its escaped `figcaption`, shown under
  a decorative image too; of the other attributes, only `id`, `class`, `title`, `crossorigin`, `referrerpolicy`,
  `itemprop`, `draggable`, `data-*` and `aria-*`, written with `html_attr()` of `twig/html-extra`, which the recipe
  requires with `twig/extra-bundle`; a `javascript:`, `vbscript:` or `data:` URL other than `data:image/` refused, a
  refused `src` rendering nothing, a refused `srcset` or source left out whole.
- On `Image` and `Picture`: `layout`, `fixed`, `constrained` or `full-width`, which computes `sizes` from `width` when
  none is given (`(min-width: <width>px) <width>px, 100vw` constrained, `100vw` full width; a fixed layout reads its
  maps as densities) and writes `hasLayoutFixed` or `hasLayoutFullWidth`; `aspect` (`16/9`, `4/3`, `3/2`, `1/1`, `21/9`,
  `3/4`, `2/3`, `9/16`, or `custom`, read from `--phil-image-ratio`), `fit` (`cover` by default with a ratio, or
  `contain`) and `position` (`center`, `top`, `bottom`, `left`, `right`), written as classes of phil-ux, never as an
  inline style.
- Art direction on `Picture`: the sources with a `media` query come first, in the order of their first query, each group
  AVIF, then WebP, then the other types, then the sources without a query; each source takes the `width` and `height` of
  its crop; a query holding `<`, `>`, `{`, `}` or `;` leaves its source out, a size that is not a positive integer is
  left out.

### Changed

- `Logo` renders through the `Picture` of the `image` recipe, on which it now depends: its `img` carries `isImage`, a
  refused URL is left out as in `Picture`; `webp` also takes a map of densities, and the new `avif` and `srcset` props
  add an AVIF source offered first and the densities of the fallback, `{theme}` and `{locale}` replaced in each.
- `manifest.json` requires `phil/ux-css:^0.2@dev`; the branch alias of `dev-main` is `0.2.x-dev`.

## 0.1.1-alpha - 2026-11-11

Published by mistake with the content of 0.1.0-alpha; use 0.2.0-alpha.

## 0.1.0-alpha - 2026-11-11

### Added

- `manifest.json` and `icon.svg`: the kit for the Symfony UX Toolkit, depending on `phil/ux-css` (Composer) and
  `@phil/ux-css` (npm, importmap) and on Symfony UX Twig Component.
- The recipe `Logo`: an image with an optional WebP source, `{theme}` and `{locale}` replaced in its sources, linked
  when it has an `href`; `alt` required.
- The recipe `AnimatedHeadline` and its Stimulus controller `animated-headline`: the words of a headline revealed
  through a clip that closes to a caret and opens on the next one; one word revealed once, then still; several played
  through once back to the first, the run fitted within five seconds by `timing()` and `BUDGET` (WCAG 2.2.2); with
  `loop`, cycled, with a pause/play `<button>` whose labels `pauseLabel` and `playLabel` are props, the heading named
  by its hidden copy through `aria-labelledby`; held fully open while hovered, focused, paused or in a hidden
  document; each move ended on `transitionend` or after its duration; still under `prefers-reduced-motion` and
  without JavaScript; read whole by screen readers from a visually hidden copy, the animated words hidden and
  `aria-live="off"`.
- The recipe `Illustration`: a figure with a WebP source and its fallback, one picture chosen among candidates on the
  server, at random or by a seed; caption, sizes, loading.
- The recipe `AutosaveStatus`: the live region and the notice of a form's draft, for the autosave controller of
  `phil/forms-autosave`, its targets and actions; the labels of its buttons as props.
- The recipes `ReactionButton` and `ReactionPicker`, for `phil/reactions-bundle`: a reaction pressed or not, or as plain
  text, with a touch target of 2.75rem; the other reactions in a disclosure of plain buttons, with the targets of the
  picker controller of the bundle, the texts as props, and of the attributes of a button only `name`, `value`, `title`,
  `data-*` and `aria-*`.
- The recipes `Badge`, `Button`, `ButtonGroup`, `Card`, `Empty`, `Popover`, `Tabs`, `Accordion`, `Dialog`, `Sheet`, `Switch`,
  `Tooltip`, `Pagination`, `Carousel`, `Spinner`, `Skeleton`, `Alert`, `Avatar`, `Input`, `Label`, `Select`, `Separator`,
  `Textarea`, `Checkbox`, `Breadcrumb`, `DropdownMenu` and `Table`, under the names, props, blocks and Stimulus
  controllers of the Shadcn kit of the Toolkit, on semantic elements and the classes of phil-ux; every text a prop or a
  block. `Dialog` and `Sheet` on `dialog`, HTML first: `closedby="any"` and the invokers `command` and `commandfor`,
  which the controller `dialog` leaves to the browser where it runs them and stands in for where it does not;
  `Popover`, `Select` and `DropdownMenu` on the popover API,
  `Tooltip` on a manual popover, `Accordion` on `details` and `summary`, `Switch` on `input role="switch"`, `Carousel`
  on native scroll snapping, the keyboard of WAI-ARIA in each; every part writes its class of phil-ux, `data-slot` kept
  beside it.
- The recipe `QrCode`, around the component of `phil/qr-code-bundle`.
- The recipes `AlertDialog`, `AspectRatio`, `Collapsible`, `Field`, `Item`, `Kbd`, `NativeSelect`, `Progress`,
  `RadioGroup`, `ScrollArea`, `Toggle` and `ToggleGroup`, under the names, props and blocks of the Shadcn kit, HTML
  first: `AlertDialog` on `dialog` with the role `alertdialog`, `closedby="closerequest"`, the invokers and the
  controller `dialog`, its cancel button focused; `Collapsible` on `details`; `Kbd`, `NativeSelect` and `Progress` on
  their native elements; `RadioGroup`, `Toggle` and `ToggleGroup` on radio buttons and checkboxes, without a
  controller; `ScrollArea` a region the keyboard reaches when it is named; `AspectRatio` refusing any ratio but a number
  or a quotient.
- The block `ComingSoon`: the logo, an eyebrow and the animated headline in an `hgroup`, paragraphs and a content block
  in the left column, as `header` and `main` landmarks or not; an illustration filling the right column with a slanted
  entrance; stacked on small screens.
- The blocks `LoginForm` and `SignupForm`, of plain form elements in a card: the field names of the form login of
  Symfony Security, the last user name written back, the error a live alert the fields name, the CSRF token, the links
  to a forgotten password and to a sign-up; an optional name, the email, the new password with its rule and its
  repetition, the errors of each field tied to it, a password never written back; every word a prop.
- `.gitattributes`: the archive `ux:install` downloads holds the recipes and `src/`, the package's other files left out.
- The recipes `ColorPicker`, `DatePicker`, `CopyButton`, `AnimatedButton`, `Stepper`, `ActivityCalendar`, `Tree`, `Rating`,
  `NumberInput`, `FileInput`, `Tag`, `RelativeTime`, `ProgressRing`, `Sparkline` and `BeforeAfter`, of this kit alone, with
  the controllers they need; every part with its class of phil-ux, under `prefers-reduced-motion`, right to left, at
  375 pixels, and at the keyboard of WAI-ARIA or of the native control they stand on; each works, or shows what it can,
  without a script.
- The recipes `Chart` and `ChartJs`, of this kit alone. `Chart` draws bars or lines in SVG on the server, on a scale of
  four to six plain steps whatever the values, a missing value breaking the line, the last 366 labels and the first
  six series kept, each series in a tone of phil-ux, its line from the second on with a dash of its own, and a
  legend; `ChartJs` puts the canvas of Symfony UX Chart.js in the same figure. The drawing hidden, both write the
  table of their values, read by screen readers or shown in a disclosure.
- `Tooltip`: the controller writes on the bubble the side it went to, `isTop`, `isBottom`, `isStart` or `isEnd`, for
  phil-ux to draw the arrow, and keeps the arrow on the trigger when the bubble is pushed back in the viewport.
- The suite `tests/Browser`, on the real `@hotwired/stimulus` pinned in its own `package.json`.
- `Phil\UxKit\Test\BrowserTestCase` and `Phil\UxKit\Test\RecipesPage` in `src/Test/`, autoloaded: the headless Chrome
  and the page of every recipe in clear, in dark and right to left, for the browser suites of the kits built on the
  same controllers; the build of Stimulus is the suite's own; `clickBeside()`, a real click on the backdrop beside an
  element.
