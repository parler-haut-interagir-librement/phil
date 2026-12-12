# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/landing-pages` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-15

### Added

- The sections `Hero`, `Proof`, `Benefits`, `CallToAction`, `Faq` and `Form`, with `Action`, `Image`, `Testimonial`,
  `Benefit` and `Question`: texts trimmed, in UTF-8 and without control characters; addresses kept to the site's
  paths, the page's anchors and `http`, `https`, `mailto` and `tel` (one that starts with `//` or `/\` leaves the
  site and is refused).
- `LandingPage`: slug, title, description, sections in any order, schedule, noindex, address after expiry and
  campaign; `withSections()` and `isIndexableAt()`.
- `Schedule` and `PageState`: publication and expiry.
- `LandingPageJson`: reads and writes a page as JSON, refusing a field it does not know, within the `Limits` of
  sections, items, text and document bytes.
- `LandingPageStore` and `InMemoryLandingPageStore`.
- `LandingPageResolver` and `Resolution`: a live page shown, a page to come not found, an expired page sent on (302)
  or gone (410), and a preview for the administration.
- `LandingPageRenderer`, `RenderedPage` and `FormEmbedder`: plain HTML with the theme's classes, every text escaped,
  answers folded in `<details>`, no script; the head and the `X-Robots-Tag` header of a page left out.
- `LandingPagesException`, `InvalidLandingPage`, `FormsUnavailable` and `UnsupportedSection`.
- The fuzz target `landing-pages-json`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
