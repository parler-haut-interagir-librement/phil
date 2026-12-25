# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/mind-map` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.3-alpha.

### Security

- The document type of an OPML or FreeMind file written in UTF-16 or UTF-32 is refused too: it escaped the check,
  which looks for `<!DOCTYPE` in the bytes, and an entity of 100 KB named 5,000 times gave 500 MB of text.

### Changed

- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.2-alpha - 2026-12-22

### Changed

- Requires `phil/ujo` 0.3, the minor version published on 2026-12-18, and no earlier one.

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/ujo` 0.2, the minor version published on 2026-12-15, and no earlier one.

## 0.1.0-alpha - 2026-12-11

### Added

- `MindMap`: a tree of topics under one root, always valid — ids unique, at most 64 levels deep and 10,000 topics —;
  finding topics, their parents and depths, the ids under a topic, a fresh id, and adding, renaming, folding, moving
  and removing topics by id.
- `Topic`: one line of plain text, its id, its children and whether it is folded; `normalizeText()` for what a writer
  typed.
- `MindMapJson`: the stored form of a map, strict, every id and fold kept.
- `Opml`, `MarkdownOutline` and `Freeplane`: OPML 2.0, the Markdown outlines of Markmap and the `.mm` files of
  Freeplane and FreeMind, read and written with their folds; Freeplane keeps its ids.
- `UjoOutline`: a map as a UJO document of one list block, and back.
- `CanvasExport`: a map laid out as a JSON Canvas, each level a column, the folds in `mind-map:folded`.
- `OutlineHtml`: a map as a nested list that folds in `<details>`, read by keyboard and screen reader without a script.
- `MindMapException`, `InvalidMindMap`, which names the place, and `UnknownTopic`.
- The fuzz target `mind-map-files`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
