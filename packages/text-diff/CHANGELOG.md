# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/text-diff` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.3.2-alpha - 2026-12-26

### Changed

- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.3.1-alpha - 2026-12-22

### Changed

- Requires `phil/ujo` 0.3, the minor version published on 2026-12-18, and no earlier one.

## 0.3.0-alpha - 2026-12-15

### Added

- A comparison key for `TextDiff::compare()`: a closure that gives each token the form it is compared by, so that two
  spellings of one word — two editions, a case that does not count — are kept. A kept `Operation` holds both
  spellings, the old one in `tokens` and the new one in the new `newTokens`, with `newText()`; `Diff::new()`, the
  offsets of the changes and the HTML of the difference follow the new text.

### Changed

- Accepts `phil/ujo` 0.2, the minor version its main branch opens, as well as 0.1.

## 0.2.0-alpha - 2026-12-08

### Added

- `TextDiff::merge()`, the three-way merge of two edits of one base, by words by default or by any `Tokenizer`: a
  `Merge` of `MergeChunk`s in reading order, each `MergeChunkKind` unchanged, ours, theirs, both — the same change made
  on both sides, taken once — or conflict, with the text of the base and of both sides. `Merge::isClean()`,
  `conflicts()`, `text()` — which throws the new `UnresolvedConflict` while a conflict is left — and `resolve()`,
  which lets the caller write each conflict: one side, both, or conflict markers.
- The fuzz target `three-way-merge`: the chunks give the three texts back, and a side left alone merges into the
  other.

### Changed

- Comparing two texts that are alike no longer costs as much as their length in work on single tokens: the common start
  and end, and every run of the difference, stay whole runs while the operations are gathered. Two identical texts of
  60 KB are compared in 2.1 ms instead of 22.5 ms, a text of 50 KB with a few edits in 29 ms instead of 36 ms; the
  operations given are the same.

## 0.1.1-alpha - 2026-11-17

Documentation only.

### Changed

- The description of `composer.json`, shown on Packagist, says what the package does.
- The README, in English and in French, says what the package does, without the wording of its first drafts.
- `CONTRIBUTING.md` says what the package does and how to work on it, without the wording of its first drafts.

## 0.1.0-alpha - 2026-11-11

### Added

- `Operation` and `OperationKind`, the kept, deleted and inserted runs of a difference.
- `Diff`: the operations, both texts given back, `isIdentical()`, and `changes()`, the list of `Change`s —
  `ChangeKind` insertion, deletion or replacement — with their offsets in code points.
- `Tokenizer`: texts cut into words, lines, paragraphs, or HTML words with tags, comments and character references
  whole, a tag read by the grammar of its attributes so that a `>` in a quoted value stays inside it; tokens that give
  the text back byte for byte; in words and HTML, each character of the Han, Hiragana, Katakana, Thai, Lao, Khmer
  and Myanmar scripts a token alone, with its marks, so that texts written without spaces are compared character by
  character.
- Myers' O(ND) difference algorithm over tokens: the common start and end set aside, the search
  bounded by a number of edits past which the middle is replaced whole, white space between two changes joined to
  them, deletions before insertions in each change.
- `TextDiff`, the library in one object: `compare()`, `words()`, `lines()`, `paragraphs()`, `html()`, `documents()`,
  `toHtml()` and `documentToHtml()`; its `Normalizer`, given or default, for the blocks of a document difference.
- `HtmlFormatter`: a difference as HTML with `<ins>` and `<del>`, plain text escaped, HTML keeping the structure of
  the new text, its tags and character references as they are and the text between them escaped.
- UJO documents compared block by block: blocks paired by identifier at every level of nesting, `BlockChange` with
  its `BlockChangeKind` — unchanged, changed, added, removed, moved —, its parent and positions, and the
  `FieldChange`s of its type, data and tunes by path, texts compared word by word; `DocumentDiff` with its changes and
  top level; the HTML of a document difference, each block normalized, then rendered by `phil/ujo` in a `<div>` named
  after what happened to it.
- `TextDiffException`, implemented by `InvalidText` and `InvalidConfiguration`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
