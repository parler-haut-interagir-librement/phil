<!-- phil-dev source-sha256=48c1a913802835bbef50953a1be0dfdc12c5d3bfe95d2eaeb23d83a7cb9dca25 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/markup` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.0-alpha.

### Modifié

- **Rupture.** Une source dont le document dépasse une limite de `phil/ujo` (10 000 blocs, la longueur d'un texte, les
  balises qu'il contient) est refusée par `InputTooComplex`, dont `$budget` est `document`, par les lecteurs de
  Markdown, de BBCode, des wikis, de HTML et de texte brut. Ils laissaient sortir l'`InvalidDocument` ou
  l'`InputTooComplex` de `phil/ujo`, dont aucune n'est une `MarkupException` : un long texte envoyé à un formulaire
  finissait en erreur 500. L'exception de `phil/ujo` est la précédente. Un document refusé pour toute autre raison est
  une faute du lecteur, et reste une `InvalidDocument`.
- Exige `phil/ujo` 0.4.0-alpha.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- `MarkdownReader` et `BBCodeReader` comptent les nœuds que donne une source (blocs, éléments de liste, éléments en
  ligne, balises) et refusent celle qui en fait plus que `maxNodes`, 32 768 par défaut, par `InputTooComplex`, dont
  `$budget` est `nodes`. Seules les cellules de tableau étaient comptées : une source de 800 Ko pleine de `[*]`
  passait sous tous les plafonds et prenait 400 Mo. Le budget est le dernier argument des deux lecteurs et de
  `DefaultCompiler` ; `MarkupReader::DEFAULT_MAX_NODES` est sa valeur par défaut.

## 0.5.0-alpha - 2026-12-18

Les lecteurs de BBCode et des wikis refusent par `InputTooComplex` une
source dont les variables se développent en plus d'octets que leur plafond, `maxBytes`.

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

### Sécurité

- Les lecteurs de BBCode, de MediaWiki, de DokuWiki et de Creole comptent les octets qu'écrit chaque usage d'une
  variable, avant de le copier, et refusent par `InputTooComplex`, dont `$budget` est `expansion`, une source dont les
  usages dépassent ensemble leur `maxBytes`. Le plafond ne bornait que la source : une valeur définie une fois et
  appelée des dizaines de milliers de fois faisait d'une source d'un mégaoctet des gigaoctets.
  `Context::$maxExpandedBytes` porte le budget, `Context::expand()` le compte.
- Une adresse nue de Markdown terminée par des parenthèses fermantes jamais ouvertes en est retirée en un seul passage.
  Elles étaient retirées une à une, les parenthèses de toute l'adresse recomptées chaque fois : une adresse suivie de
  cent mille d'entre elles prenait des secondes, en un temps quadratique en leur nombre.
- Exige `phil/svg-sanitizer` 0.2.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ujo` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.4.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/html-sanitizer` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/html-sanitizer` `CVE-2026-151736`
  (élevé), `CVE-2026-149645`, `CVE-2026-151727`, `CVE-2026-151731` et `CVE-2026-151732`.
- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.4.0-alpha - 2026-12-15

### Ajouté

- `HtmlReader` résout les adresses relatives d'une page — liens, images, fichiers, sources, pistes et affiche d'un
  lecteur, adresse d'un cadre — par rapport à sa base, par `phil/url` : son premier `<base href>`, résolu par rapport à
  son adresse canonique quand il est relatif, ou sinon son adresse canonique, `<link rel="canonical">`. Une ancre reste
  une ancre de la page, une adresse avec un schéma reste telle qu'elle est écrite, et une page sans base garde ses
  adresses comme avant. Le paquet requiert désormais `phil/url`.
- `Loss::$suggestion` : pour une ancre inconnue, l'ancre la plus proche que la page nomme — l'identifiant le plus
  semblable, sa distance de Levenshtein laissant une similarité d'au moins 0,7, le premier en cas d'égalité —, ou
  `null`. `Context::lose()` la reçoit.

### Corrigé

- `HtmlReader` n'échoue plus sur une image ou un dessin au début ou à la fin d'un titre, d'une légende, d'un résumé,
  d'un crédit ou d'une note, `<h2><svg>…</svg>x</h2>` avec un magasin d'éléments extraits : le contenu était aussi
  débarrassé des octets NUL, ce qui coupait en deux la marque de l'image. Il n'est plus débarrassé que des espaces du
  HTML. Trouvé par la cible de fuzz `markup-html`.

### Modifié

- Accepte `phil/ujo` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.2.
- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.3.2-alpha - 2026-12-08

Une ligne de tableau Markdown ou HTML garde soixante-quatre cellules, comme en BBCode et dans les wikis, et aucune
fusion d'un tableau ne dépasse la soixante-quatrième colonne ; une source dont les tableaux comptent plus de 16 384
cellules, lue auparavant, est refusée par défaut. Une version corrective et non mineure : seul un tableau de plus de
soixante-quatre colonnes se lit autrement, et seule une source de tableaux plus grands que mille lignes de seize
colonnes est refusée.

### Ajouté

- `EscapedHtmlTest` : du HTML brut passé par un `<` échappé ou par un segment de code, la forme des contournements
  corrigés dans league/commonmark 2.10.8 et 2.10.9, par le compilateur puis l'assainisseur, à chaque niveau et dans
  chaque format ; aucun ne passe.
- `TableCeilingTest`, et des tests de linéarité sur des tableaux pleins de barres verticales, échappées ou non (le cas
  quadratique corrigé dans comrak 1.0 à 1.2, GHSA-7f8r-4rh5-vr5h), sur un en-tête large au-dessus de lignes courtes
  et sur des lignes de cellules qui s'étendent sur plusieurs lignes.
- Les graines `table-pipes.md` et `escaped-html.md` de la cible de fuzz `markup-markdown`.
- `maxTableCells` sur `MarkdownReader`, `BBCodeReader`, `MediaWikiReader`, `DokuWikiReader`, `CreoleReader`,
  `HtmlReader` et `DefaultCompiler`, qui le donne aux lecteurs qu'il construit : le plus de cellules que comptent
  ensemble les tableaux d'une source, cellules vides ajoutées pour égaliser leurs lignes comprises ;
  `MarkupReader::DEFAULT_MAX_TABLE_CELLS`, 16 384. Une source qui en compte plus est refusée par `InputTooComplex`,
  dont `$budget` est `cells`.
- `InputTooComplex::cells()`, et la section
  [Le budget de cellules de tableau](doc/fr/analyser.md#le-budget-de-cellules-de-tableau).
- `TableCellBudgetTest` ; les cibles de fuzz des lecteurs à tableaux lisent sous un budget de 256 cellules et
  vérifient que les tableaux d'une source lue n'en comptent jamais plus (`tests/Fuzz/table-cells.php`), à partir des
  nouvelles graines `table-cells`.

### Modifié

- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal`
  4.6).
- Une ligne de tableau Markdown garde autant de cellules que son en-tête, soixante-quatre au plus, le texte des autres
  joint à la dernière ; de même pour une ligne d'un tableau lu par `HtmlReader`.
- Une cellule de tableau ne s'étend sur aucune colonne au-delà de la soixante-quatrième : une cellule qui commence à
  cette colonne ou après s'étend sur une colonne, et une cellule repoussée au-delà par les cellules du dessus qui
  s'étendent sur plusieurs lignes s'étend sur une ligne.
- `WikiLinearityTest` rend la mémoire de chaque forme avant la suivante : les tests du paquet, lancés dans un seul
  processus PHPUnit, prennent au plus 62 Mo au lieu de 126 Mo, sous la limite de 128 Mo de PHP. Ses lecteurs n'ont
  pas de budget de cellules de tableau, pour que le temps de lecture de 100 Ko de cellules soit encore mesuré.

### Sécurité

- Les cellules vides ajoutées pour égaliser les lignes d'un tableau croissaient avec le produit de sa largeur par son
  nombre de lignes : un en-tête Markdown de mille cellules au-dessus de mille lignes d'une cellule donnait un million de
  cellules, 9 Mo de HTML et 6 secondes pour 6 Ko de source, et 12 Ko épuisaient 2 Go de mémoire. Des cellules
  fusionnées sur cent colonnes faisaient de même en BBCode et dans les wikis, et des lignes de cellules qui s'étendent
  sur plusieurs lignes, chacune repoussant la suivante vers la droite, en BBCode, dans les wikis et en HTML. Un tableau
  a désormais au plus 128 colonnes, et le temps et la mémoire croissent avec la source.
- Une cellule de tableau prenait un à deux kilooctets de mémoire une fois lue, quel que soit l'octet ou les deux qui
  l'ont écrite, si bien que la mémoire d'une lecture croissait encore jusqu'à des centaines de fois la source : un
  mégaoctet de cellules DokuWiki prenait environ un gigaoctet, et 125 Ko de lignes Markdown d'un octet sous un en-tête
  de soixante-quatre cellules, chacune portée à soixante-quatre cellules, 2 Go. Les cellules des tableaux d'une source,
  écrites ou ajoutées, sont désormais comptées à mesure qu'elles sont faites, contre un budget de 16 384 par défaut,
  comme cmark-gfm borne les cellules qu'il ajoute (`MAX_AUTOCOMPLETED_CELLS`) : une lecture prend moins de 40 Mo de
  cellules dans tous les formats.
- Le BBCode gardait chaque `[tr]`, `[td]` et `[th]` lu, quelque 400 octets chacun, avant que le constructeur en compte
  les cellules : un demi-mégaoctet de `[tr][td]x` prenait 80 Mo avant d'être refusé, et autant de lignes laissées
  vides, jamais refusé, 100 Mo. Les lignes ouvertes, les cellules qu'une ligne garde et celles qu'elle replie dans sa
  dernière sont désormais bornées chacune par `maxTableCells` à mesure que les balises sont lues : la même source est
  refusée en quelque 15 Mo. Les cellules d'une ligne au-delà de la soixante-quatrième étaient jointes une à une à la
  dernière, en un temps qui croissait avec le carré de leur nombre (4 000 cellules, une demi-seconde) ; elles sont
  désormais jointes en une fois. `BBCode::close()`, quadratique sur une source de balises laissées ouvertes, n'existe
  plus : l'analyseur du lecteur garde les positions des balises ouvertes de chaque nom, et `BBCodeBench` lit aussi une
  rangée large.
- Une adresse entre chevrons en Markdown et en DokuWiki, un lien DokuWiki `[[…]]` et un `[email]` de BBCode deviennent
  un lien `mailto:` quand `phil/email-address` les lit, plutôt que le `FILTER_VALIDATE_EMAIL` de PHP, comme dans les
  autres paquets PHIL : une adresse dont le domaine est dans une autre écriture, `andre@exemple.québec`, devient un
  lien ; une partie entre guillemets avant le @ ou une adresse IP pour domaine n'en devient plus un, ni, en DokuWiki,
  une adresse avec une espace entre ses chevrons. Exige `phil/email-address` 0.1.

## 0.3.1-alpha - 2026-11-20

Une source Markdown de plus de 100 000 lignes, lue auparavant, est refusée par défaut. Une version corrective et non
mineure : une source de 1 Mio au plus, le plafond par défaut, ne contient autant de lignes que si la plupart sont vides.

### Ajouté

- `Exception\InputTooComplex`, lancée par `MarkdownReader` pour une source qui contient plus de lignes que `maxLines`,
  comptées avant que la liste de ses lignes soit construite, quelle que soit leur fin ; `$budget` nomme le budget,
  `lines`, et `$limit` sa valeur.
- `maxLines` sur `MarkdownReader` ; `MarkdownReader::DEFAULT_MAX_LINES`, 100 000.
- La section [Le budget de lignes de Markdown](doc/fr/analyser.md#le-budget-de-lignes-de-markdown).
- Des entrées du corpus des purificateurs pour les références de caractères complétées par des zéros et les schémas
  spéciaux sans leur autorité, et un test des images limitées à certains hôtes dans chaque adresse : `srcset` sur `img`
  et `source`, un schéma sans `//`, une adresse sans son schéma, un hôte qui ne fait que commencer comme un hôte permis.

### Modifié

- La cible de fuzzing `markup-markdown` lit sous un budget de 64 lignes et vérifie qu'une source est refusée exactement
  quand elle en contient plus ; le germe `many-lines.md` mêle les trois fins de ligne.

## 0.3.0-alpha - 2026-11-18

Une source de plus de 1 Mio, ou une source UJO de plus de 4 Mio, lue auparavant, est refusée par défaut, de même qu'un
HTML de plus de 4 Mio donné à un purificateur, et un commentaire HTML seul en Markdown est une note au lieu d'un texte.

### Ajouté

- `Exception\InputTooLarge`, lancée par chaque lecteur et par `Adapter\DefaultCompiler` pour une source plus longue que
  son plafond, avant qu'un seul de ses octets soit lu ; `$bytes` et `$limit` donnent les deux longueurs, et `check()`
  refuse une entrée au-dessus d'un plafond.
- `maxBytes`, le plafond d'une source en octets, sur `MarkdownReader`, `BBCodeReader`, `MediaWikiReader`,
  `DokuWikiReader`, `CreoleReader`, `HtmlReader`, `TextReader`, `UjoReader` et `DefaultCompiler`, qui le donne aux
  lecteurs que retourne `reader()` et place derrière lui le lecteur du format d'un add-on ;
  `MarkupReader::DEFAULT_MAX_BYTES`, 1 Mio.
- `UjoReader::DEFAULT_MAX_BYTES`, le plafond d'une source UJO, celui du `JsonDecoder` de `phil/ujo` : 4 Mio.
  `ujoMaxBytes` sur `DefaultCompiler`, le plafond d'une source UJO compilée ou lue, donné à son lecteur d'UJO et au
  décodeur derrière lui.
- `maxBytes`, le plafond d'un HTML purifié en octets, sur `SanitizerPurifier` et ses `defaultPolicies()`,
  `AmmoniaPurifier::defaultPolicies()` et `Purifiers::defaultPolicies()` : un HTML plus long est refusé en entier par
  `InputTooLarge` avant qu'un assainisseur le voie ; `HtmlPurifier::DEFAULT_MAX_BYTES`, 4 Mio. La cible de fuzzing
  `markup-purifier` purifie sous un plafond de 2 Kio et vérifie qu'une entrée plus longue est refusée.
- Le lecteur Markdown garde un bloc HTML fait seulement de commentaires comme le réglage `note` du bloc qui le suit, ou
  du dernier bloc quand aucun ne suit, comme le lecteur HTML garde les commentaires d'une page : les notes de l'orateur
  d'une présentation Marp sont lues telles qu'écrites.
- `testMarkdownIsReadInLinearTime()`, et les formes d'éléments HTML frères laissés de côté ou dont le `data-*` n'est pas
  gardé, dans `WikiLinearityTest` ; 100 Ko de courts paragraphes Markdown et d'éléments HTML frères laissés de côté dans
  `ReadersBench` ; des germes de fuzzing d'une présentation Marp et de pertes de frères.
- La section [Le plafond d'une source](doc/fr/analyser.md#le-plafond-dune-source), la section [Le plafond d'un HTML
  purifié](doc/fr/reference.md#le-plafond-dun-html-purifié) et la section
  [Commentaires](doc/fr/markdown.md#commentaires) de la page sur Markdown.

### Modifié

- Chaque lecteur, `DefaultCompiler` dans chaque format — HTML et texte brut compris —, et donc `Markup`, refusent une
  source de plus de 1 Mio à moins d'être configurés ; une source UJO, de plus de 4 Mio.
- `SanitizerPurifier`, `AmmoniaPurifier`, et donc `Markup`, refusent un HTML de plus de 4 Mio à moins d'être configurés,
  alors qu'ils purifiaient auparavant n'importe quelle longueur.
- Un commentaire HTML seul en Markdown n'est plus échappé en texte sous le niveau `all`, ni retiré au niveau `all` :
  c'est la note d'un bloc.

### Corrigé

- Le lecteur Markdown ajoute chaque bloc sur place : un document de nombreux blocs, de nombreuses listes de définitions
  qui se suivent, un élément de liste qui contient de nombreuses listes et une section d'un bloc de statistiques qui
  contient de nombreux blocs prenaient un temps qui croissait avec le carré de leur nombre.
- Le lecteur HTML compte une seule fois les enfants d'un élément pour les chemins de ses pertes : une page de nombreux
  éléments frères laissés de côté prenait un temps qui croissait avec le carré de leur nombre.
- `ReadersBench` lit ses sources écrites pour être lentes sans les limites d'un document stocké, que leurs paragraphes
  de 100 Ko dépassaient.

## 0.2.1-alpha - 2026-11-15

### Ajouté

- `Adapter\AmmoniaPurifier` : les politiques de `SanitizerPurifier::defaultPolicies()` sur l'extension `ammonia` de PHP,
  pour PHP 8.2 à 8.5, environ deux fois plus rapide que l'assainisseur dès 12 Ko et avec le septième de sa mémoire sur
  100 Ko ; les mêmes éléments gardés à chaque niveau, `style` et les adresses que l'extension ne vérifie pas retirés,
  les classes filtrées comme les filtre `CodeClasses`. Un HTML court, un HTML de plus de 10 000 balises, celui qui
  contient `<noscript`, celui qui n'est pas de l'UTF-8 valide, et les images d'hôtes limités vont à l'assainisseur.
  `isAvailable()` dit si l'extension est chargée ; `ext-ammonia` dans `suggest`.
- `Adapter\Purifiers::defaultPolicies()` : `AmmoniaPurifier` là où l'extension est chargée, `SanitizerPurifier` sinon,
  ou toujours l'assainisseur.
- `SanitizerPurifier::configurations()`, la configuration de chaque niveau d'où sont construites les politiques par
  défaut ; `CodeClasses::keep()`, les classes gardées d'un attribut `class`.
- `Exception\MissingExtension`, lancée par un adaptateur dont l'extension n'est pas chargée.
- `PurifierCorpusTest`, du HTML hostile donné aux deux purificateurs à chaque niveau ; la cible de fuzzing
  `markup-purifier` ; le banc d'essai `PurifierBench`, la purification seule ; la page du worker purifie avec
  `Purifiers`.
- La page [Accélérateurs](doc/fr/accelerators.md).
- `Adapter\CheckboxText`, le filtre que `DefaultCompiler` exécute sous le niveau `all` : la case à cocher d'un élément
  de liste de contrôle écrite en texte, `☑` cochée et `☐` non, pour que l'état se lise encore là où aucun `input` n'est
  gardé.
- `LossReason::MisplacedCheckbox`, une case à cocher dans un élément de liste qui n'est pas à son début ;
  `LossReason::PartialChecklist`, une case à cocher au début d'un élément dans une liste dont certains éléments ne
  disent aucun état ; `LossReason::TableInListItem`, un tableau dans un élément de liste, pour lequel UJO n'a pas de
  place.
- La section [Listes de contrôle](doc/fr/reference.md#listes-de-contrôle) de la référence : ce que chaque niveau garde
  d'une liste de contrôle.

### Modifié

- Le gras et l'italique en Markdown — `**b**`, `__b__`, `*i*`, `_i_` — sont `<strong>` et `<em>`, comme les écrit
  CommonMark, `***x***` étant `<em><strong>x</strong></em>` ; de même pour `'''bold'''` et `''italic''` en MediaWiki, et
  `**bold**` et `//italic//` en DokuWiki et en Creole. Les `[b]` et `[i]` de BBCode, et les balises `<b>` et `<i>` du
  HTML, restent `<b>` et `<i>`.
- Le niveau `all` garde la case à cocher d'un élément de liste de contrôle : `SanitizerPurifier` récrit chaque `input`
  comme `<input type="checkbox" disabled>`, `checked` quand il l'avait, et retire un input de tout autre type ou sans
  type. Sous `all`, `label` est déballé, son texte gardé.
- `AmmoniaPurifier` donne à l'assainisseur un HTML qui contient `<input`.
- Le lecteur HTML prend l'état d'un élément de liste de contrôle de la case à cocher à son début seulement — un enfant
  du `<li>`, ou le premier enfant d'un `<label>` ou d'un `<p>` par lequel il commence —, et retire cette case du contenu
  de l'élément.
- `phil/ujo` 0.1.2 ou plus récent est exigé, pour les cases à cocher accessibles de ses listes de contrôle.

## 0.2.0-alpha - 2026-11-14

### Corrigé

- Le lecteur HTML, et les balises HTML lues dans le wikitexte, gardent `<strong>` et `<em>` comme `<strong>` et `<em>`
  en UJO, au lieu de `<b>` et `<i>`.

### Modifié

- Le niveau `all` suit les éléments sûrs de l'HtmlSanitizer de Symfony 8.2 : `link`, `meta`, `plaintext`,
  `html`, `body` et l'attribut `referrerpolicy` ne sont plus gardés.
- `phil/ujo` 0.1.1 ou plus récent est exigé, pour que `<strong>` et `<em>` soient gardés du lecteur jusqu'au HTML rendu.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `MarkupFormat` (`markdown`, `html`, `bbcode`, `mediawiki`, `dokuwiki`, `creole`, `text`, `ujo`), `nameOf()` le nom
  d'un cas ou d'un format qu'apporte un add-on, et `Level` (`basic`, `forum`, `all`).
- `MarkedUpText` : une source, le nom de son format et son HTML purifié, un objet intégrable de Doctrine ;
  `doctrine/dbal` et `doctrine/orm` facultatifs, dans `suggest`, seule une application qui le stocke en ayant besoin.
- `Exception\MarkupException` ; `Exception\InvalidSource`, lancée pour une source UJO qui n'est pas valide ;
  `Exception\UnknownFormat`, pour un format qu'aucun lecteur ne connaît et un nom qu'un add-on ne peut pas prendre.
- `MarkupCompiler` et `HtmlPurifier`, les deux ports, un format donné comme `MarkupFormat` ou par son nom ;
  `LevelAwareCompiler`, un compilateur à qui l'on dit le niveau auquel son HTML sera purifié ; `Markup`, qui compile —
  au niveau, pour un compilateur qui connaît les niveaux — puis purifie.
- `Lexer\Cursor`, l'analyseur que partagent tous les lecteurs : un curseur qui analyse vers l'avant sans expressions
  régulières — `comesNext()`, `consume()`, `consumeWhile()`, `consumeUntil()`, `consumeThrough()` —, et recule quand une
  règle ne correspond pas ; `Lexer\Slugger`, les ancres uniques des titres d'un document, en temps constant par titre.
- `Reader\MarkupReader` et `Reader\Reading` : une source lue en un document UJO vérifié de `phil/ujo`, avec ses
  métadonnées et ses pertes, `Reader\Loss` et `Reader\LossReason` — l'élément non gardé, son chemin et pourquoi — ; les
  lecteurs à qui aucun normaliseur n'est donné en partagent un, construit une fois, qui accepte les blocs `raw`.
- `Contract\ExtractedElementStore`, le port où un lecteur stocke, comme fichiers, les éléments qu'il extrait : un dessin
  SVG en ligne.
- `Reader\Markdown\MarkdownReader`, qui lit en deux passes, les blocs puis le contenu en ligne par une règle par jeton :
  CommonMark — titres, paragraphes, citations, listes, code, filets, liens et images, références, emphase, échappements,
  entités, HTML —, le texte d'une image son texte de remplacement et son titre, écrit après son adresse ou dans sa
  référence, sa légende ; les extensions de GitHub — tableaux, texte barré, liens automatiques, listes de tâches — ; les
  notes de bas de page ; les attributs `{.class #id}` et `{class,#id,property:value}` comme réglages ou comme conteneur
  ; les listes de définitions ; les ancres des titres ; `[TOC]` ; `==highlight==` ; le ruby, `{漢字|かんじ}` ; l'en-tête YAML
  ; les blocs `:::` ; le HTML brut gardé pour `all` ou échappé en deçà ; les pages et les colonnes, les blocs `{{ }}` et
  les portions seules sur leur ligne associés aux types UJO du même rôle — notes encadrées, texte à lire à voix haute,
  blocs de statistiques, tables des matières, citations, crédits, tableaux de classes, listes de sorts, couvertures,
  numéros de page, pieds de page courants, filigranes, bannières, décorations. N'importe quel texte est un document, lu
  en temps linéaire : l'emphase est appariée sur une liste chaînée de nœuds et un paragraphe de nombreuses lignes est
  construit sur place. Un `Reader\Markdown\Contract\MarkdownDialect` — `BaseDialect` à étendre — ajoute ses règles en
  ligne (`Rule\InlineRule`, `Rule\DelimiterRule('^')` pour les exposants) et ses règles de blocs (`Contract\BlockRule`)
  après celles intégrées, désactive une syntaxe intégrée (`MarkdownSyntax`), et lit ses propres métadonnées, ses lignes
  `[label]: value`, ses marques de définition et ses marques de paragraphe ; ce qu'il garde pendant une lecture va dans
  `Context::$extra`.
- `Reader\BBCode\BBCodeReader`, sur le même analyseur, en temps linéaire quelle que soit l'imbrication des balises,
  laissées ouvertes ou fermées sans avoir été ouvertes : les balises des forums — gras, italique, souligné, barré,
  exposants, surlignage, code en ligne, liens, courriels, images avec leur texte de remplacement et leur disposition,
  citations avec leur auteur, code avec son langage, listes ordonnées, numérotées ou à cocher, tableaux avec `colspan`,
  `rowspan` et `align`, titres, couleurs, alignement, divulgâcheurs, `[ruby=reading]` — et des extensions dans leur
  style pour chaque fonctionnalité du lecteur Markdown — `[footnote]`, `[dl]`, `[toc]`, les attributs `id`, `class`,
  `align`, `width`, `height`, `wrap`, `[note]`, `[descriptive]`, `[warning]`, `[alert]`, `[wide]`, `[block]`,
  `[columns]` et `[column]`, `[pagebreak]`, `[columnbreak]`, `[statblock]`, `[credit]`, `[classtable]`, `[spacer]`,
  `[pagenumber]`, `[footer]`, `[watermark]`, `[banner]`, `[decoration]`, `[nbsp]`, `[icon]`, `[hspace]`, `[var]`,
  `[metadata]`, `[style]` — ; le HTML brut dans `[html]` gardé pour `all` ou échappé en deçà.
- `Reader\MediaWiki\MediaWikiReader`, `Reader\DokuWiki\DokuWikiReader` et `Reader\Creole\CreoleReader`, bâtis sur un
  lecteur que partagent les trois wikis, `Reader\Wiki`, en temps linéaire quelle que soit la façon dont les marques, les
  liens, les modèles et les conteneurs sont laissés ouverts, croisés ou imbriqués : la syntaxe native de chaque wiki —
  titres, emphase, liens vers des pages et vers d'autres sites, images et fichiers placés et dimensionnés, avec leur
  légende — et le `alt=` de MediaWiki à part, le texte de Creole comme texte de remplacement —, listes, listes de
  tâches, définitions, retraits, tableaux — la légende, les fusions et l'alignement de MediaWiki, les fusions `||` et
  `:::` de DokuWiki et son alignement par les espaces —, texte préformaté, texte gardé tel qu'écrit, sauts de ligne,
  filets ; les entités, les mots magiques, les commentaires et les modèles de MediaWiki, les notes de bas de page
  `((…))` de DokuWiki, ses médias placés par leurs espaces et ses macros `~~…~~`, Creole 1.0 et ses ajouts — et des
  balises d'extension qu'ils partagent, `<note>` en MediaWiki et en DokuWiki et `<<note>>` en Creole, pour chaque
  fonctionnalité du lecteur Markdown : notes de bas de page, `<ref name>` cité de nouveau, divulgâcheurs, couleurs,
  icônes, espaces, variables, notes, texte à lire à voix haute, avertissements, alertes et le module de notes de
  DokuWiki, citations avec leur auteur, bascules, blocs sur toutes les colonnes, classes de l'apparence, colonnes côte à
  côte ou en flot, blocs de statistiques, crédits, tableaux de classes, alignement, pieds de page courants, filigranes,
  bannières, tables des matières, sauts de page et de colonne, styles de page, espaceurs, numéros de page, décorations,
  code avec son langage, métadonnées et style, les attributs `id`, `class`, `align`, `width`, `height`, `wrap` ; le HTML
  brut dans `<html>` gardé pour `all` ou échappé en deçà. `Reader\Wiki\WikiLinks` dit où se trouvent les pages et les
  médias que nomme un texte de wiki.
- `Reader\Html\HtmlReader`, du HTML lu en UJO par l'analyseur HTML5 de PHP : paragraphes, titres, listes et listes de
  contrôle, citations, figures, images — leur `alt` le texte de remplacement, leur `<figcaption>` ou sinon leur `title`
  la légende —, code, filets, tableaux, listes de définitions, détails, alignement et les éléments en ligne que garde
  UJO ; le HTML que rend `phil/ujo`, ses classes `ujo-*` et ses notes de bas de page relus dans leurs blocs ; les styles
  qu'écrit un collage depuis un traitement de texte lus comme gras, italique, souligné et barré ; les cadres de services
  connus comme blocs `embed`, les vidéos et les sons avec leurs pistes, les formules en MathML, les liens de
  téléchargement seuls dans leur paragraphe comme fichiers joints, les abréviations, les langues comme réglages et
  `<span lang>`, le ruby, les tableaux avec leur légende, leurs fusions, leurs cellules d'en-tête et leurs alignements,
  les listes d'une cellule comme lignes avec leurs marques, les attributs `data-*` et les commentaires comme réglages
  `data` et `note`, les liens des schémas que permet `phil/ujo` et les ancres que nomme la page, les dessins SVG en
  ligne purifiés par `phil/svg-sanitizer` et stockés par un `ExtractedElementStore` ; les scripts, les styles et les
  formulaires laissés de côté ; ce qui n'est pas gardé listé dans les pertes de la lecture ; le titre, la langue et les
  `<meta>` nommées d'une page comme ses métadonnées ; `ext-dom` et `ext-libxml` exigées.
- `Reader\UjoReader` : le JSON UJO lu strictement par `phil/ujo`.
- `Reader\Text\TextReader` : du texte brut lu en UJO, un paragraphe pour chaque suite de lignes, les sauts de ligne
  gardés, chaque caractère échappé et les adresses changées en liens.
- `Adapter\DefaultCompiler` : Markdown, BBCode, MediaWiki, DokuWiki, Creole et UJO lus en UJO et rendus par `phil/ujo` ;
  le HTML tel qu'écrit ; le texte brut par `Adapter\PlainText`, les adresses changées en liens par `Adapter\Autolink` ;
  `reader()` donne le lecteur de chaque format en UJO, ceux du HTML et du texte brut compris ; les formats des add-ons,
  chacun un `Reader\Contract\ReaderProvider` donné par nom, lus et rendus de la même façon ; `formats()` le nom de
  chacun.
- `Adapter\SanitizerPurifier` : une politique de `symfony/html-sanitizer` par niveau, qui prend les hôtes d'où peuvent
  venir les images, puisqu'une image d'un autre site, que le navigateur de chaque lecteur appellerait, est du pistage
  aux niveaux `forum` et `all` ; chaque classe retirée sauf celles du code, gardées par `Adapter\CodeClasses` :
  `language-…` sur `code` et `hl-…` sur `span` ; les liens des schémas de `phil/ujo`, et MathML Core au niveau `all`.
- La documentation dans `doc/`, indexée par le README, avec la correspondance des fonctionnalités de chaque format.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
