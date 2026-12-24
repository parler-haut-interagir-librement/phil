<!-- phil-dev source-sha256=6acade7e794e7102e33f7545b6371c189138ac58dcb2254c3128c926cac54fcd -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Lire les définitions d'une autre source | Implémentez `Dictionary`, en donnant à chaque `Entry` sa `Source` et sa licence |
| Lire les synonymes d'une autre source | Implémentez `Thesaurus`, ou passez votre `Dictionary` à `DictionaryThesaurus` |
| Vérifier l'orthographe avec un autre moteur | Implémentez `Speller` et passez-le à `SpellCheck` ; ne rendez jamais le mot lui-même parmi ses candidats |
| Accepter les mots d'un projet | Passez un `ProjectLexicon` à `SpellCheck`, ou le `projectLexicon()` d'un `LexiconImport` |
| Vérifier l'orthographe d'une langue entière | Passez des `HunspellDictionary`, par étiquette de langue, à `HunspellSpeller` |
| Attribuer autrement les données importées du Wiktionnaire | Donnez à `WiktextractImport` le nom de source et la licence SPDX qu'affiche l'attribution |
