<!-- phil-dev source-sha256=f8778b4216d25dd2efbcb4e7013e4b5d5519011feafd58c4f4ed3b1f0cdf3f14 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `ThemeBuilder` | Lit les feuilles de jetons et construit des thèmes dessus : `brand()` peint le fond fort d'un rôle, `palette()` génère des tons et des rôles, `theme()` vérifie des surcharges déjà faites ; `suggest()` donne la couleur la plus proche qui convient, `sheet()` les jetons. |
| `BrandTheme` | Le rôle, les surcharges, les violations, si `on-loud` s'est replié et si le mode sombre est éclairci ; `isAccessible()` et `css()`. |
| `Theme` | Les surcharges, les violations et la feuille entière ; `isAccessible()`, `css()`, et `scopedCss()` pour une partie d'une page. |
| `PaletteTheme` | Le thème généré, sa cible, et où un autre ton remplace la couleur saisie. |
| `ContrastTarget` | Ce que les textes générés doivent atteindre : `AA`, 4,5:1, ou `AAA`, 7:1. |
| `BackgroundChoices`, `BackgroundChoice` | Les fonds que le thème nomme, chacun avec son texte et leur contraste. |
| `ReadablePairs`, `ReadablePair` | Les paires de tons assez contrastées. |
| `ColorInput` | Lit une couleur saisie en OKLCH (`parse()`), des canaux sRGB (`fromSrgb()`), et écrit une couleur comme le fait le thème (`format()`) ou en `#rrggbb` (`toHex()`). |
| `ContrastColor` | Blanc ou noir, celui qui contraste le plus avec un fond, comme le donne `contrast-color()` en CSS. |
| `Format\DtcgFormat` | Un thème en jetons de conception, écrit et lu. |
| `Format\ShadcnFormat` | Un thème en variables de shadcn/ui, écrit et lu. |
| `Format\ImportedTheme`, `Format\SkipReason` | Un thème lu d'un fichier, et pourquoi certains de ses jetons sont laissés de côté. |
| `Web\ThemePreviewController` | La page des thèmes, son résultat seul, sa feuille de style et ses fichiers. |
| `Web\ThemeChoice`, `Web\ThemePreview`, `Web\ThemeFile` | Ce qu'on demande à la page, ce qu'elle montre, et les fichiers qu'elle donne. |
| `Exception\ThemeBuilderExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidColorInput`, `Exception\ColorProblem` | Une couleur saisie illisible, translucide ou hors de la gamme sRGB ; `$problem` dit laquelle. |
| `Exception\InvalidDeclaration` | Une surcharge qui n'est pas une simple valeur d'une propriété `--phil-…`. |
| `Exception\UnreadableThemeFile` | Un fichier de thème d'un autre format, ou trop gros. |
| `Exception\UnknownRole` | Un rôle que les feuilles de jetons ne déclarent pas. |
| `Exception\InaccessibleTheme` | Un thème à qui l'on demande sa feuille de style alors qu'il enfreint la règle de contraste. |

`UnreadableSheet` et `InvalidColor`, que `fromFiles()` et les méthodes qui lisent une feuille de jetons peuvent lever, sont
de phil/ux-css.
