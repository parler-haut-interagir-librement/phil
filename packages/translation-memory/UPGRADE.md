# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/translation-memory` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change.

## From 0.2 to 0.3

### A stale proposal stays a proposal

An application that stores its segments itself stores `Segment::$proposed` too, and gives it back as the last argument of
the constructor. Without it, every stale segment read back counts as a proposal: when its source returns to its first
text, it comes back as `suggested`, even if a translator had accepted it, and asks to be accepted again.

### An exact match may score less than 1

`TranslationMemory` takes 0.05 from the score of a translation learnt without a review, and 0.1 from one read from a TMX
file. An application that tells an exact match by its score reads `MemoryMatch::$kind` instead. To keep the scores of
0.2, give `penalties: Penalties::none()`.

`TmxReader::read()` marks its units as imported. To read back a memory of your own, give the reliability its
translations have: `read($xml, Reliability::Reviewed)`, or `null` for unknown.

### A store that keeps contexts

A `MemoryStore` of your own keeps working. To propose first the translation of the same place, it stores the context of
each unit in its key, next to the languages and the fingerprint, and its reliability; `exact()` then gives the units of
every context. See [Units and stores](doc/memory.md#units-and-stores).

## From 0.1 to 0.2

### A merge no longer replaces a target changed since the export

`XliffMerge::merge()` applied every unit made from the current source. A unit that brings another text than a segment
changed since the export is now a `Conflict`, listed in `MergeResult::$conflicts` and absent from `applied`; the segment
keeps its target.

An application that merges files itself:

1. Reads `$result->conflicts` after each merge, and shows for each the segment's target and the file's.
2. When a person takes the file's version, merges the unit `$conflict->unit()` gives. See
   [Conflicts](doc/xliff.md#conflicts).

### Files exported by 0.1

They carry no fingerprint. Each unit that brings another text than the segment has is a conflict, even where nobody
touched the segment: the file cannot say so. To avoid it, export again from 0.2 before the translators start.

### An application that compares the XML

The file of `XliffFile::fromSegments()` declares the namespace `https://ph-il.ca/ns/translation-memory`, and each unit
has the attribute `phil:target-sha256`. A test that compares the whole file is updated.
