# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/live-preview-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Security

- Refuses `phil/accessibility-check` before 0.1.4-alpha, its latest security release, when installed; earlier versions are
  no longer accepted.

### Fixed

- The browser suite runs without a setting: it has Turbo in an npm lock file of its own, and `PHIL_TURBO_JS` only names
  another build to try.

## 0.1.0-alpha - 2026-12-29

### Added

- `PreviewTarget`: a kind of content rendered with the input of its form, in several modes, without saving anything.
- The panel, `live_preview_panel()`: the preview beside the form, replaced in place with Turbo morphing, at the size of
  a device or in a window of its own, which has no link back to the page of the form, in English and in French.
- The right to preview: the right to edit by default, or to read with `attribute: VIEW`, asked of the voters of the
  application; `PreviewAccess` replaces it.
- The panel says why a preview is empty: a security header that blocks the frame, cookies held back, another host or a
  session that ended.
- `preview_field()` and `preview_block()`: a click in the preview leads to the field; written in previews only.
- Checks of the page in the panel: `phil/accessibility-check` when it is installed, the length of the title, and those
  of the application through `PreviewCheck`. A check that throws is logged and listed: the preview stays.
- A frame whose policy runs no script, and bounds on the input and the page.
- The buttons and the list of the panel drawn with the recipes `button` and `select` of `phil/ux-kit-bundle`.
- The Flex recipe `recipe/0.1`: the bundle registered, its options and its routes under `/admin/_preview`, and the steps
  left.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
