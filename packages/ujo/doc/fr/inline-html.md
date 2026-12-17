<!-- phil-dev source-sha256=a6ff6ff0a1fd6711b3d2e4047a04ee16cfe8d20d2d92ac886310cc8de2d8224f -->
# HTML en ligne

UJO (Universal JSON Output) garde la mise en forme en ligne de ses textes en HTML : `Hello <b>world</b>`.
L'assainisseur propre à un éditeur par blocs s'exécute dans le navigateur du rédacteur, ce qu'une requête peut
contourner ; phil/ujo assainit donc de nouveau chaque valeur HTML sur le serveur, champ par champ, quand un document est
normalisé et encore quand son rendu est produit.

## L'assainisseur

`InlineSanitizer::sanitize($html, $profile)` lit le fragment jeton par jeton (texte, balises ouvrantes avec leurs
attributs, balises fermantes, commentaires) comme le lit l'analyseur lexical de HTML5, et ne réécrit que ce que le
profil permet, sous une seule forme canonique :

- le texte est décodé, puis échappé de nouveau : `&eacute;` devient `é`, `<` devient `&lt;` ;
- les références de caractère sont décodées comme HTML5 les décode : un nom hérité fonctionne encore sans son
  point-virgule — `&amp`, `&copy`, le `&not` de `&notin` —, sauf dans un attribut devant une lettre, un chiffre ou `=`,
  si bien que `?a=1&copy=2` garde sa requête ; un nombre n'a pas besoin de point-virgule ; `&#0;`, une demi-paire de
  substitution et un nombre au-delà de U+10FFFF deviennent U+FFFD, et un caractère de contrôle C1 le caractère que
  windows-1252 met à sa place, `&#128;` le `€` ;
- un NUL entre les balises est retiré, comme un navigateur l'ignore, et devient U+FFFD dans un attribut, dans le
  texte d'un élément ci-dessous et dans celui d'une formule, hors de ses jetons `mi`, `mo`, `mn`, `ms` et `mtext` ;
- le contenu de `xmp`, `plaintext`, `noembed` et `noframes` est du texte, `<xmp><b>` affiche `<b>` : jusqu'à la balise
  fermante de l'élément, ou jusqu'à la fin du fragment pour `plaintext` ; le contenu de `script`, `style`, `iframe`,
  `noscript`, `textarea` et `title` finit de même à leur balise fermante, même au milieu de ce qui ressemble à un
  attribut ;
- le nom d'une balise court jusqu'à une espace, `/` ou `>`, comme en HTML5 : `<b<p>` est un élément nommé `b<p`,
  déballé ;
- une valeur n'est entre guillemets que si un guillemet l'ouvre : `title=a"b` vaut `a"b`, et la balise finit au `>`
  suivant ;
- une balise que la fin du fragment coupe, `a<b` ou `<b title="x`, est retirée, comme un navigateur la retire ;
- un élément qu'aucun outil du profil n'écrit est déballé : son texte reste ;
- `script`, `style`, `iframe`, `object`, `embed`, `template`, `noscript`, `textarea`, `select`, `svg`, `math`, `title`,
  `head`, `frameset`, `frame`, `applet`, `audio`, `video`, `canvas`, `form` et `annotation-xml` sont retirés avec leur
  contenu, sauf si le profil les lit : `rich` et `mathml` lisent `math` ; le contenu court jusqu'à la balise fermante
  qui ferme l'élément, pas celle d'un élément qu'il contient, `<template><template></template>…</template>` ; `<svg/>`
  et `<math/>` ne contiennent rien ;
- un outil gardé seulement `within` d'autres éléments est déballé ailleurs : le `<rt>` d'un ruby hors d'un `<ruby>`, un
  élément de MathML hors d'un `<math>` ;
- les commentaires sont retirés : `<!-- -->`, fermé par `-->`, `--!>` ou la fin, les abrupts `<!-->` et `<!--->`, et
  les faux commentaires `<!doctype …>`, `<![CDATA[…]]>`, `<?…>` et `</ …>` ; `</>` est ignoré ;
- les attributs qu'un outil ne nomme pas sont retirés, ceux qu'il nomme sont nettoyés, et un élément auquel il manque
  un attribut obligatoire est déballé ;
- les éléments sont fermés dans l'ordre : une balise fermante isolée est ignorée, un élément laissé ouvert est fermé,
  et un lien n'est jamais imbriqué dans un lien.

`InlineSanitizer::toText($html)` donne le texte décodé sans éléments, un `<br>` devenant un saut de ligne.

## Le plafond d'un fragment

`sanitize()` et `toText()` refusent un fragment plus long que le plafond de l'assainisseur avant de le lire : ils
lancent `Exception\InputTooLarge`, qui donne la longueur du fragment et le plafond dans `$bytes` et `$limit`, et ne
coupent jamais le fragment pour qu'il y tienne. Le plafond se compte en octets. C'est l'argument `maxBytes` du
constructeur, conservé par `withProfile()`, `InlineSanitizer::DEFAULT_MAX_BYTES` par défaut : 4 Mio, le plafond de
`JsonDecoder`, pour qu'aucun champ d'un document que le décodeur lit ne soit refusé.

Tout chemin qui lit du HTML en ligne le lit par un assainisseur, et son plafond : le `Normalizer`, le `HtmlRenderer` et
`PlainText`, chacun avec l'assainisseur qu'on lui donne (un document construit en PHP, jamais décodé, est borné comme
un document lu depuis du JSON) :

```php
$sanitizer = new InlineSanitizer(maxBytes: 262_144);   // 256 KiB
$normalizer = new Normalizer(sanitizer: $sanitizer);
$renderer = HtmlRenderer::default($sanitizer);
$text = new PlainText(sanitizer: $sanitizer);
```

Le normaliseur borne aussi chaque champ HTML à `maxHtmlLength` caractères, 100 000 par défaut, vérifié avant que
l'assainisseur le lise.

## Les budgets d'un fragment

Dans son plafond, un fragment est aussi borné dans le travail qu'il coûte. L'assainisseur trouve les balises une à la
fois, à partir de là où la dernière s'est terminée, et ne garde que les éléments encore ouverts :

| Budget | Compte | Défaut | Refusé par |
|---|---|---|---|
| `maxTokens` | les balises et les commentaires du fragment, ceux des éléments retirés compris ; le texte ne coûte rien | `InlineSanitizer::DEFAULT_MAX_TOKENS`, 100 000 | `sanitize()` et `toText()` |
| `maxDepth` | les éléments ouverts en même temps ; un élément vide (`br`, `hr`, `img`, `wbr`) n'ouvre aucun niveau, et un élément fermé rend son niveau | `InlineSanitizer::DEFAULT_MAX_DEPTH`, 512 | `sanitize()` |

Au-delà d'un budget, l'assainisseur lève aussitôt `Exception\InputTooComplex`, sans lire le reste : `$budget` dit
`tokens` ou `depth`, et `$limit` sa valeur. Un fragment n'est jamais coupé pour qu'il y tienne. Les valeurs par défaut
ne refusent aucun champ que le normaliseur accepte (100 000 caractères contiennent moins de balises que le budget) ni
aucun arbre plus profond que celui que construit un navigateur. Les deux sont des arguments du constructeur, conservés
par `withProfile()` :

```php
$sanitizer = new InlineSanitizer(maxBytes: 262_144, maxTokens: 10_000, maxDepth: 64);
```

## Profils

| Profil | Garde |
|---|---|
| `rich` | les outils en ligne ci-dessous ; le profil de chaque valeur HTML des types |
| `plain` | rien d'autre que du texte |
| `mathml` | une formule de MathML Core : `<math>` et les éléments qu'il contient, le champ `mathml` d'un bloc `math` |
| `raw` | les outils en ligne, et les éléments de la structure d'une page : paragraphes, titres, listes, citations, code, tableaux avec `colspan` et `rowspan`, figures, images avec `src`, `alt`, `width` et `height`, listes de définitions, sections, détails ; aucune classe, aucun style ni aucun événement nulle part |

## Outils en ligne de `rich`

| Outil | Lu à partir de | Écrit comme |
|---|---|---|
| gras | `strong`, l'importance forte ; `b`, le décalage stylistique — distincts | `<strong>` ; `<b>` |
| icône | `i[data-icon]`, une référence `set:name` | `<i data-icon="fa:dragon">` |
| italique | `em`, l'accent d'insistance ; `i`, la voix différente — distincts | `<em>` ; `<i>` |
| souligné | `u` | `<u class="cdx-underline">` |
| barré | `s`, `strike`, `del` | `<s class="cdx-strikethrough">` |
| surligneur | `mark` | `<mark class="cdx-marker">` |
| code en ligne | `code`, `span.inline-code` | `<code class="inline-code">` |
| mention | `a[data-mention]`, une référence `kind:id`, `href` facultatif | `<a href data-mention="user:42">` |
| lien wiki | `a[data-ref]`, une référence, `href` facultatif | `<a href data-ref="page:7">` |
| lien | `a` avec un `href` en `http`, `https`, `mailto`, `tel`, `sms`, `geo`, `xmpp`, `matrix`, `viber` ou relatif (un `tel` ou un `sms` étant un numéro, un `geo` des coordonnées) ; `target="_blank"` ; `rel` parmi `nofollow`, `noopener`, `noreferrer`, `ugc`, `sponsored`, `external` | `<a href target rel>` |
| appel de note | `sup[data-footnote]` | `<sup data-footnote="fn1">` |
| exposant, indice | `sup`, `sub` | `<sup>`, `<sub>` |
| saut de ligne | `br` | `<br>` |
| couleur du texte | `span.text-color` avec `data-color`, un jeton de l'apparence | `<span class="text-color" data-color="accent">` |
| infobulle | `span.cdx-tooltip` avec `data-tooltip` | `<span class="cdx-tooltip" data-tooltip>` |
| annotation | `span.cdx-annotation` avec `data-title`, `data-text` | `<span class="cdx-annotation" data-title data-text>` |
| divulgâcheur | `span.spoiler` | `<span class="spoiler">` |
| espace horizontale | `span[data-hspace]`, une longueur CSS | `<span data-hspace="100px">` |
| abréviation | `abbr` avec son `title` | `<abbr title="Game master">` |
| langue | `span[lang]`, `span[dir]`, `bdi`, `bdo` ; `lang` une étiquette BCP 47, `dir` `ltr`, `rtl` ou `auto` ; au moins l'un des deux | `<span lang="en" dir="ltr">` |
| ruby | `ruby`, ses lectures `rt` et leur solution de repli `rp` à l'intérieur | `<ruby>漢字<rp>(</rp><rt>かんじ</rt><rp>)</rp></ruby>` |
| mathématiques en ligne | `math` avec `display`, et à l'intérieur les éléments de MathML Core (`mrow`, `mi`, `mn`, `mo`, `mtext`, `ms`, `mfrac`, `msqrt`, `mroot`, `msub`, `msup`, `msubsup`, `munder`, `mover`, `munderover`, `mmultiscripts`, `mprescripts`, `none`, `mtable`, `mtr`, `mtd`, `mspace`, `mpadded`, `mphantom`, `mstyle`, `merror`, `semantics`, `annotation`), avec leurs propres attributs, mots-clés et longueurs seulement | `<math><mi>x</mi></math>` |

Les couleurs libres (`<font color>`, `style="color:…"`) sont déballées : une couleur est un jeton que définit
l'apparence.

Les outils gras et italique écrivent chacun deux éléments, comme HTML les distingue et comme les lisent les lecteurs
d'écran et les moteurs de recherche : `<strong>` et `<em>` portent un sens, `<b>` et `<i>` seulement un style.
Editor.js écrit `<b>` et `<i>` ; le HTML écrit ailleurs garde ses `<strong>` et `<em>`. Les deux outils d'une paire
partagent leur nom, si bien que `InlineProfile::without('bold')` écarte les deux.

## Ajouter un profil ou un outil

```php
$profile = InlineProfile::rich()
    ->without('marker')
    ->with(new InlineTool('keyboard', 'kbd', ['kbd']));

$sanitizer = new InlineSanitizer(['rich' => $profile, 'caption' => InlineProfile::plain()]);
```

Un `InlineTool` a un nom, la balise qu'il écrit, les motifs qu'il lit (`span`, `span.class`, `a[attribute]`), une
classe facultative qu'il écrit, les attributs qu'il garde avec un `AttributeValue` chacun (`Link`, `Media`, `Token`,
`Reference`, `Text`, `Target`, `Rel`, `Length`, `Number`), et les attributs qu'il exige. Un profil essaie ses outils
dans l'ordre : un motif plus étroit passe avant un motif plus large. Donnez l'assainisseur à la fois à `Normalizer` et
à `HtmlRenderer`.

Aucun outil ne garde un gestionnaire d'événement : un outil dont les attributs en nomment un qui commence par `on`
(`onclick`, `OnMouseOver`) lève `InvalidConfiguration` à sa construction, si bien qu'aucune liste blanche, écrite à la
main ou lue d'une configuration, ne laisse passer de script. Un `onclick` écrit dans un document est écarté avec tous
les autres attributs qu'aucun outil ne garde.

## Pourquoi un assainisseur propre

`phil/markup` purifie des documents entiers à un niveau (`basic`, `forum`, `all`) par `symfony/html-sanitizer`. UJO a
besoin de moins et de plus : une règle par champ plutôt que par document, les classes et les attributs de données des
outils en ligne d'Editor.js gardés exactement, et une forme canonique pour qu'un document stocké soit égal à lui-même.
De plus, les lecteurs de `phil/markup` convertissent d'autres formats en UJO : phil/ujo ne peut donc pas en dépendre.
Une application qui veut une seconde passe peut donner le HTML produit au purificateur de `phil/markup` au niveau
`all` ; avec les profils par défaut, il ne retire rien.
