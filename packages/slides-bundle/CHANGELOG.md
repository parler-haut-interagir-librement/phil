# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/slides-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

### Changed

- The development requirements take `phil/paged-media-bundle` 0.4, the minor version released with it, and no earlier
  one.

## 0.1.8-alpha - 2026-12-26

### Changed

- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.

### Security

- Requires `phil/markup` 0.6.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.7-alpha - 2026-12-22

### Removed

- The Shadcn kit is no longer supported: `phil/ux-kit-shadcn` leaves the development requirements, the buttons are
  drawn and tested with the recipe `Button` of `phil/ux-kit-bundle` only, and the stylesheet no longer falls back on
  the tokens of the Shadcn kit.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.
- Requires `phil/ujo-bundle` 0.1.5-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.6-alpha - 2026-12-18

### Changed

- The package is now called `phil/slides-bundle`, as its class `PhilSlidesBundle` and its type `symfony-bundle`
  say: its namespace is `Phil\SlidesBundle\`, its assets `@phil/slides-bundle` and its Stimulus controllers
  `phil--slides-bundle--deck` and `phil--slides-bundle--presenter`. `phil/slides` is no longer released; there is no
  alias.
- The development requirements take `phil/paged-media-bundle` 0.2, the minor version published on 2026-12-16, and no
  earlier one.
- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.
- Requires `phil/markup` 0.4 and `phil/ujo` 0.2, the minor versions published on 2026-12-15, and no earlier ones.

### Security

- Requires `symfony/ux-twig-component` 3.9.1: the security release of Symfony UX of 2026-12-16 pairs it with the patched
  `symfony/ux-live-component`, which requires it, and earlier versions are no longer accepted.
  `symfony/ux-twig-component` has no advisory of its own; the advisories of `symfony/ux-live-component` it goes with:
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`.
- Refuses `symfony/security-core` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/markup` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/paged-media` 0.2.0-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ujo-bundle` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.5-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), for its hardening of the requests the
  components answer; earlier versions are no longer accepted.

## 0.1.4-alpha - 2026-12-08

### Security

- Requires `phil/markup` 0.3.2-alpha, which bounds the size of the tables it renders; earlier versions are no longer
  accepted.

## 0.1.3-alpha - 2026-12-01

### Security

- Requires `phil/paged-media` 0.1.2-alpha, which puts a timeout on its calls to the vault, and no longer accepts the
  vulnerable versions of its own dependencies; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-11-25

### Changed

- The development requirements take `twig/html-extra` 3.31.1 or later, which fixes the advisories of its sandbox
  published on 2026-11-24.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- Requires the latest minor of each dependency (`twig/twig` 3.31, `symfony/ux-twig-component` 3.8, `phil/markup` 0.3),
  and of each development requirement (`symfony/ux-toolkit` 3.8, `twig/html-extra` 3.31).

## 0.1.0-alpha - 2026-11-18

### Added

- `Slicer`: a UJO document cut into slides at its separator blocks, `delimiter` and `pageBreak`, at its headings up to
  a level, at both, or automatically; `pageStyle` classes and `pageNumber` skips per slide; empty slides dropped; the
  title of each slide; a deck identifier hashed from the blocks; at most 500 slides and 64 levels of nesting.
- The speaker's notes taken out of what the audience sees wherever they are nested: `container` blocks of the notes
  class, and the `note` tune of any block, which `phil/markup` gives the block after an HTML comment; the note of a
  separator, or of a heading that starts a slide, kept with the slide it closes.
- `CommentDirectives`: a note made of Marp directives alone read as directives of its slide — `_class` and
  `_paginate` for the slide, `class` and `paginate` for it and the ones after —, the others listed on the deck; a fuzz
  target, `comment-directives`.
- `Directives`: the global directives `title`, `lang`, `class`, `paginate`, `header`, `footer`, `size` and
  `headingDivider` read from the metadata of a source, those not kept listed on the deck.
- `Deck`, `Slide` with `showsNumber()`, `DeckSettings`, `SplitMode`, `AspectRatio`, `NotesPageSize`, and the
  exceptions `DeckRefused` and `InvalidOption` under `SlidesException`.
- `DeckReader`: decks from a document, its UJO JSON, a reading of `phil/markup`, or a source read by `phil/markup` at
  the configured level, up to a size.
- `SlideRenderer`: each slide, and its notes apart, rendered by the `Ujo` service of `phil/ujo-bundle`.
- The Twig functions `slides_deck`, `slides_markup`, `slides_content`, `slides_notes`, `slides_fragment_class` and
  `slides_kit`.
- The templates `@PhilSlides/deck.html.twig`, `presenter.html.twig`, `presenter_page.html.twig`, `layout.html.twig`,
  `print.html.twig` and `_slide.html.twig`: a deck read in order without script, the notes only in the presenter view;
  every button and link drawn with the recipe `Button` of the PHIL UX kit or of the Shadcn kit, tested with both.
- The presenter routes of `config/routes.php`, imported by the application when it wants them: the presenter view and
  the PDF with the notes, `PresenterController`, for the role `presenter_role` only (`ROLE_SLIDES_PRESENTER` by
  default, 403 for everyone else, before any deck is looked for), never cached; the decks from the application's
  `PresentedDecks`, as a `Presentation`, none by default (`NoPresentedDecks`).
- The Stimulus controller `deck`: one slide at a time, fragments one by one, the keyboard, full screen, the address on
  the current slide, a live region.
- The Stimulus controller `presenter`: the current slide and its notes, the next slide, a timer with the time left.
- Every window of a deck kept at the same position through a `BroadcastChannel`, with no server.
- The stylesheets `slides.css`, over the tokens of PHIL UX, else those of the Shadcn kit, with `isX` and `hasX`
  states, colours mixed in OKLCH, reduced motion respected and one slide per printed page, and `slides-print.css`.
- `DeckPrint`: the body, the `@page` rule of `phil/paged-media` and the document of a printed deck, one page per
  slide, the notes on an upright page on request; `DeckPdf`: its PDF through `phil/paged-media-bundle`.
- The configuration `phil_slides`, with `presenter_role`, `layout` and `kit_subdirectory`; the Markdown level `all` by
  default, raw HTML left to the refusal of `raw` blocks by `phil/ujo-bundle`; the compiler pass `SlidesServicesPass`;
  the assets mapped for AssetMapper.
- The labels in English and French, in the translation domain `phil_slides`.
- The Flex recipe `recipe/0.1`: the bundle, `config/packages/phil_slides.yaml` with the presenter role, and
  `config/routes/phil_slides.yaml` with the import of the presenter routes commented.
- The documentation in `doc/`: installation and the kit, configuration, authoring and notes in HTML comments, showing
  a deck, the presenter view, its routes and their security, PDF export, extension points, testing and reference.
- A benchmark of a deck of two hundred slides cut, read from Markdown and rendered.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
