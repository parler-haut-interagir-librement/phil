<!-- phil-dev source-sha256=08d32b63155f36cdd6a4c2c9f6bad558eb3e4ce6cd067d1182c5486d3e71c616 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Dictionary` | Le port derrière lequel se lit un dictionnaire : les entrées d'un mot dans une langue. |
| `InMemoryDictionary` | Un dictionnaire des entrées qu'on lui donne. |
| `Entry` | Un mot d'une langue tel qu'une source le décrit : ses sens, sa prononciation et sa source. |
| `Sense` | Un sens d'un mot : sa définition, sa classe grammaticale, ses exemples, synonymes et antonymes. |
| `PartOfSpeech` | La classe grammaticale d'un sens, nommée comme les étiquettes d'Universal Dependencies. |
| `Source` | D'où vient une réponse et sous quelle licence, pour son attribution. |
| `LanguageTag` | Vérifie une étiquette BCP 47 et donne les étiquettes sur lesquelles une recherche se replie. |
| `Thesaurus` | Le port derrière lequel se lit un thésaurus. |
| `ThesaurusEntry` | Les synonymes et antonymes d'un mot-vedette, avec leur source. |
| `DictionaryThesaurus` | Un thésaurus lu dans les sens d'un dictionnaire. |
| `Speller` | Le port derrière lequel se vérifie l'orthographe : si un mot est connu, et ses candidats. |
| `WordListSpeller` | Un correcteur sur des listes de mots avec leurs fréquences. |
| `EditDistance` | Le nombre de modifications entre deux mots, en caractères Unicode. |
| `SpellCheck` | Vérifie un mot auprès d'un correcteur et du lexique du projet. |
| `Suggestions` | Le mot saisi, s'il est connu, et les corrections parmi lesquelles choisir. |
| `ProjectLexicon` | Les mots qu'un projet accepte au-delà de son dictionnaire. |
| `IpaValidator` | Trouve les signes d'une prononciation que l'API n'écrit pas. |
| `UnexpectedSign` | Un signe hors de l'API, dans la grappe à surligner, avec le signe de l'API qu'il remplace sans doute. |
| `Import\LexiconImport` | Lit un lexique en texte brut, en mettant de côté les lignes qu'il ne peut prendre. |
| `Import\ImportedLexicon` | Les mots d'un lexique avec leurs fréquences, et les lignes laissées de côté. |
| `Import\Rejection` | Une ligne qu'un import a laissée de côté : son numéro, son texte et le motif. |
| `Hunspell\HunspellDictionary` | Un dictionnaire Hunspell lu dans ses fichiers `.aff` et `.dic`. |
| `Hunspell\HunspellSpeller` | Un correcteur sur des dictionnaires Hunspell, un par langue. |
| `Wiktextract\WiktextractImport` | Lit les données du Wiktionnaire de Wiktextract en entrées qui portent leur propre attribution. |
| `Wiktextract\ImportedEntries` | Les entrées d'une extraction de Wiktextract, et les lignes laissées de côté. |
| `InvalidLexicalData` | Une entrée, une source, une étiquette de langue, une liste de mots, une prononciation, un fichier ou un choix qui ne peut être pris tel quel. |
