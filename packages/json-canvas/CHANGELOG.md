# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/json-canvas` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-11

### Added

- `JsonCanvas`: reads a `.canvas` file, at most 64 levels deep, and writes it back in the order of the specification,
  indented with tabs as Obsidian does or compact; a file Obsidian wrote comes out byte for byte the same.
- `Canvas`: the nodes in stacking order and the edges, ids unique across both and edges checked against the nodes;
  `fromArray()` and `toArray()`, finding nodes and edges, the nodes inside a group, the bounds, a fresh id, and
  adding, replacing, removing and restacking nodes and edges.
- `TextNode`, `FileNode`, `LinkNode` and `GroupNode`, on the abstract `Node`, and `UnknownNode` for a node of a type
  the format does not define, kept as read.
- `FileNode::hasConfinedPath()` and `LinkNode::isWebAddress()`, for an application that shows a canvas received.
- `Edge`, with its sides, its ends drawn as the format says when unset, its color and its label.
- `Rectangle`, `Color`, `PresetColor`, `Side`, `EdgeEnd` and `BackgroundStyle`.
- Extension fields on the canvas, its nodes and its edges: those read are kept and written back; those an application
  adds are named with a prefix.
- `JsonCanvasException` and `InvalidCanvas`, which names the path of the field.
- The fuzz target `json-canvas-documents`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
