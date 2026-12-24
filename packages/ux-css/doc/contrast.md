# The contrast rule

The tokens of phil-ux are tested against a contrast rule, and a site runs the same rule on its overrides.

## The rule

- **The palette**: every tone fits in sRGB; two tones whose numbers differ by 50 or more reach 4.5:1, by 40 or more
  3:1, whatever their hues.
- **The page**, in both schemes: the text, the muted text and the link reach 4.5:1 on the surface and on the raised
  surface; the surface reaches 4.5:1 on the text, for an inverted tooltip; the focus ring reaches 3:1 on both surfaces.
  The two highest levels of the activity calendar reach 3:1 on the surface, and two levels apart 3:1 on each other.
- **The grid**, for every role, in both schemes: `on-quiet` on `fill-quiet`, `on-loud` on `fill-loud` and `on-quiet` on
  both surfaces, for a ghost or outlined control and an error message, reach 4.5:1; `border-loud` and `fill-loud`, for
  the edge of a control or of a selected row, a gauge and a switch, reach 3:1 on both surfaces.
- **The states**, for every role, in both schemes: under the pointer and pressed, `on-loud` on `fill-loud` and
  `on-quiet` on `fill-quiet` still reach 4.5:1, the fill mixed towards the text by `--phil-mix-hover` and
  `--phil-mix-active`; the text of the page reaches 4.5:1 on `fill-quiet`, for a row or an item under the pointer, and
  the focus ring 3:1, for one drawn inside a row. Disabled, at `--phil-opacity-disabled` over the surface, both pairs
  and the text of the page reach 3:1: WCAG asks nothing of a disabled control, but it is still read.

The ratios are those of WCAG 2.2, success criteria 1.4.3 and 1.4.11: the relative luminance of each colour, converted
from OKLCH through OKLab to linear sRGB and clipped to the gamut. A fill is mixed in OKLCH, as `color-mix()` does, and an
opacity blended in sRGB, as browsers do.

## Checking a site's overrides

```php
use Phil\UxCss\Contrast\ContrastRule;
use Phil\UxCss\Contrast\Pair;
use Phil\UxCss\Contrast\State;
use Phil\UxCss\Token\TokenSheet;

$sheet = TokenSheet::fromFiles(
    'vendor/phil/ux-css/css/tokens/palette.css',
    'vendor/phil/ux-css/css/tokens/colors.css',
    'assets/styles/colors.css',          // the site's overrides, read last
);

$violations = new ContrastRule([
    new Pair('--app-color-badge', '--phil-color-surface', ContrastRule::NON_TEXT),
    new Pair('--app-on-buy', '--app-buy', ContrastRule::TEXT, State::Hover),
])->check($sheet);

foreach ($violations as $violation) {
    echo $violation, "\n";               // --phil-color-link on --phil-color-surface (dark): 3.12:1, below 4.5:1
}
```

In a PHPUnit test, assert that the list is empty. A pair names its `State`, `Rest` by default, `Hover`, `Active` or
`Disabled`. A sheet that does not declare `--phil-mix-hover`, `--phil-mix-active` or `--phil-opacity-disabled` is
checked with those of phil-ux; add `css/tokens/dimensions.css`, or the site's, to check others.

## Forced colours

Where the system forces its colours, as the high contrast themes of Windows do, no token is used: a fill is dropped and
every border is drawn, the transparent ones too. What is pressed, current, checked or selected then takes `Highlight`
and `HighlightText`, a gauge takes an edge, a busy button hides its label under its ring, and a swatch or a level of a
calendar keeps its colour. The browser tests of `phil/ux-kit-bundle` check it on the recipes.

`TokenSheet` reads the declarations only, the later one of a name winning; it follows `var()`, their fallbacks and
`light-dark()`, the first value in the light scheme and the second in the dark one. A property that does not end on an
`oklch()` colour, or that loops, resolves to nothing, and a pair that needs it is reported.
