<!-- phil-dev source-sha256=d81d323d7e82538e0438ef3f52022e597df5b12e8829ed90546eb2bcde773121 -->
# Installation

```sh
composer require phil/theme-builder
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring`, Twig, et phil/ux-css, sur les feuilles de jetons
duquel il construit. La page des thèmes a sa propre mise en place : voir [Page des thèmes](page.md).

## Un premier thème

Lire les feuilles de jetons de phil/ux-css, dans l'ordre de la cascade, puis peindre la marque :

```php
use Phil\ThemeBuilder\ThemeBuilder;

$tokens = 'vendor/phil/ux-css/css/tokens/';
$builder = ThemeBuilder::fromFiles($tokens.'palette.css', $tokens.'colors.css');

$theme = $builder->brand('#1a5fb4');                        // one colour, lightened in the dark scheme if it must be
$theme = $builder->brand('#1a5fb4', '#99c1f1');             // one for the light scheme, one for the dark
$theme = $builder->brand('#c01c28', '#f66151', 'danger');   // another role of the grid
```

Un site qui surcharge déjà des jetons passe sa propre feuille en dernier, pour que le thème soit vérifié sur ce que le
site sert : `ThemeBuilder::fromFiles($palette, $colors, 'assets/site-tokens.css')`, ou `new ThemeBuilder([$css, ...])`
avec le CSS déjà lu.

## Ce que contient un thème

`$theme->declarations` liste les propriétés personnalisées surchargées : toujours `--phil-color-<role>-fill-loud`, et
`--phil-color-<role>-on-loud` quand `$theme->usesContrastColor`. `$theme->violations` liste ce que `ContrastRule` a
trouvé sur le thème entier ; `$theme->isAccessible()` est vrai quand il n'y a rien. `$theme->css()` écrit les
surcharges dans une règle `:root`, à charger après les jetons de phil-ux, et lève `InaccessibleTheme` sur un thème en
échec.

Avec une seule couleur, le mode sombre la montre telle quelle quand elle atteint 3:1 sur les surfaces sombres et qu'un texte
se lit dessus ; sinon, la couleur plus claire la plus proche, de la même teinte, et `$theme->lightenedInDark` est vrai. Le
mode clair montre toujours la couleur saisie.

Une couleur peut encore échouer : un jaune pâle se perd sur une page blanche, et ni le blanc ni le noir ne se lisent sur un
rouge pur à la fois au repos et à l'appui. Les violations nomment le mode et l'état en faute, et `suggest()` donne la
couleur la plus proche de la même teinte qui convient, à proposer à la personne :

```php
$builder->suggest('#ff0000');                 // `oklch(…)`, a little darker or lighter
$builder->suggest('#ff0000', Scheme::Dark);   // Phil\UxCss\Token\Scheme
```

Elle rend la couleur elle-même quand elle convient déjà, et `null` quand aucune clarté de sa teinte ne convient.

## Le texte sur la couleur

Le texte sur le fond fort, `on-loud`, est un ton du rôle dans phil-ux. Sur une couleur de marque, ce ton peut ne pas
atteindre 4,5:1 : un texte pâle sur un rouge vif, par exemple. `on-loud` prend alors le blanc ou le noir, celui qui se lit
au repos, au survol et à l'appui, mode par mode ; quand aucun des deux ne se lit dans les trois états, celui que donne
`contrast-color()` en CSS, et les violations disent où il échoue. Le choix est écrit comme une couleur plutôt que comme
`contrast-color()`, pour que le navigateur serve la paire que `ContrastRule` a vérifiée.
