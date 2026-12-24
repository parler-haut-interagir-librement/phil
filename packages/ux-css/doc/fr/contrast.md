<!-- phil-dev source-sha256=1268177c45fbe66996a865fcddcc68924f04dc8ef5984f63464da7ee566262cc -->
# La règle de contraste

Les jetons de phil-ux sont testés contre une règle de contraste, et un site passe la même règle sur ses surcharges.

## La règle

- **La palette** : chaque ton tient dans sRGB ; deux tons dont les numéros diffèrent de 50 ou plus atteignent 4,5:1,
  de 40 ou plus 3:1, quelles que soient leurs teintes.
- **La page**, dans les deux schémas : le texte, le texte atténué et le lien atteignent 4,5:1 sur la surface et sur la
  surface surélevée ; la surface atteint 4,5:1 sur le texte, pour une infobulle inversée ; l'anneau de focus atteint
  3:1 sur les deux surfaces. Les deux niveaux les plus hauts du calendrier d'activité atteignent 3:1 sur la surface,
  et deux niveaux d'écart 3:1 l'un sur l'autre.
- **La grille**, pour chaque rôle, dans les deux schémas : `on-quiet` sur `fill-quiet`, `on-loud` sur `fill-loud` et
  `on-quiet` sur les deux surfaces, pour un contrôle fantôme ou en contour et un message d'erreur, atteignent 4,5:1 ;
  `border-loud` et `fill-loud`, pour le bord d'un contrôle ou d'une ligne sélectionnée, une jauge et un interrupteur,
  atteignent 3:1 sur les deux surfaces.
- **Les états**, pour chaque rôle, dans les deux schémas : sous le pointeur et enfoncé, `on-loud` sur `fill-loud` et
  `on-quiet` sur `fill-quiet` atteignent encore 4,5:1, le remplissage mêlé à la couleur du texte par `--phil-mix-hover`
  et `--phil-mix-active` ; le texte de la page atteint 4,5:1 sur `fill-quiet`, pour une ligne ou un élément sous le
  pointeur, et l'anneau de focus 3:1, pour celui qui se dessine dans une ligne. Désactivés, à `--phil-opacity-disabled`
  sur la surface, les deux paires et le texte de la page atteignent 3:1 : les WCAG ne demandent rien d'un contrôle
  désactivé, mais on le lit quand même.

Les rapports sont ceux des WCAG 2.2, critères de succès 1.4.3 et 1.4.11 : la luminance relative de chaque couleur,
convertie d'OKLCH par OKLab en sRGB linéaire et écrêtée à la gamme. Un remplissage est mêlé en OKLCH, comme le fait
`color-mix()`, et une opacité en sRGB, comme le font les navigateurs.

## Vérifier les surcharges d'un site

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

Dans un test PHPUnit, vérifiez que la liste est vide. Une paire nomme son `State`, `Rest` par défaut, `Hover`, `Active`
ou `Disabled`. Une feuille qui ne déclare pas `--phil-mix-hover`, `--phil-mix-active` ou `--phil-opacity-disabled` est
vérifiée avec ceux de phil-ux ; ajoutez `css/tokens/dimensions.css`, ou celle du site, pour en vérifier d'autres.

## Couleurs forcées

Là où le système force ses couleurs, comme les thèmes à contraste élevé de Windows, aucun jeton ne sert : un remplissage
disparaît et toute bordure se dessine, même transparente. Ce qui est enfoncé, courant, coché ou sélectionné prend alors
`Highlight` et `HighlightText`, une jauge prend un bord, un bouton occupé cache son libellé sous son anneau, et un
échantillon ou un niveau de calendrier garde sa couleur. Les tests navigateur de `phil/ux-kit-bundle` le vérifient sur
les recettes.

`TokenSheet` ne lit que les déclarations, la dernière d'un nom l'emportant ; il suit `var()`, leurs replis et
`light-dark()`, la première valeur dans le schéma clair et la seconde dans le sombre. Une propriété qui n'aboutit pas à
une couleur `oklch()`, ou qui boucle, ne se résout en rien, et une paire qui en a besoin est signalée.
