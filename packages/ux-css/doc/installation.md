# Installation

## Requirements

| Requirement | Why |
|---|---|
| A browser of September 2024 or later | Cascade layers, `light-dark()`, `oklch()` and relative colours, `:has()`, `svh` and `dvh`, `text-wrap` |
| PHP 8.5 or later, for the contrast rule only | Readonly classes, typed constants, `array_all()` |

## Browsers

The target is [Baseline](https://web.dev/baseline) newly available: what the current Chrome, Edge, Firefox and Safari all
have is used as it is. What only some have is used where the page works without it. As of December 2026:

| Not yet in Baseline | What it adds | Elsewhere |
|---|---|---|
| `appearance: base-select` | The list of a `select` dressed as the page | The native `select` |
| `interpolate-size` | `details` that opens to its height with an animation | It opens at once |
| A typed `attr()` | A colour, a ratio or a place read from a `data-*` attribute | The value of the variant, or the property a class sets |
| `::scroll-marker`, `::scroll-button()` | The markers and buttons of a gallery laid out as a carousel | The row scrolls by touch, by pointer and by the arrows |
| `display: grid-lanes` | The columns of `isMasonry` filled without a gap | A grid, each row as tall as its tallest child |

A feature leaves this table when Baseline counts it as newly available.

## With AssetMapper

```sh
composer require phil/ux-css
```

The package is a library, not a bundle: the application maps its `dist/` directory, once. Its Symfony Flex recipe does
it with a file of its own, `config/packages/phil_ux_css.yaml`, which AssetMapper merges with the paths the application
already lists. The recipe lives in the recipes repository of PHIL, under `phil/ux-css/<version>/`, read once the
application lists that repository in `extra.symfony.endpoint`, as its README says. Without it, write the mapping by
hand:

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

`asset-map:compile` takes every sheet of `dist/`, those the site does not link included: each names no other file, so it
compiles in strict mode with no `excluded_patterns`.

Or from npm, through the importmap:

```sh
php bin/console importmap:require @phil/ux-css/dist/phil-ux.css
```

## With npm

```sh
npm install @phil/ux-css
```

```js
import '@phil/ux-css';
```

## A copied file

Without Composer nor npm, copy `dist/phil-ux.css` into the application, for instance as `assets/styles/phil-ux.css`,
and update it as a dependency.

## The sources or the single file

`dist/phil-ux.css` is the single file: the seven layers inlined. `css/phil-ux.css` is the entry of the sources, which
imports each file into its layer with `@import url(…) layer(…)`; a pipeline that follows `@import` can take it, and a
site that wants only some layers imports the files it needs into the same layers.

## The sheets imported on demand

`dist/families/<family>.css`, the other families, and `dist/social.css`, the colours of the brands, are not part of
`phil-ux.css`: a site links or imports those it uses, after it. Each fills its own layers.

```twig
<link rel="stylesheet" href="{{ asset('phil-ux/phil-ux.css') }}">
<link rel="stylesheet" href="{{ asset('phil-ux/social.css') }}">
```

## The cascade layers

```css
@layer phil.palette, phil.colors, phil.dimensions, phil.base, phil.layout, phil.components, phil.utilities;
```

Every style of phil-ux lives in one of these layers. A site's styles, written outside any layer, win over them all;
a site that uses layers of its own declares them after `phil.utilities`.
