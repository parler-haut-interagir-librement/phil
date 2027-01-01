# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/translation-memory` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

### Added

- The check `amounts`, among the default ones: a price, its currency or a percentage that differs between the source and
  the target is reported to the reviewer. The way each language writes numbers is not a difference. The flag
  `ignore-amounts` dismisses it, for a conversion made on purpose.

## 0.3.0-alpha - 2026-12-29

### Added

- `MemoryUnit::$context` names the place a translation was written for. Given to `TranslationMemory::lookup()` and
  `learn()` as their last argument, it puts first the exact matches of that place, which `MemoryMatch::$sameContext`
  marks. `TmxWriter` and `TmxReader` keep it as the property `x-context`.
- `MemoryUnit::$reliability` tells a reviewed translation from an unreviewed or an imported one, and `Penalties`, the
  sixth argument of `TranslationMemory`, what each loses. `MemoryMatch::$penalty` holds what a match lost.

### Changed

- An exact match may score less than 1: a translation `learn()` kept without a review loses 0.05, and one read from a
  TMX file 0.1. `Penalties::none()` scores them all alike, as before.
- `InMemoryStore` keeps one unit for each context of a source, where the latest replaced every other.
- `TmxReader::read()` gives its units the reliability `imported`, or the one given as its second argument.

### Fixed

- A proposal nobody had accepted became `translated`, and could be published, when its source changed and came back to its
  first text. It comes back as `suggested`. `Segment::$proposed`, the last argument of the constructor, keeps that a stale
  target was only proposed. The [upgrade guide](UPGRADE.md) says what an application that stores its segments does.

## 0.2.0-alpha - 2026-12-26

The [upgrade guide](UPGRADE.md) says what an application does about it.

### Added

- `XliffWriter` writes the fingerprint of the target each segment leaves with, in the attribute `phil:target-sha256` of
  its unit, and `XliffReader` reads it back: `XliffUnit::$targetFingerprint`, made by `Fingerprint::exact()`.
- `MergeResult::$conflicts` lists the units a merge left for a person to choose: a `Conflict` holds the segment kept, the
  target and the state of the file, and gives with `unit()` the unit that takes the file's version after all.
- The argument `held` of `XliffMerge::merge()` names the units nobody decided on, never applied.

### Changed

- A key repeated in a file is a conflict when its second unit brings another text; the last one was applied.
- A target that differs from the segment's only by the way its characters are written — `'` and `&apos;` — is the same
  text: brought back in the same state, it is skipped as `unchanged`.
- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- Merging an old XLIFF file put its target back over a correction made since the export, even a reviewed one, and said
  only that a segment was updated. The segment now keeps its target, and the unit is a conflict. A file without
  fingerprints — an older export, XLIFF 1.2 — is a conflict wherever the segment has another text.

### Security

- The data of an inline code, written once in an XLIFF 2 file, was copied by every code that refers to it: 300 KB asked
  for hundreds of megabytes. The texts and the data one reading joins are now 32 MiB at most
  (`XliffReader::MAX_TEXT_BYTES`), counted before they are joined; past it, `InvalidXliff` is thrown (audit P-56).
- A `<tu>` of thousands of `<tuv>` read its source again for each of them, and gave more units than
  `TmxReader::MAX_UNITS`. A `<tu>` holds 500 `<tuv>` at most (`TmxReader::MAX_VARIANTS`), `MAX_UNITS` also bounds the
  units a file gives, and the source is read once (audit P-57).
- The entries of a TBX file and the units of a TMX one were counted once its whole tree was built. They are now counted
  before it, with the XML nodes of the file: `XliffReader`, `TmxReader` and `TbxReader` gain `maxNodes`, 4 000 000 by
  default. Requires `ext-xmlreader` (audit P-89).

## 0.1.4-alpha - 2026-12-22

### Changed

- Requires `phil/ujo` 0.3, the minor version published on 2026-12-18, and no earlier one.

## 0.1.3-alpha - 2026-12-16

### Changed

- Requires `phil/text-diff` 0.3 and `phil/ujo` 0.2, the minor versions published on 2026-12-15, and no earlier ones.

## 0.1.2-alpha - 2026-12-08

### Changed

- `RegularPlurals` makes its plurals with the English and French inflectors of `symfony/string`, now required, in place
  of its own rules. English terms get the irregular plurals the inflector knows — `mice`, `children`, `people` — and
  every plural it gives for a word: `dwarf` gives `dwarfs` and `dwarves`, `person` gives `persons` and `people`.
  French terms get `travaux`, `vitraux` and the other nouns in `-ail` that take `-aux`, `landaus` and `messieurs`.
  `quiz` gives `quizzes`, a word in capitals whose plural does not end it, such as `CITY`, is pluralized in capitals,
  `CITIES`, and the long s `ſ` is no longer read as an `s`. The plural in `-ves` the inflector offers for every word
  in `-f` is kept only for the nouns that take it — `beliefs` and not `believes` —, and the plurals it gets wrong are
  written in the class: `humans`, `shamans`, `talismans` and other words in `-man`, `viruses`, `bonuses` and other
  words in `-us`, `mongooses`, `régals`; a word it does not know that ends in `s`, `x`, `z`, `ch` or `sh` takes `-es`.
- Requires `phil/text-diff` 0.2.0-alpha, released beside this version; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-02

### Added

- `Plurals::accepted()`: the plural categories a language accepts for whole numbers, those it needs and those only
  large numbers take, such as `many` for a million in French.

### Changed

- Requires `ext-intl`, whose plural rules give the categories of `Plurals`.

### Fixed

- `Plurals` probes the plural rules of ICU with whole numbers, for the full language tag, instead of a table of
  languages: Latvian, Romanian, Slovenian, Maltese and every other language ICU knows get the categories they need
  instead of `other` alone, and `many` for a million in French, Spanish, Italian, Portuguese and Catalan is accepted
  without being required.

## 0.1.0-alpha - 2026-11-12

### Added

- `LanguageTag`: BCP 47 tags read and written in their canonical case, read from a locale such as `fr_CA`, and their
  parent, without the last subtag.
- `Text`: the words of inline HTML — tags left out, character references decoded, white space normalized.
- `Fingerprint`: the SHA-256 of a source with its white space normalized, read back from storage.
- `Segment` and `SegmentState`: a key, a source, its fingerprint, a state from `untranslated` to `reviewed`, a target
  and the source it was written for; `translate()`, `suggest()`, `review()`, `confirm()`, `clear()`, `withKey()`, and
  `withSource()`, which makes a target stale when its source changes and translated again when the source comes back.
- `SourceChange`: what changed in the source of a stale segment, as escaped HTML from `phil/text-diff`.
- `SentenceSplitter`: sentences cut at `.`, `!`, `?`, `…` and the CJK ends, with closing quotes, brackets and tags,
  known abbreviations and initials, tags never cut, the text given back whole.
- `UjoSegmenter`, `Granularity` and `TranslatableFields`: UJO documents cut by text field or by sentence, nested blocks
  included, under keys made of the block identifier and the field path; translated segments put back, the white space
  around each sentence kept, only on the very source they were made from.
- `SegmentSync` and `SyncResult`: stored segments brought up to date with a new cut of their source — kept, moved with
  their translation, stale, added, removed.
- `Variants`: the regional variants that inherit from their parent language, `fr-CA` and `en-CA` by default, their
  chain, and the segments of a variant with the usable targets of its parent where it has none.
- `Memory\TranslationMemory`, `MemoryStore`, `InMemoryStore`, `MemoryUnit`, `MemoryMatch` and `MatchKind`: exact matches
  by fingerprint, fuzzy matches in a window of lengths, sorted by trigrams and scored by their Levenshtein distance,
  one per target, best first, the units of a variant's parent after its own; segments learnt when translated or
  reviewed.
- `Memory\Similarity`: the Levenshtein distance between code points, bounded, counted by PHP's `levenshtein()` on one
  byte per character when the two texts hold 256 different characters at most and in a band of the table otherwise,
  its score from 0 to 1, character trigrams and their Dice coefficient.
- `Glossary\Glossary`, `Term`, `TermHit`, `TermIssue` and `TermIssueKind`: terms found as whole words, the longer of two
  overlapping ones winning, their inflected forms included; targets checked for the count of allowed or kept
  translations and their forms, and for refused ones outside an allowed translation.
- `Glossary\Contract\Inflector` and `RegularPlurals`: the forms an inflector gives added to every term of a glossary;
  the regular plurals of English and French.
- `Check\Contract\Check`, `Checker`, `Checked`, `CheckIssue` and `Flags`: quality checks of translated segments run in
  turn, each dismissed on a segment by its flag `ignore-<check>`; `Punctuation`, `Spaces`, `Tags`, `Plurals` — ICU
  plurals and the CLDR categories of whole numbers — and `SameAsSource`.
- `Check\Contract\TextWidth`, `AdvanceWidths`, `MaxSize` and `Glyphs`: the rendered width of each line of a target in
  pixels from the advances of a font, checked against the segment's `max-size` flag or a limit; the characters the
  character map of a `phil/fonts` face does not cover.
- `Xliff\XliffWriter`: XLIFF 2.1, one unit per segment named after its key, tags as `<ph>` codes with their HTML in
  `<originalData>`, states and `phil:` sub-states, the earlier source of a stale segment in a note.
- `Xliff\XliffReader`: XLIFF 2.0, 2.1, 2.2 and 1.2 read into `XliffFile` and `XliffUnit`, inline codes turned back into
  their HTML, states mapped, document type declarations refused.
- `Xliff\XliffMerge`, `MergeResult`, `Skipped` and `SkipReason`: an imported file merged into segments, its languages
  checked, units of a changed source or without target skipped, tags the source does not hold left out.
- `Tmx\TmxWriter` and `TmxReader`: translation units written as TMX 1.4b, tags as `<bpt>`, `<ept>` and `<ph>`, and read
  back from TMX, document type declarations refused, 100 000 units at most.
- `Tbx\TbxWriter` and `TbxReader`: a glossary written as TBX-Basic of ISO 30042:2019, and the terms of a pair of
  languages read from TBX of 2019 or 2008, statuses mapped, a variant read from its parent's section, document type
  declarations refused, 100 000 entries at most.
- `TranslationMemoryException`, implemented by `InvalidLanguage`, `InvalidSegment`, `InvalidTerm`, `InvalidXliff`,
  `InvalidTmx`, `InvalidTbx` and `InvalidConfiguration`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
