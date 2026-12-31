# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/duplicate-detector` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Security

- `DuplicateDetector::scan()` no longer lets a blocking key read a sensitive field unless the caller may. Before it,
  which records were compared told who shared the value, and `ScanResult::$oversized` gave the value itself, or its first
  characters, as the key of a block too large to compare.

### Added

- `ScanResult::$withheld` names the sensitive fields a `FieldValue` or a `FieldPrefix` could not read; `isComplete()` is
  then false.
- `Record` takes the fields emptied on purpose, `cleared`: a merge does not fill them again with the value another record
  still holds, and asks a person. `FieldDecision::$clearedBy` and `isCleared()` tell them from the fields never filled.
  A record without `cleared` merges as before.

### Changed

- A `BlockingKeyInterface` of the application gets the record without its sensitive fields when the caller may not read
  them: `value()` returns null for each. Pass `sensitive: true` to a scan nobody but an allowed person reads, or add a
  blocking key on another field.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.1.0-alpha - 2026-12-08

### Added

- `DuplicateDetector`: `compare()` of two records by rules weighed in bits, the Fellegi-Sunter way, into a score and a
  verdict; `candidatesFor()` one record among others; `scan()` of a set by blocking keys, each pair once, within the
  bounds on records, block size and pairs, the oversized blocks named and a truncated scan said; dismissed pairs left
  out; sensitive fields read only when the caller allows it; values longer than the bound refused before any
  comparison. It never merges.
- `Rule` (2 to 8 levels, the last weighing a disagreement; `Rule::agreement()` for a yes or no), `Level` (m, u and
  log2(m / u)), `Thresholds` (10 and 4 bits by default), `Verdict` (`Duplicate`, `Review`, `Distinct`), `Record`,
  `Limits`.
- `Comparison` with each field's `FieldScore` and `FieldOutcome` (`Compared`, `Missing`, `Sensitive`), the agreements
  and the contradictions the strongest first, and the probability from a prior; `ScanResult`.
- Five similarities: `Exact`, `Levenshtein`, `JaroWinkler`, `Trigram`, `TokenSet`, in characters, symmetric.
- Three normalizers: `Casefold`, `StripAccents`, `DigitsOnly`.
- Blocking keys `FieldValue` and `FieldPrefix`; `Contract\DismissedPairsInterface` and `InMemoryDismissedPairs`.
- `Merge\MergePlanner`, `MergePlan` and `FieldDecision`: values shared or held by one record kept, conflicts proposed
  with the survivor's value until a person chooses, choices checked, the original records kept whole.
- `Exception\DuplicateDetectorExceptionInterface`, `InvalidConfiguration`, `InvalidRecord`, `InvalidMerge` and
  `LimitReached`.
- The fuzz target `compare` and the benchmark `DuplicateDetectorBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
