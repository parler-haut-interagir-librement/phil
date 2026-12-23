# phil/dictionary

**A dictionary, a thesaurus and spelling suggestions behind ports, each answer with its source and licence.**

phil/dictionary is a plain PHP library.

The definition of a word, its synonyms and the corrections of a typo come from whatever source a site chooses —
the glossary of a game, data imported from the Wiktionary by Wiktextract, Hunspell dictionaries, a remote service —
behind three ports: `Dictionary`,
`Thesaurus` and `Speller`. Every entry carries its source and the licence of its data, so a page can show the
attribution that CC BY-SA requires.

A spell check never corrects: it keeps the word as typed and shows the plausible corrections beside it, until the
writer picks one. The names of a game world, kept in the project's own lexicon, stay as written, even when a common
word is one letter away.

## Status

| Part | State |
|---|---|
| The `Dictionary`, `Thesaurus` and `Speller` ports | Implemented |
| Entries with their senses, grammatical classes, examples, pronunciation, source and licence | Implemented |
| A dictionary in memory, falling back from `fr-CA` to `fr` | Implemented |
| A thesaurus read from the dictionary's senses | Implemented |
| Spelling suggestions from word lists, the typed word kept until a correction is chosen | Implemented |
| The project's own lexicon, accepted as written | Implemented |
| A pronunciation checked as IPA, each stray sign shown within its letter | Implemented |
| A lexicon imported from a file, with the lines it rejects | Implemented |
| Hunspell dictionaries for spelling | Implemented |
| Wiktionary data imported by Wiktextract, with its licence on every answer | Implemented |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Entries and their sources, looking a word up, the thesaurus, checking spelling and pronunciation, importing a lexicon, Hunspell and Wiktionary data. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/dictionary
```

```php
use Phil\Dictionary\{Entry, InMemoryDictionary, ProjectLexicon, Sense, Source, SpellCheck, WordListSpeller};

$glossary = new Source('Glossary of the game', 'CC-BY-4.0', 'https://example.org/glossary');
$dictionary = new InMemoryDictionary(
    new Entry('dragon', 'en', [new Sense('A winged, fire-breathing reptile.', synonyms: ['wyrm'])], $glossary),
);
$entries = $dictionary->lookUp('Dragon', 'en-CA'); // the entry above, with its source

$check = new SpellCheck(new WordListSpeller(['en' => ['dragon' => 30, 'wagon' => 12]]), new ProjectLexicon('Valombre'));
$suggestions = $check->check('dargon', 'en'); // 'dargon' kept, ['dragon', 'wagon'] beside it
$word = $suggestions->choose('dragon');      // replaced only when the writer chooses
```

## Requirements

PHP 8.5 or later, with the `ctype`, `intl` and `mbstring` extensions.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
