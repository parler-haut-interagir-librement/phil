<!-- phil-dev source-sha256=506bf5c1a8fcba91ad48bfd509fed4086072de98872c1b054852e9c1bbf7df8e -->
# phil/dictionary

**Dictionnaire, thésaurus et suggestions d'orthographe derrière des ports ; chaque réponse a sa source et sa licence.**

phil/dictionary est une bibliothèque PHP.

La définition d'un mot, ses synonymes et les corrections d'une coquille viennent de la source que choisit le site —
le glossaire d'un jeu, des données importées du Wiktionnaire par Wiktextract, des dictionnaires Hunspell, un service
distant — derrière trois ports :
`Dictionary`, `Thesaurus` et `Speller`. Chaque entrée porte sa source et la licence de ses données, pour qu'une page
affiche l'attribution qu'exige CC BY-SA.

Une vérification d'orthographe ne corrige jamais : elle garde le mot tel que saisi et montre à côté les corrections
plausibles, jusqu'à ce que l'auteur en choisisse une. Les noms d'un univers de jeu, gardés dans le lexique propre au
projet, restent tels qu'écrits, même quand un mot courant n'en diffère que d'une lettre.

## État

| Partie | État |
|---|---|
| Les ports `Dictionary`, `Thesaurus` et `Speller` | Implémenté |
| Des entrées avec leurs sens, classes grammaticales, exemples, prononciation, source et licence | Implémenté |
| Un dictionnaire en mémoire, qui se replie de `fr-CA` sur `fr` | Implémenté |
| Un thésaurus lu dans les sens du dictionnaire | Implémenté |
| Des suggestions d'orthographe tirées de listes de mots, le mot saisi gardé jusqu'au choix d'une correction | Implémenté |
| Le lexique propre au projet, accepté tel qu'écrit | Implémenté |
| Une prononciation vérifiée en API (alphabet phonétique international), chaque signe égaré montré dans sa lettre | Implémenté |
| Un lexique importé d'un fichier, avec les lignes qu'il rejette | Implémenté |
| Les dictionnaires Hunspell pour l'orthographe | Implémenté |
| Les données du Wiktionnaire importées par Wiktextract, avec leur licence dans chaque réponse | Implémenté |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Utilisation](doc/fr/usage.md) | Les entrées et leurs sources, chercher un mot, le thésaurus, vérifier l'orthographe et la prononciation, importer un lexique, Hunspell et les données du Wiktionnaire. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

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

## Prérequis

PHP 8.5 ou une version plus récente, avec les extensions `ctype`, `intl` et `mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
