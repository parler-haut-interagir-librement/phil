# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/dictionary` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.0-alpha.

### Added

- The `Dictionary` port and `InMemoryDictionary`: the entries of a word, compared in Unicode NFC, trimmed and
  case-folded, from the most precise language tag that has them (`fr-CA`, else `fr`).
- `Entry`, `Sense` and `PartOfSpeech`: senses with their definition, grammatical class, examples, synonyms and
  antonyms; homographs as several entries; a pronunciation as its source writes it.
- `Source`: the name, SPDX licence and `http(s)` page of the data, carried by every entry for its attribution.
- `LanguageTag`: BCP 47 tags checked, and the tags a lookup falls back to.
- The `Thesaurus` port and `DictionaryThesaurus`: synonyms and antonyms read from a dictionary's senses, one answer
  per entry with its source.
- The `Speller` port and `WordListSpeller`: candidates at most two edits away (`EditDistance`, the optimal string
  alignment distance over Unicode characters), the nearest then the most frequent first.
- `SpellCheck`, `Suggestions` and `ProjectLexicon`: the typed word kept until the writer chooses a correction; the
  words of the project accepted as written.
- `IpaValidator` and `UnexpectedSign`: the signs of a pronunciation outside the IPA, each within the cluster to
  highlight, with the IPA sign a keyboard sign likely stands for.
- `Import\LexiconImport`, `Import\ImportedLexicon` and `Import\Rejection`: a lexicon in plain text, with the lines
  it cannot take set aside with their reason, for a `WordListSpeller` and a `ProjectLexicon`.
- `Hunspell\HunspellDictionary` and `Hunspell\HunspellSpeller`: Hunspell dictionaries for whole languages, words
  checked in their case variants, candidates from the REP table then one edit away, written in the case of the
  typed word; NOSUGGEST and FORBIDDENWORD honoured; the elisions a suffix allows, the characters of ICONV and the parts
  of a word cut by BREAK read.
- `Wiktextract\WiktextractImport` and `Wiktextract\ImportedEntries`: Wiktionary data extracted by Wiktextract, each
  entry with the page of its word under CC BY-SA 4.0, its pronunciation checked as IPA, lines that give no entry set
  aside with their reason; all at once, or one at a time for the dump of a whole edition.
- `InvalidLexicalData` for what cannot be taken as given.
- The fuzz targets `dictionary-spelling`, `dictionary-ipa`, `dictionary-hunspell` and `dictionary-wiktextract`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
