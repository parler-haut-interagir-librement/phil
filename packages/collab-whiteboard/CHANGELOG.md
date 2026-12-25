# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/collab-whiteboard` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.2-alpha.

### Fixed

- `MercureWhiteboardUpdates::subscribeUrl()` subscribes with `match` on a Mercure 1.0 hub, the default of
  symfony/mercure 0.10, and with `topic` on a 0.x hub only. It always wrote `topic`, which a 1.0 hub does not take:
  no change, laser pointer or presenter's view reached the participants.

### Security

- The document type of an SVG export written in UTF-16 or UTF-32 is refused too: it escaped the check, which looks for
  `<!DOCTYPE` in the bytes, and an entity of 100 KB named 5,000 times gave 500 MB of text.

## 0.1.1-alpha - 2026-12-22

### Changed

- Requires `phil/svg-sanitizer` 0.2, the minor version published on 2026-12-18, and no earlier one.

## 0.1.0-alpha - 2026-12-15

### Added

- `Scene`: the cards and edges of a JSON Canvas and the strokes of ink over them, ids unique across all three; finding,
  adding, moving, erasing and restacking, the bounds, a fresh id, and clearing that keeps the fields of other
  applications.
- `Stroke`, `StrokeKind` and `Point`: freehand lines, lines, arrows, rectangles and ellipses, with the width of the
  pen and a color, kept in the canvas field `collab-whiteboard:strokes`.
- `WhiteboardFile`: reads and writes a board as a `.canvas` file; a canvas without ink is written back as it was read.
- `Limits`: elements, points, text, coordinates, pen width, bytes of the board and of an operation, checked on every
  file read and after every operation.
- The operations `DrawStroke`, `PlaceNode`, `UpdateNode`, `Connect`, `UpdateEdge`, `Move`, `Erase`, `Restack` and
  `Clear`, read from JSON by `Operations` within the limits, and `ReplaceScene` for an import.
- `Collaboration`: viewer, editor and facilitator roles; each operation applied to the latest board, checked, and
  saved under the next version, again up to five times when another was saved in between; the laser pointer and the
  presenter's view, once or continuously, never stored.
- `WhiteboardStore` and `InMemoryWhiteboardStore`, which keep a board only if its stored version is the one before.
- `WhiteboardUpdates` and `MercureWhiteboardUpdates`: private updates on one topic per board, and the address to
  subscribe to.
- `SvgExport`: an SVG image of the board through `phil/svg-sanitizer`, its text shown as written, colored by a
  `Palette`; the board carried in its metadata and read back without network, document type or entities.
- `PngScene`: a board carried in a PNG image of it, in an iTXt chunk, every chunk's CRC checked on reading.
- `CollabWhiteboardException`, `InvalidWhiteboard`, `AccessDenied` and `WhiteboardBusy`.
- The fuzz targets `collab-whiteboard-operations` and `collab-whiteboard-png`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
