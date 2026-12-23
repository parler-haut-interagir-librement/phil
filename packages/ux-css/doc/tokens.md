# Tokens

Every token is a custom property of `:root` named `--phil-*`, in one of three files: `css/tokens/dimensions.css`,
`css/tokens/palette.css` and `css/tokens/colors.css`, each in its own layer. The CSS is the source; `dist/tokens.json`
gives the same tokens to design tools, in the format of the Design Tokens Community Group — see
[The tokens as JSON](#the-tokens-as-json).

## The scales

Each scale is computed from one unit and a global multiplier, so a site changes a whole scale at once.

| Multiplier | Default | Changes |
|---|---|---|
| `--phil-scale` | `1` | The spaces and the radii |
| `--phil-scale-space` | `var(--phil-scale)` | The spaces |
| `--phil-scale-text` | `1` | The text sizes |
| `--phil-scale-radius` | `var(--phil-scale)` | The radii |

| Scale | Sizes | Unit |
|---|---|---|
| `--phil-space-*` | `3xs` (⅛) `2xs` (¼) `xs` (½) `sm` (¾) `md` (1) `lg` (1½) `xl` (2) `2xl` (3) `3xl` (4) `4xl` (6) | `--phil-space-unit`, 1rem |
| `--phil-text-*` | `xs` `sm` `md` `lg` `xl` `2xl` `3xl` `4xl` | `--phil-text-md`, 1rem, on the ratio `--phil-text-ratio` (1.25) |
| `--phil-radius-*` | `none` `sm` (1) `md` (2) `lg` (4) `xl` (6) `full` | `--phil-radius-unit`, 0.25rem |
| `--phil-shadow-*` | `sm` `md` `lg` | Their colour is `--phil-color-shadow` |

The other dimensions: `--phil-leading-tight` and `--phil-leading-md`, `--phil-measure` (65ch) and
`--phil-measure-narrow` (36ch), the font stacks `--phil-font-sans`, `--phil-font-serif` and `--phil-font-mono` — the
system's own, nothing downloaded —, `--phil-focus-width` and `--phil-focus-offset`, the durations
`--phil-duration-sm`, `-md`, `-lg` and `-loop`, and the easings `--phil-ease-out` and `--phil-ease-in-out`.

| Token | Default | For |
|---|---|---|
| `--phil-weight-regular`, `-medium`, `-bold` | 400, 500, 700 | Font weights |
| `--phil-border-sm`, `-md`, `-lg` | 1px, 2px, 0.25rem | Lines and rules |
| `--phil-control-sm`, `-md`, `-lg` | 2rem, 2.75rem, 3.25rem | The height of a control; `md` is a touch target |
| `--phil-check-size` | 1.5rem | A check box, a radio, the height of a switch |
| `--phil-panel-sm`, `-md`, `-lg` | 20rem, 32rem, 48rem | The width of a menu, a dialog, a sheet |
| `--phil-z-raised`, `--phil-z-overlay` | 1, 10 | Stacking inside the page |
| `--phil-opacity-disabled` | 0.62 | What is disabled, its text at 3:1 or more, a skeleton's pulse |
| `--phil-mix-hover`, `--phil-mix-active` | 12 %, 24 % | How far a fill moves towards the text colour |

## The palette

Seven hues — `neutral`, `brand`, `red`, `green`, `amber`, `blue`, `violet` — of thirteen tones each, numbered by their
OKLCH lightness: `--phil-brand-40` is `oklch(0.40 …)`. Neutral `15`, `#090B10`, is the surface of the dark scheme, and
neutral `99` the near-white of the page.

| Number | 05 | 10 | 15 | 20 | 30 | 40 | 50 | 60 | 70 | 80 | 90 | 95 | 99 |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Lightness | 0.05 | 0.10 | 0.15 | 0.20 | 0.30 | 0.40 | 0.50 | 0.60 | 0.70 | 0.80 | 0.90 | 0.95 | 0.99 |

Because the number is the lightness, the difference of two numbers gives the contrast, whatever the hues:

| Difference | Contrast reached | For |
|---|---|---|
| 50 or more | 4.5:1 | Text of any size |
| 40 or more | 3:1 | Large text, borders, icons, focus rings |

On the dark surface, neutral 15, the text, neutral 95, reaches 17:1 and the muted text, neutral 70, 7.3:1: both clear
the 7:1 of success criterion 1.4.6.

Each chroma is the hue's own, held within the sRGB gamut at every lightness, so a tone looks the same on every screen.

## The other families

Twenty-five more families, one sheet each under `css/families/` (and `dist/families/`), which a site imports only if it
uses them: the families of Tailwind CSS, `cyan`, `emerald`, `fuchsia`, `gray`, `indigo`, `lime`, `mauve`, `mist`,
`olive`, `orange`, `pink`, `purple`, `rose`, `sky`, `slate`, `stone`, `taupe`, `teal`, `yellow`, `zinc`, and those Open
Props adds, `brown`, `camo`, `choco`, `jungle`, `sand`. Where Tailwind CSS names a family the palette also has —
`neutral`, `red`, `green`, `amber`, `blue`, `violet` —, the palette keeps its own hue, since the roles read it.

```css
@import url("phil-ux/phil-ux.css");
@import url("phil-ux/families/teal.css");   /* --phil-teal-05 … --phil-teal-99 */
```

Each family has the thirteen tones of the palette, numbered by their lightness, and the same rule: two tones 50 apart,
of any families, reach 4.5:1, 40 apart 3:1. The hue and the chroma of each tone follow the family of its source at that
lightness, not its values: the chroma is lowered where the tone would leave sRGB or break the rule. Tone 15 lies halfway
between 10 and 20, and 99 keeps a fifth of the chroma of 95, on its way to white. Each sheet fills the `phil.palette`
layer itself, so it is imported without `layer()`, after `phil-ux.css`.

The components never read a family, nor the palette: a site gives a family to a role in its own stylesheet.

```css
:root {
    --phil-color-info-fill-loud: light-dark(var(--phil-teal-40), var(--phil-teal-70));
}
```

The families come from Tailwind CSS (MIT License, Copyright (c) Tailwind Labs, Inc.) and Open Props (MIT License,
Copyright (c) 2021 Adam Argyle); each sheet credits its own.

## The colours of the brands

`css/social.css` (and `dist/social.css`), which a site imports only if it shows the icons of social networks and other
platforms, holds one token per international kind of address of `phil/url`, named after the value of its
`KnownUrlType`: `--phil-social-facebook`, `--phil-social-youtube`, `--phil-social-mastodon`… The website, which is no
brand, has none. `--phil-brand-*` stays the brand of the site.

```css
@import url("phil-ux/phil-ux.css");
@import url("phil-ux/social.css");
```

An element marked `data-url-type="<kind>"`, as `link_tag()` of `phil/url-bundle` writes it, paints the `svg` of its
icon in the colour of the brand, with no class nor `style` attribute; its text keeps the colour of links.

```html
<a href="https://www.youtube.com/@phil" data-url-type="youtube"><svg aria-hidden="true">…</svg> YouTube</a>
```

The colour is decorative: the name of the platform is always written, at least for screen readers. A brand below 3:1
on the surface of a scheme — the black of X, Threads, GitHub, Patreon and Wikipedia, the navy of Tumblr in dark; the
pale blue of Vimeo and the greens of Spotify, Kickstarter and Linktree in light — gets a halo, a contour in the colour
of text, so its shape stays visible. As a fill under white text, only Facebook, Pinterest, Twitch and Discord would
reach 4.5:1, so the sheet never fills with a brand. In forced colours, the icon takes the colour of text.

| Source | Kinds |
|---|---|
| Open Props (MIT License) | `facebook`, `youtube`, `tiktok`, `twitch`, `pinterest`, `reddit`, `discord`, `spotify` |
| Simple Icons (CC0-1.0), after the brand resources of Meta | `instagram` |
| The brand guidelines of each platform | `x`, `threads`, `bluesky`, `linkedin`, `vimeo`, `tumblr`, `flickr`, `github`, `soundcloud`, `bandcamp`, `patreon`, `kickstarter`, `etsy`, `linktree`, `wikipedia`, `mastodon` |

The value of each brand, its hexadecimal colour and its source are written beside its token in `social.css`.

## The colour roles

Components read roles, never the palette. Each role is `light-dark(<light tone>, <dark tone>)`.

| Role | Light | Dark |
|---|---|---|
| `--phil-color-surface` | neutral 99 | neutral 15 |
| `--phil-color-surface-raised` | neutral 95 | neutral 20 |
| `--phil-color-text` | neutral 10 | neutral 95 |
| `--phil-color-text-muted` | neutral 40 | neutral 70 |
| `--phil-color-link` | brand 40 | brand 70 |
| `--phil-color-focus` | blue 50 | blue 70 |
| `--phil-color-border` | neutral 80 | neutral 30 |
| `--phil-color-shadow` | black at 12 % | black at 50 % |
| `--phil-color-backdrop` | black at 40 % | black at 60 % |
| `--phil-color-veil` | black at 72 % | black at 72 % |
| `--phil-color-on-veil` | white (lightness 0.99) | white (lightness 0.99) |
| `--phil-color-activity-0` | neutral 95 | neutral 20 |
| `--phil-color-activity-1` | brand 90 | brand 30 |
| `--phil-color-activity-2` | brand 70 | brand 50 |
| `--phil-color-activity-3` | brand 50 | brand 70 |
| `--phil-color-activity-4` | brand 30 | brand 90 |

### The grid

Six roles — `brand`, `neutral`, `danger` (red), `success` (green), `warning` (amber), `info` (blue) — each have six
colours: a fill, a border and the colour on that fill, each quiet (a tint) or loud (solid).

| Part | Light | Dark | Use |
|---|---|---|---|
| `fill-quiet` | 95 | 20 | The background of a tint: a notice, a selected row |
| `fill-loud` | 40 | 70 | The background of a solid: a primary button |
| `border-quiet` | 80 | 30 | A decorative border |
| `border-loud` | 50 | 60 | A border that must be seen, 3:1 on the surface |
| `on-quiet` | 30 | 90 | Text and icons on `fill-quiet` |
| `on-loud` | 95 | 10 | Text and icons on `fill-loud` |

```css
.isNotice {
    color: var(--phil-color-info-on-quiet);
    background: var(--phil-color-info-fill-quiet);
    border: 1px solid var(--phil-color-info-border-loud);
}
```

## The tokens as JSON

`dist/tokens.json` holds the tokens in the format of the W3C Design Tokens Community Group (2025.10), which design
tools read and write. It is generated from the CSS, which stays the source, by the same command as the single file:

```sh
php bin/build.php    # from the package, after a change under css/
```

The tests compare it with an export of the sources and fail while it is stale, so the continuous integration catches
a CSS change without its JSON. The npm package exports it as `@phil/ux-css/tokens.json`.

| CSS | JSON |
|---|---|
| `--phil-space-sm` | The token `sm` of the group `space`: the first word is the group, the rest the name |
| `--phil-scale` | The token `$root` of the group `scale`: a name of one word |
| `var(--phil-brand-40)` | The alias `{brand.40}`, of the type of what it names |
| `oklch(0.40 0.058 195 / 0.5)` | A `color`: `{"colorSpace": "oklch", "components": [0.4, 0.058, 195], "alpha": 0.5}` |
| `light-dark(A, B)` | The value of `A`; the value of `B` under `dark` in the token's extension |
| `1rem`, `2px` and `calc()` of them | A `dimension`, `calc()` computed at the default multipliers: `{"value": 0.75, "unit": "rem"}` |
| `150ms`, `1s` | A `duration` |
| `1.25`, `10` | A `number`; a `fontWeight` in the group `weight` |
| A list of fonts | A `fontFamily`, each family unquoted |
| `cubic-bezier(…)` | A `cubicBezier` |
| `0 1px 2px var(--phil-color-shadow)`, and lists of them | A `shadow`, or a list of shadows, each colour an alias or a value |
| `0` among the lengths of a group | A `dimension` of `0px` |

Each token carries, under the extension `ca.ph-il.phil-ux`, its custom property and its CSS as written, so that a tool
writing CSS back keeps the formulas:

```json
"sm": {
    "$type": "dimension",
    "$value": {"value": 0.75, "unit": "rem"},
    "$extensions": {
        "ca.ph-il.phil-ux": {"property": "--phil-space-sm", "css": "calc(var(--phil-space-unit) * 0.75)"}
    }
}
```

A value the format has no type for is left out, and named in the extension of the file: `--phil-measure` and
`--phil-measure-narrow`, in `ch`, and `--phil-mix-hover` and `--phil-mix-active`, in percent. `calc()` is computed
only where it is plain arithmetic of one unit — `+`, `-`, `*`, `/`, parentheses and `var()` —, within bounds on its
length, its pieces and the depth of `var()`; `Token\DesignTokens` does the export and `Token\Calc` the arithmetic, for
a site that exports its own overrides:

```php
use Phil\UxCss\Token\DesignTokens;
use Phil\UxCss\Token\TokenSheet;

$sources = [...DesignTokens::sources('vendor/phil/ux-css/css'), 'assets/theme.css'];
$json = DesignTokens::fromSheet(TokenSheet::fromFiles(...$sources))->toJson();
```
