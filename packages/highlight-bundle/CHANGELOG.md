# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/highlight-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

### Changed

- The development requirements accept `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.2-alpha - 2026-12-22

### Changed

- The development requirements ask for the latest minor of each dependency (`twig/twig` 3.31).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- The development requirements take `phil/ujo` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.1-alpha - 2026-11-15

### Fixed

- The stylesheet is mapped in the configuration of AssetMapperBundle, under `asset_mapper`, and only when that bundle
  is registered: an application with `symfony/asset-mapper` installed but AssetMapperBundle left out no longer fails
  to compile its container on the `framework.asset_mapper` alias.

## 0.1.0-alpha - 2026-11-11

### Added

- The `Highlighter` service: the languages of `phil/highlight`, the services implementing `Language`, autoconfigured
  with the `phil_highlight.language` tag, each in place of a language of the same name, and the configured aliases.
- `PhilHighlightBundle` and the `phil_highlight` configuration: `aliases`, more names for a language, checked as the
  highlighter checks them; and the `ujo` integration, which can be switched off.
- `HighlighterPass` and `AliasedLanguage`: the tagged languages and the aliases added once every bundle is loaded,
  and the `HtmlRenderer` of `phil/ujo-bundle` decorated with the highlighter, so the code blocks of every UJO document
  are coloured on the server.
- The Twig filter `highlight`: code escaped and wrapped in `hl-` spans in a language, or escaped alone for a language
  the highlighter does not know or none; with `lines`, line by line, numbered, ranges highlighted and the annotations
  of comments read.
- `assets/styles/highlight.css`: a theme of the `hl-` classes and of the blocks that hold them, light and dark by the
  system or `data-theme`, light on paper, its colours custom properties meeting the WCAG AA contrast, marked lines told
  by a tint, a bar and a sign, mapped for AssetMapper as `phil-highlight/highlight.css`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
