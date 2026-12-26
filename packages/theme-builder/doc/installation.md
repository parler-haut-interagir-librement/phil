# Installation

```sh
composer require phil/theme-builder
```

The package needs PHP 8.5 or later with `ext-mbstring`, Twig and phil/ux-css, whose token sheets it builds on. The theme
page has its own setup: see [Theme page](page.md).

## A first theme

Read the token sheets of phil/ux-css, in cascade order, then paint the brand:

```php
use Phil\ThemeBuilder\ThemeBuilder;

$tokens = 'vendor/phil/ux-css/css/tokens/';
$builder = ThemeBuilder::fromFiles($tokens.'palette.css', $tokens.'colors.css');

$theme = $builder->brand('#1a5fb4');                        // one colour, lightened in the dark scheme if it must be
$theme = $builder->brand('#1a5fb4', '#99c1f1');             // one for the light scheme, one for the dark
$theme = $builder->brand('#c01c28', '#f66151', 'danger');   // another role of the grid
```

A site that already overrides tokens passes its own sheet last, so the theme is checked on what the site serves:
`ThemeBuilder::fromFiles($palette, $colors, 'assets/site-tokens.css')`, or `new ThemeBuilder([$css, ...])` with the
CSS already read.

## What a theme holds

`$theme->declarations` lists the custom properties overridden: always `--phil-color-<role>-fill-loud`, and
`--phil-color-<role>-on-loud` when `$theme->usesContrastColor`. `$theme->violations` lists what `ContrastRule` found on
the whole theme; `$theme->isAccessible()` is true when there is nothing. `$theme->css()` writes the overrides in a
`:root` rule, to load after the tokens of phil-ux, and throws `InaccessibleTheme` on a failing theme.

With one colour, the dark scheme shows it as typed when it reaches 3:1 on the dark surfaces and a text reads on it; if not,
the nearest lighter colour of the same hue, and `$theme->lightenedInDark` is true. The light scheme always shows the
colour typed.

A colour may still fail: a pale yellow is lost on a white page, and neither white nor black reads on a pure red both at rest
and pressed. The violations name the scheme and the state at fault, and `suggest()` gives the nearest colour of the same
hue that works, to offer the person:

```php
$builder->suggest('#ff0000');                 // `oklch(…)`, a little darker or lighter
$builder->suggest('#ff0000', Scheme::Dark);   // Phil\UxCss\Token\Scheme
```

It returns the colour itself when it already works, and `null` when no lightness of its hue does.

## The text on the colour

The text on the loud fill, `on-loud`, is a tone of the role in phil-ux. On a brand colour that tone may not reach 4.5:1:
a pale text on a bright red, for instance. `on-loud` then takes white or black, whichever reads at rest, under the pointer
and pressed, scheme by scheme; when neither reads in the three states, the one CSS `contrast-color()` gives, and the
violations say where it fails. The choice is written as a colour rather than as `contrast-color()`, so the browser serves
the pair `ContrastRule` checked.
