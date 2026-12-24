<!-- phil-dev source-sha256=a9a553b2c394914fac577c1d6813944987fa4f7faf11984cd9e47aeb5c2ac17f -->
# L'analyseur

Les lecteurs sont écrits sur un seul analyseur, à la manière d'un analyseur lexical écrit à la main : un curseur qui
avance dans le texte et des règles qui reconnaissent chacune un type de jeton, sans expressions régulières là où un
curseur peut faire le travail.

## Le curseur

`Lexer\Cursor` lit un texte octet par octet ; les caractères de chaque syntaxe sont en ASCII, et les méthodes qui
consomment des suites consomment en entier un caractère de plusieurs octets.

| Méthode | Ce qu'elle fait |
|---|---|
| `current()`, `peek($offset)` | L'octet à la position, ou à un décalage (négatif pour regarder en arrière) ; `''` hors du texte |
| `comesNext($text)` | Si le texte à la position commence par celui-ci |
| `consume($text)` | Avance au-delà du texte quand il vient ensuite |
| `consumeWhile($characters)`, `consumeUntil($characters)` | La suite d'octets parmi les caractères, ou hors d'eux, consommée |
| `consumeThrough($delimiter)` | Le texte jusqu'à un délimiteur, consommé avec lui ; `null`, sans rien consommer, s'il ne vient jamais |
| `advance($length)`, `rest()` | Des octets, ou tout ce qui reste, consommés |
| `position()`, `moveTo($position)` | Où est le curseur ; comment une règle qui ne correspond pas rend le texte |

`Lexer\Slugger` produit les ancres d'un document, uniques, comme GitHub les écrit ; il se souvient du suffixe atteint
par chaque texte, pour que de nombreux titres au même texte prennent chacun un temps constant.

## Deux passes

Le Markdown se lit en deux passes, pour qu'une référence de lien, une note de bas de page ou une variable puisse être
définie après le texte qui l'utilise.

1. **Les blocs.** `BlockParser` lit les lignes. Un conteneur rassemble ses lignes (celles d'une citation sans leur
   `>`, celles d'un élément de liste sans leur indentation, celles entre `{{` et `}}`) et les lit comme un document à
   part. Chaque bloc est un bloc UJO dont le contenu en ligne n'est pas encore lu : un `Inline` de morceaux de
   Markdown.
2. **Le contenu en ligne.** `Resolver` lit chaque `Inline` avec `InlineParser`, coupe les paragraphes autour de leurs
   images, donne leurs ancres aux titres, et ajoute à la fin les notes de bas de page référencées.

`InlineParser` fait l'analyse lexicale avec une règle par type de jeton, chacune déclenchée par ses propres
caractères ; le texte entre les jetons est échappé. Les suites de délimiteurs de l'emphase sont gardées comme jetons,
puis appariées comme CommonMark les apparie : à partir du premier fermant, avec l'ouvrant le plus proche du même
caractère.

| Règle | Commence par | Reconnaît |
|---|---|---|
| `EscapeRule` | `\` | un caractère de ponctuation échappé, un saut de ligne |
| `EntityRule` | `&` | une entité HTML |
| `CodeSpanRule` | `` ` `` | un segment de code |
| `AngleRule` | `<` | un lien automatique, ou du HTML brut |
| `LinkRule` | `[`, `!` | un lien, une image, une référence de note de bas de page |
| `BareLinkRule` | `h`, `w` | une adresse sans crochets |
| `DelimiterRule` | `*`, `_`, `~`, `=` ; `^` pour un dialecte qui l'ajoute | une suite de délimiteurs, et si elle ouvre ou ferme |

Les règles d'un `MarkdownDialect` viennent après celles-ci, sur leurs propres caractères : voir
[Points d'extension](extension-points.md#dialectes-de-markdown).

Le BBCode se lit aussi en deux passes. `Reader\BBCode\Parser` analyse les balises avec le curseur et en fait un arbre,
en fermant ce qui reste ouvert ; `Builder` fait de l'arbre des blocs UJO dont le contenu en ligne est déjà du HTML, et
le `Resolver` du lecteur Markdown coupe les paragraphes autour des images, donne leurs ancres aux titres et ajoute les
notes de bas de page. Les encadrés, les blocs de statistiques et les styles de page sont ceux du lecteur Markdown,
produits par son `Curly`. Voir [BBCode](bbcode.md).

Les wikis partagent un seul lecteur, `Reader\Wiki`, auquel chaque wiki donne sa syntaxe. `Containers` place en une
passe les balises des conteneurs sur des lignes à elles ; `Engine` lit les lignes et en fait des blocs (les conteneurs
et les balises de pages qu'il connaît, les autres blocs demandés à la syntaxe du wiki, les paragraphes) ; `Spans` lit
le texte en ligne avec le curseur, les caractères du wiki étant reconnus par sa syntaxe, et les marques d'emphase
appariées au fil de la lecture. Le `Resolver` du lecteur Markdown place ensuite les images, donne leurs ancres aux
titres et ajoute les notes de bas de page. Voir [Les wikis](wikis.md). Le lecteur HTML parcourt l'arbre que construit
l'analyseur HTML5 de PHP ; voir [HTML](html.md).

## Limites

Un texte venu de n'importe qui se lit en un temps linéaire dans sa longueur. Les conteneurs s'imbriquent sur cinq
niveaux, les crochets d'un lien sur 32, les parenthèses d'une adresse sur 32 et les segments `{{ }}` sur 8 ; plus
profond, les marqueurs sont du texte. Comme dans CommonMark, la recherche d'un ouvrant qui a échoué n'est pas refaite
sous le fermant pour lequel elle a échoué. La deuxième passe remplace les marques d'images en coupant le HTML une seule
fois, et ajoute les notes de bas de page en une seule passe sur elles. Les balises BBCode s'imbriquent sur 32 niveaux ;
ses limites sont dans [BBCode](bbcode.md).

Les blocs d'un document sont ajoutés sur place, pour qu'un texte de nombreux paragraphes, titres, listes de définitions
ou listes prenne un temps qui croît avec leur nombre ; les listes de définitions qui se suivent sont jointes en une
seule passe. Le lecteur HTML compte une seule fois les enfants d'un élément, la première fois que le chemin de l'un
d'eux est écrit dans une perte, pour que les pertes de nombreux frères prennent aussi un temps qui croît avec leur
nombre.

Une ligne de tableau garde soixante-quatre cellules dans chaque format, le texte des autres joint à la dernière, et
aucune fusion ne dépasse la soixante-quatrième colonne : une cellule qui commence à cette colonne ou après s'étend sur
une colonne, et une cellule repoussée au-delà par les cellules du dessus qui s'étendent sur plusieurs lignes s'étend
sur une ligne. Un tableau a alors au plus 128 colonnes, pour que les cellules vides ajoutées pour égaliser ses lignes
croissent avec leur nombre. Auparavant, un en-tête Markdown de mille cellules au-dessus de mille lignes d'une cellule
donnait un million de cellules, 9 Mo de HTML pour 6 Ko de source. Les cellules d'une ligne Markdown sont découpées en
une seule passe, barres verticales échappées comprises. Les cellules de tous les tableaux d'une source sont tenues à un
budget : voir [Le budget de cellules de tableau](#le-budget-de-cellules-de-tableau).

## Le plafond d'une source

Chaque lecteur, et `Adapter\DefaultCompiler`, refuse une source plus longue que son plafond avant de la lire : il lance
`Exception\InputTooLarge`, qui donne la longueur de la source et le plafond dans `$bytes` et `$limit`, et ne coupe
jamais la source pour qu'elle y tienne. Le plafond se compte en octets, chaque caractère UTF-8 comptant chacun de ses
octets. C'est l'argument `maxBytes` de chaque constructeur, `MarkupReader::DEFAULT_MAX_BYTES` (1 Mio) par défaut, sauf pour UJO :
`UjoReader::DEFAULT_MAX_BYTES` est le plafond du décodeur de `phil/ujo`, 4 Mio, puisque le JSON d'un document pèse plus
que le texte qu'il contient :

```php
$reader = new MarkdownReader(maxBytes: 262_144);                             // 256 KiB
$compiler = new DefaultCompiler(maxBytes: 2 * 1_048_576);                   // 2 MiB, in every format but UJO
$compiler = new DefaultCompiler(maxBytes: 262_144, ujoMaxBytes: 1_048_576); // 256 KiB, and 1 MiB for UJO
```

`DefaultCompiler` vérifie la source avant de la compiler, dans tous les formats (y compris le HTML et le texte brut,
qu'il compile sans lecteur), donne son plafond aux lecteurs que retourne `reader()`, et place derrière lui le lecteur
du format d'un module complémentaire. Une source UJO a un plafond à elle, `ujoMaxBytes`, que le compilateur donne à son
lecteur UJO et au décodeur de `phil/ujo` qui le suit, de sorte que les deux refusent à la même longueur. `Markup` refuse
ce que refuse son compilateur.

## Le budget de lignes de Markdown

Une source qui tient dans son plafond peut n'être faite que de sauts de ligne : un mégaoctet de sauts, c'est un million
de lignes, chacune une entrée des listes que construit le lecteur Markdown. `MarkdownReader` compte les lignes d'une
source avant de les construire (`\r\n`, `\r` et `\n` en terminent chacun une) et refuse par `Exception\InputTooComplex`
une source qui en compte plus que son budget, dont `$budget` est `lines` et `$limit` le budget, sans couper la source
pour qu'elle y tienne. Le budget est l'argument `maxLines` de son constructeur, `MarkdownReader::DEFAULT_MAX_LINES`
(100 000) par défaut : un mégaoctet de prose compte quelques dizaines de milliers de lignes. Les lecteurs que construit
`DefaultCompiler` gardent la valeur par défaut.

```php
$reader = new MarkdownReader(maxBytes: 4 * 1_048_576, maxLines: 400_000); // 4 MiB, 400,000 lines
```

## Le budget de cellules de tableau

Une cellule prend un à deux kilooctets de mémoire une fois lue, quel que soit l'octet ou les deux qui l'ont écrite :
une barre verticale en Markdown ou en DokuWiki, `||` en MediaWiki. Un mégaoctet plein de cellules, ou de lignes d'un
octet sous un en-tête de soixante-quatre cellules, chacune portée à soixante-quatre cellules, prenait des centaines de
mégaoctets, et 125 Ko de Markdown prenaient 2 Go. Les lecteurs de Markdown, de BBCode, de MediaWiki, de DokuWiki, de
Creole et de HTML comptent les cellules des tableaux d'une source à mesure qu'ils les font (les cellules écrites,
soixante-quatre au plus par ligne, et les cellules vides ajoutées pour égaliser les lignes, comme cmark-gfm compte
celles qu'il ajoute) et refusent la source entière par `Exception\InputTooComplex`, dont `$budget` est `cells` et
`$limit` le budget, dès que tous ses tableaux ensemble en comptent plus. Le budget est l'argument `maxTableCells` de
chaque constructeur, et de `DefaultCompiler`, qui le donne aux lecteurs qu'il construit :
`MarkupReader::DEFAULT_MAX_TABLE_CELLS` (16 384) par défaut, un tableau de seize colonnes sur mille lignes, moins de
40 Mo de mémoire ; le même nombre de cellules, chacune dans sa propre ligne, en prend 65.

Le lecteur de BBCode borne aussi ses balises, avant de faire un tableau : une balise prend quelque 400 octets une fois
lue, et un demi-mégaoctet de `[tr][td]x` prenait 80 Mo avant que ses cellules soient comptées. Les lignes `[tr]`
ouvertes, les cellules qu'une ligne garde (ses soixante-quatre premières) et celles qu'elle replie dans sa dernière
sont comptées chacune contre le budget à mesure que les balises sont lues, et une de plus refuse la source de la même
façon ; plus de lignes que le budget ajouteraient plus de cellules que lui pour les égaliser, sauf si toutes les lignes
sont vides.

```php
$reader = new BBCodeReader(maxTableCells: 65_536);   // larger tables, up to 250 MB
$compiler = new DefaultCompiler(maxTableCells: 4_096); // comments: small tables only
```
Une source UJO est refusée par le plafond de `UjoReader` avant que le décodeur de
`phil/ujo` la voie.

Les purificateurs ont aussi un plafond, 4 Mio par défaut : voir
[Le plafond d'un HTML purifié](reference.md#le-plafond-dun-html-purifie).

Le plafond borne le temps et la mémoire que prend une lecture, quelle que soit sa source, avant les limites du document
que le normaliseur de `phil/ujo` vérifie ensuite : le nombre de blocs, la longueur d'un champ HTML. 1 Mio contient bien
des fois un long chapitre écrit à la main ; une application qui reçoit des textes plus longs le relève, celle qui
reçoit des commentaires l'abaisse. Un document UJO du même chapitre, avec ses identifiants de blocs et son balisage, en
exige davantage.

## Le budget de nœuds

Ce dont un mégaoctet est fait compte plus que sa longueur : un élément de liste écrit `[*]a` tient en quatre octets, et en
deux ou trois kilooctets une fois lu, de sorte que 800 Ko d'éléments prenaient 400 Mo. Les lecteurs de Markdown et de
BBCode comptent ce que donne une source (en Markdown chaque bloc, élément de liste et élément en ligne, une suite de `*`
ou de `_` comprise ; en BBCode chaque balise, sauf les lignes et les cellules des tableaux, qui ont
[leur propre budget](#le-budget-de-cellules-de-tableau)) et refusent la source entière par `Exception\InputTooComplex`,
dont `$budget` est `nodes` et `$limit` le budget, au premier de trop. Le budget est l'argument `maxNodes` de chaque
constructeur, et de `DefaultCompiler`, qui le leur donne : `MarkupReader::DEFAULT_MAX_NODES` (32 768) par défaut, moins
de 90 Mo de mémoire quels que soient les nœuds.

```php
$compiler = new DefaultCompiler(maxNodes: 2_048); // comments: a few hundred links and list items
```

Les wikis et HTML n'ont pas ce budget : leur plafond d'octets, leurs tableaux et les limites qui suivent les bornent.

## Les limites du document

Le normaliseur de `phil/ujo` a ses propres limites sur le document que donne une source : 10 000 blocs, leur profondeur,
la longueur d'un texte, les balises qu'il contient. Une source qui en dépasse une est aussi refusée par
`Exception\InputTooComplex`, dont `$budget` est `document`, `$limit` la limite dépassée, et `getPrevious()` l'exception de
`phil/ujo`, qui dit où. Attraper `MarkupException` suffit pour refuser ce qu'envoie un visiteur. Un normaliseur qui refuse
le document pour toute autre raison (un type qu'un dialecte fait sans l'enregistrer, des données d'une autre forme) lance
toujours l'exception de `phil/ujo` : c'est une faute à corriger.

## Le budget des variables

Une variable de BBCode, `[var=name]value[/var]`, ou d'un wiki, `<var name="value">` ou `{{#vardefine:name|value}}`, est
définie une fois et écrite partout où elle sert : une valeur d'un demi-mégaoctet, appelée par une référence d'une
douzaine d'octets des dizaines de milliers de fois, faisait d'une source sous son plafond des gigaoctets. Les lecteurs de
BBCode, de MediaWiki, de DokuWiki et de Creole comptent les octets de la valeur qu'écrit chaque usage, avant de la
copier, et refusent la source entière par `Exception\InputTooComplex`, dont `$budget` est `expansion` et `$limit` le
budget, dès que les usages de toutes ses variables ensemble écrivent plus que le plafond du lecteur, son `maxBytes` :
un document ne contient jamais plus d'octets de variables que sa source ne pouvait en contenir. Une variable jamais
définie écrit sa balise telle qu'écrite et ne compte rien.
