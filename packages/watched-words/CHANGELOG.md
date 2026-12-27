# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/watched-words` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `Evasion::$spacedLetters`, off by default, reads the words spelled out one letter at a time, with spaces or dots
  between the letters: `f u c k` and `f.u.c.k` match an entry `fuck`. `Evasion::all()` leaves it off too. The codec
  writes it only when it is on, and reads the lists stored without it.

## 0.1.2-alpha - 2026-12-22

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-29

### Added

- `Scanner`: a watch list compiled once, texts of up to 100,000 bytes by default scanned for whole words and phrases
  looked up by their folded letters, wildcard words tried on the words holding their letters, regular expressions run
  on the text as typed, at most 1,000 hits by default; `Scanner::test()` for a draft entry on a sample text.
- `WatchedWord`: an entry with its identifier, a words pattern of up to eight words and four stars per word or a regular
  expression of up to 500 bytes checked to compile and not to match an empty text, its action, its argument — a
  replacement, an address normalised by `phil/url`, or a tag — and its case.
- `WatchList`: up to 10,000 entries with unique identifiers, up to 10,000 allowed words that drop the hits inside them,
  and the evasion settings.
- `Evasion`: leetspeak, repeated letters and Cyrillic or Greek lookalike letters seen through, on by default, besides
  case, compatibility forms, accents and invisible format characters, always folded.
- `Action` and `PatternKind`: the seven actions and the two kinds of pattern, as values fit for a database column.
- `ScanResult`, `Hit`, `Outcome` and `Segment`: the hits in the order of the text, the outcome of the text (block, then
  hold or an incomplete scan, then publish), its flags and tags, and its rewritten form as plain and link segments.
- `JsonCodec`: watch lists as versioned JSON, every field checked, within a size limit.
- The exceptions `WatchedWordsExceptionInterface`, `InvalidInput` and `InvalidEncoding`.
- The fuzz target of the scanner and the codec, and the benchmark of scanning, compiling and decoding.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
