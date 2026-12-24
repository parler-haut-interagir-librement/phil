# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/translation-memory` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change.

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
