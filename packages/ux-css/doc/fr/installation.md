<!-- phil-dev source-sha256=0497e933d9a915d163cf835ff60f2fdbb39be21d6470fffe2d58d4787a6cbac6 -->
# Installation

## Prérequis

| Prérequis | Pourquoi |
|---|---|
| Un navigateur de septembre 2024 ou plus récent | Les couches en cascade, `light-dark()`, `oklch()` et les couleurs relatives, `:has()`, `svh` et `dvh`, `text-wrap` |
| PHP 8.5 ou plus récent, pour la règle de contraste seulement | Les classes en lecture seule, les constantes typées, `array_all()` |

## Navigateurs

La cible est [Baseline](https://web.dev/baseline) « newly available » : ce que Chrome, Edge, Firefox et Safari courants
ont tous sert tel quel. Ce que seuls certains ont sert là où la page fonctionne sans. En décembre 2026 :

| Pas encore dans Baseline | Ce que cela ajoute | Ailleurs |
|---|---|---|
| `appearance: base-select` | La liste d'un `select` habillée comme la page | Le `select` natif |
| `interpolate-size` | Un `details` qui s'ouvre à sa hauteur avec une animation | Il s'ouvre d'un coup |
| Un `attr()` typé | Une couleur, un rapport ou une place lus d'un attribut `data-*` | La valeur de la variante, ou la propriété que pose une classe |
| `::scroll-marker`, `::scroll-button()` | Les marqueurs et les boutons d'une galerie en carrousel | La rangée défile au toucher, au pointeur et aux flèches |
| `display: grid-lanes` | Les colonnes d'`isMasonry` remplies sans trou | Une grille, chaque rangée à la hauteur de son plus grand enfant |

Une fonction quitte ce tableau quand Baseline la compte comme « newly available ».

## Avec AssetMapper

```sh
composer require phil/ux-css
```

Le paquet est une librairie, pas un bundle : l'application associe son dossier `dist/`, une fois. Sa recette Symfony
Flex le fait dans un fichier à elle, `config/packages/phil_ux_css.yaml`, qu'AssetMapper fusionne avec les chemins que
l'application liste déjà. La recette vit dans le dépôt de recettes de PHIL, sous `phil/ux-css/<version>/`, lue une fois
que l'application liste ce dépôt dans `extra.symfony.endpoint`, comme le dit son README. Sans elle, écrivez
l'association à la main :

```yaml
# config/packages/asset_mapper.yaml
framework:
    asset_mapper:
        paths:
            - assets/
            vendor/phil/ux-css/dist: phil-ux
```

```twig
<link rel="stylesheet" href="{{ asset('phil-ux/phil-ux.css') }}">
```

`asset-map:compile` prend toutes les feuilles de `dist/`, même celles que le site ne lie pas : aucune ne nomme un autre
fichier, elles se compilent donc en mode strict sans `excluded_patterns`.

Ou depuis npm, par l'importmap :

```sh
php bin/console importmap:require @phil/ux-css/dist/phil-ux.css
```

## Avec npm

```sh
npm install @phil/ux-css
```

```js
import '@phil/ux-css';
```

## Un fichier copié

Sans Composer ni npm, copiez `dist/phil-ux.css` dans l'application, par exemple en `assets/styles/phil-ux.css`, et
mettez-le à jour comme une dépendance.

## Les sources ou le fichier unique

`dist/phil-ux.css` est le fichier unique : les sept couches intégrées. `css/phil-ux.css` est l'entrée des sources, qui
importe chaque fichier dans sa couche avec `@import url(…) layer(…)` ; une chaîne qui suit les `@import` peut la
prendre, et un site qui ne veut que certaines couches importe les fichiers dont il a besoin dans les mêmes couches.

## Les feuilles importées au besoin

`dist/families/<famille>.css`, les autres familles, et `dist/social.css`, les couleurs des marques, ne font pas partie
de `phil-ux.css` : un site lie ou importe celles dont il se sert, après elle. Chacune remplit ses propres couches.

```twig
<link rel="stylesheet" href="{{ asset('phil-ux/phil-ux.css') }}">
<link rel="stylesheet" href="{{ asset('phil-ux/social.css') }}">
```

## Les couches en cascade

```css
@layer phil.palette, phil.colors, phil.dimensions, phil.base, phil.layout, phil.components, phil.utilities;
```

Chaque style de phil-ux vit dans l'une de ces couches. Les styles d'un site, écrits hors de toute couche, l'emportent
sur toutes ; un site qui emploie ses propres couches les déclare après `phil.utilities`.
