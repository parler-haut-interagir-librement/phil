<!-- phil-dev source-sha256=ebf9e3860cb82f862f24c9c976eef8fd91aa989146396b25f9968549ce6cf64a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/theme-builder` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-26

### Ajouté

- `ColorInput` : une couleur saisie en `#rgb`, `#rrggbb` ou `oklch(L C H)`, lue en OKLCH arrondie aux chiffres écrits ;
  64 caractères au plus ; une couleur translucide, une chroma négative ou une couleur hors de la gamme sRGB refusée par
  `InvalidColorInput`, dont `$problem` dit pourquoi.
- `ThemeBuilder::brand()` : le fond fort d'un rôle peint d'une couleur, ou d'une par mode avec `light-dark()`. Le texte
  dessus se lit au repos, au survol et à l'appui : celui du rôle, ou du blanc ou du noir. Une couleur seule est éclaircie en
  mode sombre, à la même teinte, là où elle ne se lirait pas.
- `ThemeBuilder::suggest()` : la couleur la plus proche de la même teinte qui convient.
- `ThemeBuilder::palette()` : treize tons à partir d'une ou deux couleurs, le rôle `brand`, les liens et un rôle `accent`,
  leurs textes à 4,5:1 ou à 7:1 (`ContrastTarget`), sur les couleurs écrites comme sur celles que montre un écran de
  8 bits par canal.
- `ThemeBuilder::theme()` : un thème gardé par l'application, vérifié de nouveau.
- Le thème entier vérifié par `ContrastRule` de phil/ux-css 0.9 ; `css()` refuse un thème en échec par `InaccessibleTheme`,
  `Theme::scopedCss()` le montre sur une partie d'une page.
- `BackgroundChoices` : les fonds qu'un thème nomme, avec le contraste de leur texte. `ReadablePairs` : les paires de tons
  assez contrastées.
- `DtcgFormat` et `ShadcnFormat` : un thème écrit et lu en jetons de conception (DTCG 2025.10) et en variables de
  shadcn/ui ; ce qui n'est pas lu est nommé avec sa raison.
- La page des thèmes, utilisable sans JavaScript, avec son aperçu dans les deux modes et ses textes en anglais et en
  français, et deux contrôleurs Stimulus : une couleur choisie en OKLCH avec des curseurs natifs, et l'aperçu redessiné à
  mesure.
- `ContrastColor::against()` : blanc ou noir, comme le donne `contrast-color()` en CSS.
- Les cibles de fuzz `color-input`, `dtcg-format` et `shadcn-format`.
