<!-- phil-dev source-sha256=a146cd42572c3a0c31e63b5ae720a140deeba077935f6acde97da0556bb3c5b7 -->
# Palette

`palette()` génère les tons d'une couleur et en peint les rôles :

```php
use Phil\ThemeBuilder\ContrastTarget;

$palette = $builder->palette('#1a5fb4');                                  // the brand
$palette = $builder->palette('#1a5fb4', '#7a3e9d');                       // and a role `accent`
$palette = $builder->palette('#1a5fb4', target: ContrastTarget::AAA);     // texts at 7:1

$palette->theme->isAccessible();
$palette->theme->css();
```

## Les tons

Chaque couleur donne treize tons, numérotés par leur clarté comme dans phil-ux : de `--phil-brand-05` à `--phil-brand-99`,
et de `--phil-accent-05` à `--phil-accent-99` pour la seconde. Un ton garde la teinte de la couleur et autant de sa chroma
que le permettent sRGB et la règle de la palette : deux tons dont les numéros diffèrent de 50 atteignent 4,5:1, de 40 ils
atteignent 3:1, quelles que soient leurs teintes.

## Les rôles

La première couleur peint le rôle `brand` et les liens ; la seconde, un rôle `accent` que phil-ux n'a pas, avec les mêmes
six propriétés : `--phil-color-accent-fill-loud`, `--phil-color-accent-on-loud` et le reste.

Le fond fort est la couleur saisie partout où elle atteint 3:1 sur les surfaces et où un texte se lit dessus dans tous les
états. Ailleurs, un autre ton la remplace : en mode sombre, le plus proche ton plus clair de la même teinte ; en mode clair,
un ton de la palette. `$palette->moved` liste ces modes par rôle, et `$palette->showsExactly('brand', Scheme::Light)` répond
pour un seul.

Le contraste se mesure sur les couleurs telles qu'elles sont écrites et telles que les montre un écran de 8 bits par canal,
le plus bas des deux comptant : les outils qui vérifient une page mesurent le second.

`ContrastTarget` est ce que doivent atteindre les textes de ces rôles et les liens, `AA` (4,5:1) ou `AAA` (7:1). Les autres
jetons de la page gardent ce que phil-ux leur donne.

## Des fonds à choisir

`BackgroundChoices` liste les couleurs qu'un thème nomme, pour qu'une personne donne à une carte l'une d'elles plutôt que
n'importe quelle couleur :

```php
use Phil\ThemeBuilder\BackgroundChoices;

foreach (BackgroundChoices::of($palette->theme->sheet) as $choice) {
    $choice->name;          // `surface`, `surface-raised`, `brand-quiet`, `brand-loud`…
    $choice->ratio;         // the contrast of its text, the lower of the two schemes
    $choice->isReadable();  // 4.5:1 or more
    $choice->css();         // `background-color: var(…); color: var(…);`, for the stylesheet of the site
}
```

Gardez le nom avec le contenu, pas la couleur : la carte suit alors le thème. `BackgroundChoices::of($sheet,
'--phil-color-text')` mesure un même texte sur tous les fonds.

## Les paires qui se lisent

`ReadablePairs` donne à la personne au graphisme les paires de tons assez contrastées, les plus fortes d'abord :

```php
use Phil\ThemeBuilder\ReadablePairs;
use Phil\UxCss\Contrast\ContrastRule;

ReadablePairs::among($palette->theme->sheet, ['brand', 'neutral']);
ReadablePairs::among($palette->theme->sheet, ['brand'], ContrastRule::NON_TEXT); // with those for large text only
```
