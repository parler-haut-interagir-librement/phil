<!-- phil-dev source-sha256=1891791e34d8c3e40b29833378f5c707b833b3a6c4a4657821a247ebf0fd8a42 -->
# Glossaire

Un `Glossary\Glossary` contient les `Term` d'une paire de langues.

```php
$glossary = new Glossary(LanguageTag::of('en'), LanguageTag::of('fr'), [
    new Term('hit points', ['points de vie', 'PV'], forbidden: ['vie']),
    new Term('Dungeon Master'),                                  // kept as it is
    new Term('Gnome', ['Gnome'], caseSensitive: true, note: 'The people, not the garden ornament.'),
]);
```

| Terme | Sens |
|---|---|
| `source` | Le terme dans la langue source, espaces normalisées |
| `translations` | Les traductions permises ; aucune quand le terme est conservé tel quel, comme un nom ou une marque |
| `forbidden` | Les traductions refusées |
| `caseSensitive` | Si la casse compte, dans la source comme dans la cible |
| `note` | Une note pour les traducteurs |
| `forms` | Les formes fléchies du terme : `hit point` pour `hit points` |
| `translationForms` | Les formes fléchies de ses traductions (`point de vie` pour `points de vie`), ou du terme quand il est conservé |

## Trouver des termes

`find($source)` donne les `TermHit` d'une source, dans l'ordre de lecture : le terme, les mots tels qu'écrits, et leur
position en caractères dans le texte brut. Les termes correspondent en mots entiers (jamais à l'intérieur d'un mot plus
long) et littéralement, sans égard à la casse sauf si le terme le précise. Quand deux termes se chevauchent, le plus
long l'emporte : `hit points` avant `hit`.

## Vérifier une cible

`check($source, $target)` donne les `TermIssue` d'une cible :

| Sorte | Quand |
|---|---|
| `missing` | La cible contient les traductions permises (ou le terme conservé) moins de fois que la source ne contient le terme ; le problème indique combien de chacun |
| `forbidden` | La cible contient une traduction refusée hors d'une traduction permise : `vie` est refusé alors que `points de vie` est permis |

Seuls les termes de la source sont vérifiés.

## Formes fléchies

Un terme et ses traductions changent dans une phrase : un point de vie, deux points de vie. Les formes d'un terme sont
trouvées comme le terme lui-même, et les formes de ses traductions comptent comme ses traductions :

```php
$term = new Term('hit points', ['points de vie'], forms: ['hit point'], translationForms: ['point de vie']);

$term->variants();   // ['hit points', 'hit point'] — what find() looks for
$term->accepted();   // ['points de vie', 'point de vie'] — what check() counts
```

Les formes égales au terme ou à une traduction sont omises, et les doublons gardés une fois.

Un `Inflector` produit les formes à leur place : quand on lui en donne un, le glossaire ajoute les formes qu'il donne
pour chaque terme, dans la langue source, et pour chaque traduction, dans la langue cible ;
`$term->inflected($inflector, $source, $target)` fait de même pour un seul terme. `RegularPlurals` donne le pluriel
en anglais et en français, variantes régionales comprises, par les fléchisseurs de `symfony/string` :

| Langue | Règle | Exemples |
|---|---|---|
| Anglais | Le dernier mot, tous les pluriels que donne le fléchisseur, irréguliers compris | `hit point`, `hit points` ; `box`, `boxes` ; `mouse`, `mice` ; `dwarf`, `dwarfs` et `dwarves` |
| Français | Chaque mot avant la première préposition : inchangé après `s`, `x`, `z` ; `-aux` pour `-al` et neuf noms en `-ail` ; `-x` après `au`, `eu` et sept noms en `-ou` ; `-s` sinon, et pour `bal`, `bleu`, `festival`, `landau`, `pneu` et semblables | `point de vie`, `points de vie` ; `épée longue`, `épées longues` ; `cheval`, `chevaux` ; `travail`, `travaux` |

Les fléchisseurs se trompent sur quelques pluriels, que la classe écrit elle-même : le fléchisseur anglais propose
`-ves` à côté de `-fs` pour tout mot en `-f`, gardé seulement pour les noms qui le prennent (`dwarves`, `wolves`, mais
`beliefs` seul) ; il donne `-men` aux mots en `-man` qui ne sont pas des hommes, et `-i` aux mots en `-us` qui ne sont
pas latins (`humans`, `talismans`, `viruses`, `bonuses` sont écrits dans la classe) ; et un mot qu'il ne connaît pas qui
finit par `s`, `x`, `z`, `ch` ou `sh` prend `-es` : `lens`, `lenses`. En français, `régal` donne `régals`. Un mot en
minuscules donne son pluriel en minuscules ; un mot écrit autrement garde sa casse quand son pluriel ne fait qu'ajouter
une fin (`NPC`, `NPCs` ; `Box`, `Boxes`), et s'écrit en capitales, ou avec une capitale initiale, quand le pluriel le
change : `MAN`, `MEN` ; `Mouse`, `Mice`.

Les mots qui contiennent un chiffre ou une apostrophe sont laissés tels quels, et les autres langues ne reçoivent
aucune forme. Les autres pluriels irréguliers (`œil`) et les autres flexions (genres, cas, conjugaisons) vont dans les
formes du terme, ou dans un fléchisseur de l'application.

```php
$glossary = new Glossary(LanguageTag::of('en'), LanguageTag::of('fr-CA'), $terms, new RegularPlurals());
```

## Échange

Un glossaire part et arrive en TBX : voir [TMX et TBX](tmx-and-tbx.md).
