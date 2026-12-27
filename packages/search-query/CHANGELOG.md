# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/search-query` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.0-alpha.

### Added

- `QueryParser`: the words, phrases, exclusions and filters of a typed text, within the bounds of `ParserLimits`. No
  text throws: what cannot be read is left out, and the rest is kept.
- `Syntax` and `Field`: the fields an application declares, of six kinds (text, choice, flag, number, date, path), with
  names and spellings in several languages, and options given once.
- `Query::selection()`: all these values, at least one of those, none of the others, for each field.
- Labels between brackets, off by default: `[draft]`, `[status=ready]`, `[level>5]`.
- `Problem`: what could not be read, its place in characters and in UTF-16 units, and its message in English and French.
  A query has 20 at most, and the first five unknown names are compared with the fields to suggest one.
- `Query::with()`, `Query::without()` and a query written back as text, for links that add or remove a filter.
- Accents written in one code point or in two are the same (NFC), in what is typed and in the names and choices declared,
  with `symfony/polyfill-intl-normalizer`. The place of a problem stays that of the typed text.
- The fuzz target `search-query`: any bytes, with and without labels, accents composed or not, and each query written and
  read again.
