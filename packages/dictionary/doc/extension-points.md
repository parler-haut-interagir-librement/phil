# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Read definitions from another source | Implement `Dictionary`, giving each `Entry` its `Source` and licence |
| Read synonyms from another source | Implement `Thesaurus`, or pass your `Dictionary` to `DictionaryThesaurus` |
| Check spelling with another engine | Implement `Speller`, and pass it to `SpellCheck`; never return the word itself among its candidates |
| Accept the words of a project | Pass a `ProjectLexicon` to `SpellCheck`, or the `projectLexicon()` of a `LexiconImport` |
| Check spelling over a whole language | Pass `HunspellDictionary` instances, by language tag, to `HunspellSpeller` |
| Attribute imported Wiktionary data otherwise | Give `WiktextractImport` the source name and SPDX licence the attribution shows |
