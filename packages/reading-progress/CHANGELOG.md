# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/reading-progress` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-11-29

### Added

- `Block` and `Document`: a long text as blocks in reading order, identifiers checked, at most 20,000 blocks and
  4,000,000 characters, each block weighing its characters plus one.
- `Position` and `Document::positionAt()`: a block, an offset in characters and a quote of the text taken from the
  document.
- `Document::percentAt()`, `charactersAfter()` and `minutesLeft()`: the percent read rounded down, the characters left
  and the minutes left at the reader's speed, rounded up.
- `Document::locate()`, `Location` and `Anchoring`: a stored position found again after edits, exact, moved to the
  nearest occurrence of its quote or to another block, clamped within its block, or lost.
- `Progress`: one reader's last position, furthest percent and instants; `record()` keeps the furthest percent, ignores
  the position of a late device, and completes the reading once at a completion percent of 1 to 100; `resume()` finds
  the last position again; stored as a short JSON text read back within a size limit and refused when damaged.
- `ProgressUpdate`, `ReadingStarted` and `ReadingCompleted`: the progress to store and at most one event of each kind,
  with identifiers only.
- The exceptions `InvalidDocument`, `InvalidPosition` and `InvalidProgress`, under
  `ReadingProgressExceptionInterface`.
- The fuzz target of the stored progress, and the benchmark of a book of 5,000 paragraphs.
- The CSS recipe of a reading bar without JavaScript, in `doc/progress-bar.md`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
