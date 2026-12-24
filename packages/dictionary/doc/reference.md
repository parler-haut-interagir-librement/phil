# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Dictionary` | The port behind which a dictionary is read: the entries of a word in a language. |
| `InMemoryDictionary` | A dictionary of the entries it is given. |
| `Entry` | A word of a language as a source describes it: its senses, its pronunciation and its source. |
| `Sense` | One meaning of a word: its definition, grammatical class, examples, synonyms and antonyms. |
| `PartOfSpeech` | The grammatical class of a sense, as the Universal Dependencies tags name them. |
| `Source` | Where an answer comes from and under which licence, for its attribution. |
| `LanguageTag` | Checks a BCP 47 tag and gives the tags a lookup falls back to. |
| `Thesaurus` | The port behind which a thesaurus is read. |
| `ThesaurusEntry` | The synonyms and antonyms of a headword, with their source. |
| `DictionaryThesaurus` | A thesaurus read from the senses of a dictionary. |
| `Speller` | The port behind which spelling is checked: whether a word is known, and its candidates. |
| `WordListSpeller` | A speller over word lists with their frequencies. |
| `EditDistance` | The number of edits between two words, over Unicode characters. |
| `SpellCheck` | Checks a word against a speller and the project's lexicon. |
| `Suggestions` | The typed word, whether it is known, and the corrections to choose from. |
| `ProjectLexicon` | The words a project accepts beyond its dictionary. |
| `IpaValidator` | Finds the signs of a pronunciation that the IPA does not write. |
| `UnexpectedSign` | A sign outside the IPA, within the cluster to highlight, with the IPA sign it likely stands for. |
| `Import\LexiconImport` | Reads a lexicon in plain text, setting aside the lines it cannot take. |
| `Import\ImportedLexicon` | The words of a lexicon with their frequencies, and the lines left out. |
| `Import\Rejection` | A line an import left out: its number, its text and the reason. |
| `Hunspell\HunspellDictionary` | A Hunspell dictionary read from its `.aff` and `.dic` files. |
| `Hunspell\HunspellSpeller` | A speller over Hunspell dictionaries, one per language. |
| `Wiktextract\WiktextractImport` | Reads Wiktextract's Wiktionary data into entries that carry their own attribution. |
| `Wiktextract\ImportedEntries` | The entries of a Wiktextract dump, and the lines left out. |
| `InvalidLexicalData` | An entry, a source, a language tag, a word list, a pronunciation, a file or a choice that cannot be taken as given. |
