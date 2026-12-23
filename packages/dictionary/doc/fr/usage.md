<!-- phil-dev source-sha256=c8f228e0384e7e2c2b3016aa94c4949136985487180731daef6f077de61076c1 -->
# Utilisation

## Les entrées et leurs sources

Une `Entry` est un mot d'une langue tel qu'une source le décrit :

- son mot-vedette, et l'étiquette BCP 47 de sa langue, comme `fr` ou `fr-CA` ;
- un `Sense` ou plus, chacun avec une définition, une `PartOfSpeech` quand elle est connue (les étiquettes
  d'Universal Dependencies), des exemples, des synonymes et des antonymes ;
- sa prononciation, telle que sa source l'écrit, que vérifie `IpaValidator` quand elle se veut en API ;
- sa `Source` : le nom qu'affiche l'attribution, l'identifiant SPDX de la licence des données, et la page `http(s)`
  vers laquelle pointe l'attribution.

Les données sous CC BY-SA, comme celles du Wiktionnaire, ne s'affichent qu'avec leur attribution : une page qui
affiche une entrée montre sa source à côté. Deux homographes, comme « avocat » le juriste et « avocat » le fruit, sont
deux entrées du même mot-vedette.

## Chercher un mot

`Dictionary::lookUp($word, $language)` donne les entrées d'un mot, ou une liste vide.

- Les mots se comparent en Unicode NFC, sans espaces autour et la casse repliée : « ÉLAN » saisi avec un accent
  combinant trouve « élan », « STRASSE » trouve « straße ».
- L'étiquette de langue la plus précise qui a des entrées pour le mot répond : une recherche en `fr-CA` donne les
  entrées `fr-CA` quand il y en a, celles de `fr` sinon. Les étiquettes ignorent la casse.
- Une langue qui n'est pas une étiquette BCP 47 est refusée par `InvalidLexicalData`.

`InMemoryDictionary` garde les entrées qu'on lui donne : le glossaire d'un jeu, les termes d'un site, ou la doublure
de test d'un adaptateur.

## Le thésaurus

`Thesaurus::lookUp($word, $language)` donne une `ThesaurusEntry` par entrée qui a des synonymes ou des antonymes,
avec sa source. `DictionaryThesaurus` les lit dans les sens d'un `Dictionary`, pour qu'un seul import serve aux deux ;
un mot partagé par deux sens n'est offert qu'une fois.

## Vérifier l'orthographe

`SpellCheck::check($word, $language)` donne des `Suggestions` :

- `typed`, le mot tel que saisi, gardé tel quel ;
- `isKnown`, vrai quand le lexique du projet ou le correcteur connaît le mot ;
- `candidates`, les corrections à montrer à côté, la plus probable d'abord, cinq au plus par défaut ; aucune pour un
  mot connu.

Rien n'est remplacé : `choose()` donne le mot saisi, `choose($candidate)` la correction que l'auteur a choisie, et un
mot qui n'a pas été offert est refusé.

`WordListSpeller` lit des listes de mots avec leurs fréquences, par étiquette de langue. Les candidats d'un mot sont
les mots de la liste à deux modifications au plus — une insertion, une suppression, une substitution ou deux
caractères voisins inversés, comptées en caractères Unicode par `EditDistance` —, le plus proche d'abord, puis le plus
fréquent. Il compare chaque mot de la liste au mot saisi : il convient à un glossaire ou à quelques milliers de mots,
pas à une langue entière.

`ProjectLexicon` garde les mots qu'un projet accepte au-delà de son dictionnaire, dans toutes les langues : les noms
de son univers, de ses lieux et son jargon. Un mot du lexique est connu, comparé comme le dictionnaire compare les
mots, et rien n'est proposé à sa place.

```php
$lexicon = new ProjectLexicon('Élodie', 'Valombre');
$check = new SpellCheck($speller, $lexicon->with('Drakkar'), limit: 3);

$check->check('Élodie', 'fr')->isKnown; // true, though « mélodie » is one letter away
```

`HunspellSpeller` lit les dictionnaires Hunspell de langues entières, un par étiquette de langue ; voir plus bas.

Aucun des deux correcteurs ne propose quoi que ce soit pour un mot de plus de 64 caractères, plus long que tout mot d'une
langue naturelle : un jeton ou une adresse collés ne coûtent rien.

## Vérifier une prononciation

`IpaValidator::unexpectedSigns($transcription)` liste les signes que l'alphabet phonétique international (API)
n'écrit pas, dans l'ordre où ils viennent, en `UnexpectedSign` ; `IpaValidator::isValid()` reconnaît une
transcription qui n'en a aucun et n'est pas vide.

- Chaque signe vient dans sa `cluster`, le caractère que voit le lecteur, pour qu'une lettre soit surlignée avec ses
  diacritiques : dans `/drÃ́g/`, la grappe est « Ã́ » et le signe `A`, `U+0041`.
- `offset` compte les grappes qui le précèdent, à partir de zéro.
- `likelyIpa` nomme le signe de l'API qu'un signe du clavier remplace d'habitude : `ˈ` pour `'`, `ˌ` pour `,`, `ː`
  pour `:`.
- Un diacritique qui ouvre le texte ou suit une espace n'a pas de lettre à marquer, et il est nommé.
- Une lettre précomposée, comme « é » pour un ton haut, est vérifiée sous sa forme décomposée.

L'inventaire est explicite : les lettres, modificateurs, diacritiques, lettres de ton, délimiteurs (`/ /`, `[ ]`,
`( )`) et frontières (`.`, `|`, `‖`, `‿`) du tableau de l'API de 2020 et de ses extensions dans Unicode. Une
transcription qui n'est pas en UTF-8 est refusée avec `InvalidLexicalData`.

## Importer un lexique

`LexiconImport::read($lines)` et `LexiconImport::readFile($path)` lisent les mots d'un métier ou d'un univers de jeu,
un par ligne, chacun suivi au besoin d'une tabulation et de sa fréquence. Les lignes vides et celles qu'ouvre `#` sont
sautées, et la marque d'encodage qui ouvre le fichier est mise de côté.

Une ligne qui ne peut être prise n'arrête pas l'import : elle devient un `Rejection`, avec son numéro, son texte et
le motif, à montrer à la personne qui a fourni le fichier avant d'utiliser le reste. Une ligne est rejetée quand elle
n'est pas en UTF-8, qu'elle met des espaces ou des caractères de contrôle dans son mot, un mot de plus de 64
caractères, une fréquence qui n'est pas un nombre entier, plus de deux champs, ou un mot déjà listé — le rejet nomme
la ligne du premier.

L'`ImportedLexicon` donne les `frequencies`, pour un `WordListSpeller`, et `projectLexicon()`, pour un `SpellCheck`.

```php
$imported = LexiconImport::readFile('valombre.txt');
foreach ($imported->rejections as $rejection) {
    echo "{$rejection->line}: {$rejection->reason}\n";
}
$check = new SpellCheck($speller, $imported->projectLexicon());
```

## Les dictionnaires Hunspell

`HunspellDictionary::fromFiles($affixFile, $dictionaryFile)` lit les fichiers `.aff` et `.dic` d'une langue, comme
ceux que livrent LibreOffice et Firefox ; le site les fournit, sous leur propre licence. `HunspellSpeller` les prend
par étiquette de langue, pour qu'une recherche en `fr-CA` se replie sur le dictionnaire `fr`.

- Un mot est vérifié tel que saisi, puis en minuscules quand il ouvre une phrase ou est écrit en capitales :
  « Dragon » et « DRAGON » sont connus quand « dragon » l'est.
- Un mot est comparé en NFC d'Unicode, une fois ses caractères convertis par la table `ICONV` du dictionnaire :
  « don’t », avec une apostrophe typographique, est connu quand « don't » l'est.
- Un mot inconnu en entier est connu quand chacune de ses parties l'est, coupé là où le dit la table `BREAK`, à chaque
  trait d'union sans elle : « dit-il », « well-known ». Au-delà de dix coupures, il est inconnu.
- Les candidats sont d'abord les remplacements de la table REP du dictionnaire, puis les mots à une modification :
  deux caractères voisins inversés, un remplacé ou inséré parmi les caractères TRY, un supprimé. Ils sont écrits dans
  la casse du mot saisi, et un nom propre que le dictionnaire écrit avec une majuscule la garde.
- Un mot marqué NOSUGGEST, comme un mot grossier, est connu mais jamais proposé ; un mot marqué FORBIDDENWORD est
  inconnu.

Le sous-ensemble lu couvre les dictionnaires des langues courantes : `SET`, `FLAG` (un caractère, `long`, `num`,
`UTF-8`), `AF`, un préfixe et un suffixe par mot avec leur produit croisé (`PFX`, `SFX`), le préfixe permis par la racine ou
par le suffixe, comme les élisions du français (« j'aime »), `FULLSTRIP`, `ICONV`, `BREAK`, `TRY`, `REP`, `FORBIDDENWORD`, `NOSUGGEST`, `NEEDAFFIX` et `ONLYINCOMPOUND`. Les mots composés, deux suffixes sur un mot et la
morphologie ne sont pas lus : un mot qu'eux seuls forment est inconnu. Des fichiers qui ne sont pas dans l'encodage
que nomme leur `SET`, ou une ligne d'affixe illisible, sont refusés avec `InvalidLexicalData`.

## Les données du Wiktionnaire

`WiktextractImport` lit les données du Wiktionnaire qu'extrait [Wiktextract](https://github.com/tatuylonen/wiktextract),
un objet JSON par ligne, en entrées ; `read($lines)` et `readFile($path)` donnent un `ImportedEntries`, dont
`dictionary()` sert les recherches et le thésaurus.

- Chaque entrée porte sa propre `Source` : le nom qu'affiche l'attribution (`Wiktionary` par défaut), sa licence
  (`CC-BY-SA-4.0` par défaut) et la page du mot lui-même dans l'édition d'où vient l'extraction, comme
  `https://fr.wiktionary.org/wiki/avocat`. CC BY-SA demande cette attribution à côté du texte.
- Un sens prend sa propre glose, la dernière de ses `glosses`, ses exemples, synonymes et antonymes ; les synonymes
  et antonymes du mot entier rejoignent son premier sens. La classe grammaticale est convertie là où Universal
  Dependencies a une étiquette pour elle.
- La prononciation est la première transcription qu'`IpaValidator` trouve valide. Le Wiktionnaire français écrit la
  principale entre barres obliques inversées, `\a.vɔ.ka\` : elle est donnée entre barres obliques, `/a.vɔ.ka/`.
- Les langues à garder peuvent être nommées ; les entrées des autres sont sautées sans rejet.
- Une ligne qui n'est pas un objet JSON, n'a pas de `word` ou de `lang_code`, ou aucun sens avec une glose, devient un
  `Rejection`.

Le fichier est lu ligne par ligne, mais `read()` et `readFile()` gardent toutes les entrées : ils conviennent à un
extrait. Pour l'extraction d'une édition entière, des millions de sens, `stream($lines)` et `streamFile($path)` donnent
chaque `Entry` et chaque `Rejection` au fil de la lecture, à ranger par l'application :

```php
$import = new WiktextractImport('fr', ['fr'], sourceName: 'Wiktionnaire');
foreach ($import->streamFile('fr-extract.jsonl') as $item) {
    $item instanceof Entry ? $store->add($item) : $logger->notice($item->reason, ['line' => $item->line]);
}
```

Un extrait de quelques milliers de mots sert les recherches en mémoire :

```php
$import = new WiktextractImport('fr', ['fr'], sourceName: 'Wiktionnaire');
$imported = $import->readFile('justice.jsonl');
$entries = $imported->dictionary()->lookUp('avocat', 'fr-CA');
$entries[0]->source->url; // https://fr.wiktionary.org/wiki/avocat
```
