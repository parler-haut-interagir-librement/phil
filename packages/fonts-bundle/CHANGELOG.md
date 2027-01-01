# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/fonts-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.4-alpha.

### Changed

- The development requirements accept `phil/media-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

### Fixed

- In a process that stays open, such as a Messenger worker, the catalogue is read again at each request or message: a
  font replaced kept its former licence and embedding rights until a restart.

## 0.1.3-alpha - 2026-12-26

### Security

- Refuses `phil/media-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.1.2-alpha - 2026-12-22

### Changed

- The development requirements accept `phil/media-bundle` 0.3, the minor version of its main branch and no earlier one,
  so that the package installs on its own beside that bundle.
- The development requirements ask for the latest minor of each dependency (`twig/twig` 3.31).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- The development requirements accept `phil/media-bundle` 0.5, the minor version of its main branch, as well as 0.4.
- The development requirements accept `phil/media-bundle` 0.6, the minor version its main branch opens, as well as
  0.4 and 0.5.
- The development requirements take `phil/paged-media` 0.2, the minor version published on 2026-12-16, and no earlier
  one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.1-alpha - 2026-11-18

### Changed

- `phil/media-bundle` 0.2 is accepted beside 0.1.

## 0.1.0-alpha - 2026-11-13

### Added

- `FontFiles`: font files read with the Brotli decompressor PHP has — WOFF2 when `ext-brotli` is loaded, which
  Composer suggests, every other format everywhere —, and `FontUnreadable`, which names the file and, for a WOFF2 file
  without `ext-brotli`, says to install it or to use the WOFF, TrueType or OpenType file of the font.
- `FontCatalogue` and `CatalogueEntry`: the font files of a directory and its folders, read once, sorted by path, with
  the reason of each file that cannot be read; a file by path, a face by family, weight — within a variable font's
  range — and style among formats in order, the face itself, and `FontNotFound`; the licence records of the files, a file that cannot
  be read keeping the record already kept.
- `FontFaces`: one `@font-face` rule per face, its files in several formats listed WOFF2, WOFF, OpenType, TrueType,
  with URLs under the public path or of the application's own; collections, nameless faces and faces none of whose
  files was read left out.
- `Licences`: the licence register kept as JSON beside the fonts, compared with the catalogue, and written once the
  files are checked.
- `PhilFontsBundle` and the `phil_fonts` configuration: `directory`, `public_path`, `font_display` and
  `licence_register`.
- The commands `phil:fonts:list`, `phil:fonts:licences` (failing while a file's licence is unchecked, `--write`) and
  `phil:fonts:css` (`--output`), and the Twig function `fonts_css()`.
- `PdfFonts`, the TrueType faces of the catalogue for the native PDF writer of `phil/paged-media`, and `MediaFonts`,
  the fonts uploaded to `phil/media-bundle`, each registered when its package is installed; `RequiredServicesPass`,
  which removes `MediaFonts` when the media library is not enabled.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
