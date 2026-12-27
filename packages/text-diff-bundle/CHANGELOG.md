# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/text-diff-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.4-alpha - 2026-12-26

### Changed

- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.3-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.2-alpha - 2026-12-18

### Changed

- Requires `phil/text-diff` 0.3 and `phil/ujo` 0.2, the minor versions published on 2026-12-15, and no earlier ones.

### Security

- Refuses `symfony/html-sanitizer` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/html-sanitizer` `CVE-2026-151736` (high), `CVE-2026-149645`, `CVE-2026-151727`,
  `CVE-2026-151731` and `CVE-2026-151732`.
- Requires `phil/ujo` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-25

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- The development requirements ask for the latest minor of each dependency (`twig/twig` 3.31).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

## 0.1.0-alpha - 2026-11-11

### Added

- `PhilTextDiffBundle` and the `phil_text_diff` configuration: `max_edits`, the bound of edits of a comparison;
  `tokenizer`, what the `text_diff` filter compares by when the template names nothing; and `html_sanitizer`, the
  sanitizer of the HTML a template does not mark safe.
- `TextDiffServices`: the public `TextDiff` service, checking the blocks of a document difference with the
  `Normalizer` service of `phil/ujo-bundle` when it is installed, and the Twig extension reading documents with the
  `Ujo` service and rendering them with its `HtmlRenderer` service.
- The Twig filters `text_diff`, two texts by words, lines, paragraphs or HTML, plain text escaped and HTML trusted only
  as `Twig\Markup`, sanitized or escaped otherwise; and `text_diff_document`, two UJO documents, or their JSON, block
  by block.
- The `comparison` Stimulus controller, `assets/src/comparison_controller.js` and `assets/src/lib/marks.js`: the
  inline, old and new views written as `data-text-diff-mode`, the mode buttons pressed, the next and previous change
  marked, focused and brought into view, a replacement as one change, and a live counter; mapped for AssetMapper as
  `@phil/text-diff-bundle`.
- `assets/styles/text-diff.css`: insertions, deletions and the blocks of a document difference, the views and the
  current change, light and dark by the system or `data-theme`, light on paper, its colours custom properties meeting
  the WCAG AA contrast, mapped for AssetMapper as `phil-text-diff/text-diff.css`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
