# Testing

| Area | What is covered |
|---|---|
| `Oklch` | The ways CSS writes it, what it refuses, the conversion to linear sRGB, the gamut and its tolerance, the luminance clipped, the contrast both ways, a mix by the shorter arc of the hue, an opacity blended in sRGB |
| `TokenSheet` | The later declaration winning, comments, files, the tones and the roles found, `var()` with fallbacks, `light-dark()`, whatever their case and lines, a function that is not the whole value, nesting counted towards the limit, loops and dangling names |
| `ContrastRule` | The pairs listed, a pair below its minimum in each scheme, a token that does not resolve, the palette's 40 and 50 gaps, the gamut, each state, with the shares of the sheet or those of phil-ux, a share that cannot be read |
| `StylesheetBundler` | Each layered import inlined, the others left, a missing file, an import outside the directory of the entry, `dist/phil-ux.css` up to date |
| `Calc` | Numbers, lengths, durations, `calc()` and its operators, precedence and parentheses, `var()` followed and computed once, what has no value, the bounds on the text, its pieces and the depth of `var()` |
| `DesignTokens` | Each type of the format, aliases, `light-dark()` and its dark value, a zero among lengths, what is left out, the prefix, the order, names of digits as objects, rounding, phil-ux's tokens, `dist/tokens.json` up to date |
| The theme | The contrast rule on the package's tokens, the numbering of the palette, the grid of each role in both schemes, colours and dimensions in separate layers, the t-shirt scales and their multipliers, the touch targets |
| The families | A sheet per family of Tailwind CSS and Open Props but those of the palette, thirteen tones numbered by lightness, the contrast rule with the palette and each other, the `phil.palette` layer, the credit of the source, `dist/families/` up to date |
| The colours of the brands | A token per kind of address of `phil/url` but the website, in OKLCH within sRGB, each the hexadecimal colour written beside it, the colours of Open Props kept, that of Instagram after Simple Icons, a halo where a brand falls below 3:1 on a surface, the icon dressed and never the text, forced colours, `dist/social.css` up to date |
| `package.json` | The version at the top of the changelog, the next one or the last one released |
| AssetMapper | Each sheet of `dist/` compiled by its CSS compiler in strict mode, as `asset-map:compile` does in production, and left unchanged |
| The stylesheets | The entry's layers and imports, every `var()` declared or with a fallback, every class named `isX` or `hasX` and documented, an animation only where reduced motion is handled, the elements and Symfony's form markup dressed, a part with its own `data-theme` reading its colours again, the light scheme on paper, an `svg` in the line of a text only, the components the kit relies on, no colour of their own nor palette read in the layers, logical directions, the print fallback, the tones and sizes last |

```sh
vendor/bin/phpunit packages/ux-css/tests
php packages/ux-css/bin/build.php    # after a change under css/
```

Two fuzz targets read inputs nobody wrote, from the seeds of `tests/Fuzz/corpus/<target>`: `calc`, a finite quantity
or none, and `design-tokens`, every property a token or left out and the file encoded as JSON:

```sh
composer fuzz -- calc design-tokens
```
