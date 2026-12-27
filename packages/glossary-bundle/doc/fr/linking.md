<!-- phil-dev source-sha256=d5c3de75a71eb49eb9cfb07913baf0161125d2c617753476330b0ca868b0c357 -->
# Liaison

`Glossary::link()`, et le filtre `glossary_link` dans Twig, lient les termes d'un glossaire dans un texte HTML :

```php
$html = $glossary->link($article->html(), $glossary->scope('en'));
```

```html
<p>Check the <a class="glossary-term" href="/en/glossary#isbn-13" data-glossary-term="isbn-13">ISBN-13</a>
before the <a class="glossary-term" href="/en/glossary#isbn" data-glossary-term="isbn"><abbr
title="International Standard Book Number">ISBN</abbr></a>.</p>
```

## Ce qui est lié

- **La première graphie de chaque terme**, par défaut ; `linking.first_only: false` les lie toutes. Une graphie
  ultérieure d'un terme déjà lié reste telle quelle.
- **La graphie la plus longue** là où deux commencent au même endroit : `ISBN-13` avant `ISBN`. L'ordre de création
  des termes ne change rien.
- **Des mots entiers** : `ISBN` jamais dans `ISBNs` à moins que `ISBNs` soit aussi une graphie, ni dans `xISBN`.
- **Sans la casse**, selon Unicode, à moins que le terme dise que la casse compte. Les accents comptent toujours :
  `côte` n'est pas `cote`.
- **Sous les deux formes d'Unicode** : `é` en un seul caractère, ou `e` suivi de son accent, comme souvent dans un texte
  copié d'un PDF. Une lettre à deux accents dont un seul est composé n'est pas reconnue.
- **À travers les formes du texte HTML** : une espace d'une graphie correspond à toute suite d'espaces ou d'espaces
  insécables, écrites en caractères ou en `&nbsp;` ; une apostrophe correspond à `'`, `’` et leurs entités ; un trait
  d'union à `-`, `‐` et `‑` ; `&`, `<`, `>` et `"` à leurs entités, si bien que `R&D` est trouvé dans `R&amp;D`.
- **Le texte tel qu'écrit** : le lien entoure la graphie trouvée, sa casse, ses entités et sa forme Unicode gardées.
- **Jusqu'à `linking.max_links`** liens par texte, 50 par défaut.

Les termes exceptés par l'appelant ne sont jamais liés, et leurs graphies prennent quand même leur texte : la page du
glossaire passe le slug du terme qu'elle définit, pour que la définition d'`ISBN` lie `ISBN-13` mais pas elle-même.

```php
$glossary->link($definitionHtml, $scope, except: ['isbn']);
```

## Ce qui n'est jamais lu

- Les titres (`h1` à `h6`), les liens, `abbr`, `dfn`, `code`, `pre`, `kbd`, `samp`, `var`, `button`, `label`,
  `select`, `option`, `svg`, `math`, `template` et `object` ; `linking.skip` ajoute des éléments de l'application.
- Le texte brut de `script`, `style`, `textarea`, `title`, `iframe`, `noscript` et des autres éléments de texte brut,
  jusqu'à leur balise de fin, même écrits `<script/>`.
- Les balises, les attributs, les commentaires, les doctypes et les instructions de traitement.
- Le contenu de tout élément marqué `data-glossary="off"`.

## Le texte lu

Le texte est le HTML de l'application : un texte brut échappé, du Markdown déjà rendu, un document assaini. Il est lu,
jamais reconstruit : le lieur insère ses marques et laisse chaque autre octet en place. Au premier `<` qui ouvre ce
qui ressemble à une balise sans pouvoir être lu comme tel, comme `<div title="x>`, la lecture s'arrête et le reste du
texte est laissé tel quel, plutôt que de risquer d'écrire dans une balise.

Un texte plus long que `linking.max_length` (1 000 000 d'octets par défaut), ou qui n'est pas de l'UTF-8 valide,
revient inchangé.

## Les marques

| Le terme | Sa marque |
|---|---|
| A une adresse | `<a class="glossary-term" href="…" data-glossary-term="slug">…</a>`, avec `<abbr title="…">` dedans s'il a un développement. |
| N'a pas d'adresse, a un développement | `<abbr class="glossary-term" data-glossary-term="slug" title="…">…</abbr>` |
| N'a ni l'un ni l'autre | `<span class="glossary-term" data-glossary-term="slug">…</span>` |

Le lien mène à l'ancre du terme sur la page du glossaire, où sa définition est écrite : il fonctionne au clavier et sur
un écran tactile. Une infobulle, si l'application en ajoute une par `data-glossary-term`, n'est qu'un plus.

Une adresse est un chemin du site (`/glossary#isbn`, jamais `//hôte`), un fragment (`#isbn`) ou une adresse absolue
`http` ou `https` lue par `phil/url` ; tout le reste, comme `javascript:`, ne donne aucune adresse. Chaque attribut est
échappé.

## Vitesse

Les graphies sont indexées par leur premier mot : un texte est découpé en mots une fois, et seules les graphies qui
commencent par un mot du texte y sont essayées, la plus longue d'abord, par une expression ancrée par premier mot. Un
glossaire de 2 000 termes lie un article de 6 Ko en moins d'une milliseconde ; le glossaire compilé loge dans le pool
de cache. Les rares graphies qui ne commencent ni par une lettre ni par un chiffre, comme `.NET`, sont essayées sur
tout le texte.
