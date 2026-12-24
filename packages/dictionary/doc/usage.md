# Usage

## Entries and their sources

An `Entry` is a word of a language as a source describes it:

- its headword, and the BCP 47 tag of its language, such as `fr` or `fr-CA`;
- one `Sense` or more, each with a definition, a `PartOfSpeech` when known (the Universal Dependencies tags),
  examples, synonyms and antonyms;
- how it is said, as its source writes it, which `IpaValidator` checks when it is meant as IPA;
- its `Source`: the name the attribution shows, the SPDX identifier of the data's licence, and the `http(s)` page
  the attribution links to.

Data under CC BY-SA, such as the Wiktionary's, may be shown only with its attribution: a page that shows an entry
shows its source beside it. Two homographs, such as « avocat » the lawyer and « avocat » the fruit, are two entries of
the same headword.

## Looking a word up

`Dictionary::lookUp($word, $language)` gives the entries of a word, or an empty list.

- Words are compared in Unicode NFC, trimmed and case-folded: « ÉLAN » typed with a combining accent finds « élan »,
  « STRASSE » finds « straße ».
- The most precise language tag that has entries for the word answers: a lookup in `fr-CA` gives the `fr-CA`
  entries when there are, the `fr` ones otherwise. Tags ignore case.
- A language that is not a BCP 47 tag is refused with `InvalidLexicalData`.

`InMemoryDictionary` holds the entries it is given: the glossary of a game, the terms of a site, or the test double
of an adapter.

## The thesaurus

`Thesaurus::lookUp($word, $language)` gives one `ThesaurusEntry` per entry that has synonyms or antonyms, with its
source. `DictionaryThesaurus` reads them from the senses of a `Dictionary`, so that one import serves both; a word
shared by two senses is offered once.

## Checking spelling

`SpellCheck::check($word, $language)` gives `Suggestions`:

- `typed`, the word as typed, kept as it is;
- `isKnown`, true when the project's lexicon or the speller knows the word;
- `candidates`, the corrections to show beside it, the likeliest first, five at most by default; none for a known
  word.

Nothing is replaced: `choose()` gives the typed word, `choose($candidate)` the correction the writer picked, and a
word that was not offered is refused.

`WordListSpeller` reads word lists with their frequencies, by language tag. The candidates of a word are the listed
words at most two edits away — an insertion, a deletion, a substitution or two adjacent characters swapped, counted
over Unicode characters by `EditDistance` —, the nearest first, then the most frequent. It compares every listed word
with the typed one: it suits a glossary or some thousands of words, not a whole language.

`ProjectLexicon` holds the words a project accepts beyond its dictionary, in every language: the names of its world,
its places and its jargon. A word of the lexicon is known, compared as the dictionary compares words, and nothing is
proposed in its place.

```php
$lexicon = new ProjectLexicon('Élodie', 'Valombre');
$check = new SpellCheck($speller, $lexicon->with('Drakkar'), limit: 3);

$check->check('Élodie', 'fr')->isKnown; // true, though « mélodie » is one letter away
```

`HunspellSpeller` reads the Hunspell dictionaries of whole languages, one per language tag; see below.

Neither speller proposes anything for a word of more than 64 characters, longer than any word of a natural language: a
pasted token or address costs nothing.

## Checking a pronunciation

`IpaValidator::unexpectedSigns($transcription)` lists the signs the International Phonetic Alphabet does not write,
in the order they appear, as `UnexpectedSign`s; `IpaValidator::isValid()` tells a transcription that has none and is
not blank.

- Each sign comes within its `cluster`, the character a reader sees, so that a letter is highlighted with its
  diacritics: in `/drÃ́g/`, the cluster is « Ã́ » and the sign `A`, `U+0041`.
- `offset` counts the clusters before it, from zero.
- `likelyIpa` names the IPA sign a keyboard sign usually stands for: `ˈ` for `'`, `ˌ` for `,`, `ː` for `:`.
- A diacritic that opens the text or follows a space has no letter to mark, and is named.
- A precomposed letter, such as « é » for a high tone, is checked in its decomposed form.

The inventory is explicit: the letters, modifiers, diacritics, tone letters, delimiters (`/ /`, `[ ]`, `( )`) and
boundaries (`.`, `|`, `‖`, `‿`) of the 2020 IPA chart and its Unicode extensions. A transcription that is not UTF-8
is refused with `InvalidLexicalData`.

## Importing a lexicon

`LexiconImport::read($lines)` and `LexiconImport::readFile($path)` read the words of a trade or of a game world, one
per line, each optionally followed by a tab and how often it occurs. Blank lines and lines opened by `#` are skipped,
and the mark of an encoding that opens the file is set aside.

A line that cannot be taken does not stop the import: it becomes a `Rejection`, with its number, its text and the
reason, to show the person who supplied the file before the rest is used. A line is rejected when it is not UTF-8,
holds spaces or control characters in its word, a word longer than 64 characters, a frequency that is not a whole
number, more than two fields, or a word already listed — the rejection names the line of the first.

The `ImportedLexicon` gives the `frequencies`, for a `WordListSpeller`, and `projectLexicon()`, for a `SpellCheck`.

```php
$imported = LexiconImport::readFile('valombre.txt');
foreach ($imported->rejections as $rejection) {
    echo "{$rejection->line}: {$rejection->reason}\n";
}
$check = new SpellCheck($speller, $imported->projectLexicon());
```

## Hunspell dictionaries

`HunspellDictionary::fromFiles($affixFile, $dictionaryFile)` reads the `.aff` and `.dic` files of a language, such as
those LibreOffice and Firefox ship; the site supplies them, under their own licence. `HunspellSpeller` takes them by
language tag, so that a lookup in `fr-CA` falls back to the `fr` dictionary.

- A word is checked as typed, then in lower case when it opens a sentence or is written in capitals: « Dragon » and
  « DRAGON » are known when « dragon » is.
- A word is compared in Unicode NFC, once its characters are converted by the `ICONV` table of the dictionary: « don’t »
  with a typographic apostrophe is known when « don't » is.
- A word unknown as a whole is known when each of its parts is, cut where the `BREAK` table says, at each hyphen without
  one: « dit-il », « well-known ». Past ten cuts, it is unknown.
- The candidates are the replacements of the dictionary's REP table first, then the words one edit away: two
  adjacent characters swapped, one replaced or inserted from the TRY characters, one deleted. They are written in the
  case of the typed word, and a proper noun the dictionary capitalizes keeps its capital.
- A word marked NOSUGGEST, such as a vulgar word, is known but never proposed; a word marked FORBIDDENWORD is unknown.

The subset read covers the dictionaries of the common languages: `SET`, `FLAG` (one character, `long`, `num`,
`UTF-8`), `AF`, one prefix and one suffix per word with their cross product (`PFX`, `SFX`), the prefix allowed by the stem or by
the suffix, as the elisions of French are (« j'aime »), `FULLSTRIP`, `ICONV`, `BREAK`, `TRY`, `REP`, `FORBIDDENWORD`, `NOSUGGEST`, `NEEDAFFIX` and `ONLYINCOMPOUND`. Compounding, two suffixes on one word and morphology
are not read: a word they alone form is unknown. Files that are not in the encoding their `SET` names, or an affix
line that cannot be read, are refused with `InvalidLexicalData`.

## Wiktionary data

`WiktextractImport` reads the Wiktionary data that [Wiktextract](https://github.com/tatuylonen/wiktextract) extracts,
one JSON object per line, into entries; `read($lines)` and `readFile($path)` give an `ImportedEntries`, whose
`dictionary()` serves lookups and the thesaurus.

- Every entry carries its own `Source`: the name the attribution shows (`Wiktionary` by default), its licence
  (`CC-BY-SA-4.0` by default) and the page of the very word on the edition the dump comes from, such as
  `https://fr.wiktionary.org/wiki/avocat`. CC BY-SA asks for that attribution beside the text.
- A sense takes its own gloss, the last of its `glosses`, its examples, synonyms and antonyms; the synonyms and
  antonyms of the whole word join its first sense. The part of speech is mapped where Universal Dependencies has
  one tag for it.
- The pronunciation is the first transcription that `IpaValidator` finds valid. The French Wiktionary writes the main one
  between backslashes, `\a.vɔ.ka\`: it is given between slashes, `/a.vɔ.ka/`.
- The languages to keep may be named; entries of the others are skipped without a rejection.
- A line that is not a JSON object, has no `word` or `lang_code`, or no sense with a gloss, becomes a `Rejection`.

The file is read one line at a time, but `read()` and `readFile()` keep every entry: they suit an extract. For the dump of
a whole edition, millions of senses, `stream($lines)` and `streamFile($path)` give each `Entry` and each `Rejection` as
it is read, for the application to store:

```php
$import = new WiktextractImport('fr', ['fr'], sourceName: 'Wiktionnaire');
foreach ($import->streamFile('fr-extract.jsonl') as $item) {
    $item instanceof Entry ? $store->add($item) : $logger->notice($item->reason, ['line' => $item->line]);
}
```

An extract of some thousands of words serves lookups from memory:

```php
$import = new WiktextractImport('fr', ['fr'], sourceName: 'Wiktionnaire');
$imported = $import->readFile('justice.jsonl');
$entries = $imported->dictionary()->lookUp('avocat', 'fr-CA');
$entries[0]->source->url; // https://fr.wiktionary.org/wiki/avocat
```
