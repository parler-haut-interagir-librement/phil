# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `ThemeBuilder` | Reads the token sheets and builds themes on them: `brand()` paints the loud fill of a role, `palette()` generates tones and roles, `theme()` checks overrides already made; `suggest()` gives the nearest colour that works, `sheet()` the tokens. |
| `BrandTheme` | The role, the overrides, the violations, whether `on-loud` fell back and whether the dark scheme is lightened; `isAccessible()` and `css()`. |
| `Theme` | The overrides, the violations and the whole sheet; `isAccessible()`, `css()`, and `scopedCss()` for one part of a page. |
| `PaletteTheme` | The theme generated, its target, and where another tone stands for the colour typed. |
| `ContrastTarget` | What the generated texts must reach: `AA`, 4.5:1, or `AAA`, 7:1. |
| `BackgroundChoices`, `BackgroundChoice` | The backgrounds the theme names, each with its text and their contrast. |
| `ReadablePairs`, `ReadablePair` | The pairs of tones with enough contrast. |
| `ColorInput` | Reads a typed colour as OKLCH (`parse()`), sRGB channels (`fromSrgb()`), and writes a colour as the theme does (`format()`) or as `#rrggbb` (`toHex()`). |
| `ContrastColor` | White or black, whichever contrasts more with a background, as CSS `contrast-color()` gives. |
| `Format\DtcgFormat` | A theme as design tokens, written and read. |
| `Format\ShadcnFormat` | A theme as the variables of shadcn/ui, written and read. |
| `Format\ImportedTheme`, `Format\SkipReason` | A theme read from a file, and why some of its tokens are left out. |
| `Web\ThemePreviewController` | The theme page, its result alone, its stylesheet and its files. |
| `Web\ThemeChoice`, `Web\ThemePreview`, `Web\ThemeFile` | What the page is asked, what it shows, and the files it gives. |
| `Exception\ThemeBuilderExceptionInterface` | Every exception of the package. |
| `Exception\InvalidColorInput`, `Exception\ColorProblem` | A typed colour unreadable, translucent or outside the sRGB gamut; `$problem` says which. |
| `Exception\InvalidDeclaration` | An override that is not one plain value of a `--phil-…` property. |
| `Exception\UnreadableThemeFile` | A theme file of another format, or too large. |
| `Exception\UnknownRole` | A role the token sheets do not declare. |
| `Exception\InaccessibleTheme` | A theme asked for its stylesheet while it breaks the contrast rule. |

`UnreadableSheet` and `InvalidColor`, which `fromFiles()` and the methods that read a token sheet may throw, are of
phil/ux-css.
