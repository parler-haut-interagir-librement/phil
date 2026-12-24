# ThemeSwitcher

The choice of the colour scheme, light, dark or the system's, kept in the browser and written on the page before it is first painted.

```twig {"preview":true}
<twig:ThemeSwitcher />
```

## Installation

::: installation

## Usage

```twig
{# in the head, before the stylesheets #}
<twig:ThemeSwitcher:Script />

{# where the reader chooses #}
<twig:ThemeSwitcher />
```

### One part of the page

With `isScoped`, it changes the element whose id is `scope`, light or dark, and keeps nothing: a scene, a preview.

```twig
<twig:ThemeSwitcher :isScoped="true" scope="scene" name="scene-theme" />
<div id="scene" data-theme="light">…</div>
```

Give the element its own background and text colour, or it keeps those it inherits from the page.

## Accessibility

Three radio buttons in a group named by its legend, each with its visible name, used with the keys of the browser. The group stays hidden without a script, which it needs. The script of the head writes the stored scheme before the first paint, so the page never flashes in the other one.

## Texts

The words come from the `phil_ux_kit` catalogs of the bundle, in English and in French, in the language of the page; the
application overrides any of them in its own catalog: `theme_switcher.label`, `theme_switcher.light`,
`theme_switcher.dark` and `theme_switcher.system`. `label`, `lightLabel`, `darkLabel` and `systemLabel` replace one for
a single page.
