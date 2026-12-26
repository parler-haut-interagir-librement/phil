# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Check pairs of your own | Pass `new ContrastRule([new Pair($foreground, $background, $minimum), ...])` of phil/ux-css as the second argument of `ThemeBuilder`. |
| Check on a site's overrides | Give the site's token sheet after those of phil-ux, to `fromFiles()` or to the constructor. |
| Paint a role of your own | Declare its grid in a sheet — `--phil-color-<role>-fill-quiet` and the rest —, give that sheet to the builder, and name the role in `brand()`. |
| Show the recipes of the site in the preview | Put your own `_preview.html.twig` in a directory given to the Twig namespace `PhilThemeBuilder` before that of the package: see [Theme page](page.md). |
| Keep a theme | Keep `$theme->declarations`, and give them back to `ThemeBuilder::theme()`: see [Files](files.md). |
| Translate the violations | Read each `Violation` of phil/ux-css — its properties, scheme, ratio and minimum —; its string is English, for logs. |
