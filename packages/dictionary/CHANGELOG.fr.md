<!-- phil-dev source-sha256=d53c2bf84a792d330658a895df7e6e7de86d25ce2ec7a9bceb212e6a35baf7fc -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/dictionary` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.0-alpha.

### Ajouté

- Le port `Dictionary` et `InMemoryDictionary` : les entrées d'un mot, comparé en Unicode NFC, sans espaces autour et
  la casse repliée, depuis l'étiquette de langue la plus précise qui en a (`fr-CA`, sinon `fr`).
- `Entry`, `Sense` et `PartOfSpeech` : des sens avec leur définition, leur classe grammaticale, leurs exemples,
  synonymes et antonymes ; les homographes en plusieurs entrées ; une prononciation telle que sa source l'écrit.
- `Source` : le nom, la licence SPDX et la page `http(s)` des données, portés par chaque entrée pour son attribution.
- `LanguageTag` : les étiquettes BCP 47 vérifiées, et celles sur lesquelles une recherche se replie.
- Le port `Thesaurus` et `DictionaryThesaurus` : synonymes et antonymes lus dans les sens d'un dictionnaire, une
  réponse par entrée avec sa source.
- Le port `Speller` et `WordListSpeller` : des candidats à deux modifications au plus (`EditDistance`, la distance
  d'alignement optimal de chaînes en caractères Unicode), le plus proche puis le plus fréquent d'abord.
- `SpellCheck`, `Suggestions` et `ProjectLexicon` : le mot saisi gardé jusqu'à ce que l'auteur choisisse une
  correction ; les mots du projet acceptés tels qu'écrits.
- `IpaValidator` et `UnexpectedSign` : les signes d'une prononciation hors de l'API, chacun dans la grappe à
  surligner, avec le signe de l'API qu'un signe du clavier remplace sans doute.
- `Import\LexiconImport`, `Import\ImportedLexicon` et `Import\Rejection` : un lexique en texte brut, les lignes qu'il
  ne peut prendre mises de côté avec leur motif, pour un `WordListSpeller` et un `ProjectLexicon`.
- `Hunspell\HunspellDictionary` et `Hunspell\HunspellSpeller` : les dictionnaires Hunspell de langues entières, les
  mots vérifiés dans leurs variantes de casse, les candidats tirés de la table REP puis à une modification, écrits
  dans la casse du mot saisi ; NOSUGGEST et FORBIDDENWORD respectés ; les élisions qu'un suffixe permet, les caractères
  d'ICONV et les parties d'un mot coupé par BREAK lus.
- `Wiktextract\WiktextractImport` et `Wiktextract\ImportedEntries` : les données du Wiktionnaire extraites par
  Wiktextract, chaque entrée avec la page de son mot sous CC BY-SA 4.0, sa prononciation vérifiée en API, les lignes
  qui ne donnent pas d'entrée mises de côté avec leur motif ; d'un coup, ou une à la fois pour l'extraction d'une édition
  entière.
- `InvalidLexicalData` pour ce qui ne peut être pris tel quel.
- Les cibles de fuzz `dictionary-spelling`, `dictionary-ipa`, `dictionary-hunspell` et `dictionary-wiktextract`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
