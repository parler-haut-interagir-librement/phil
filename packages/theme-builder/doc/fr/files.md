<!-- phil-dev source-sha256=7d147be290935f5bbe5596d6de31d24bb5d5888fe4cbdb5accb9c82fc6468364 -->
# Fichiers

Un thème s'écrit et se lit dans deux formats, en plus de sa feuille de style. Un thème lu est vérifié comme tout autre, sur
les jetons du constructeur.

## Jetons de conception

`DtcgFormat` suit le format du Design Tokens Community Group, 2025.10, comme phil/ux-css écrit ses propres jetons :

```php
use Phil\ThemeBuilder\Format\DtcgFormat;

$format = new DtcgFormat($builder);

$json = $format->write($palette->theme);         // the overrides
$json = $format->write($palette->theme, true);   // every token, with the overrides

$imported = $format->read($json);
$imported->theme->isAccessible();
$imported->skipped;                              // ['brand.40' => SkipReason::OutsideSrgb, …]
```

`--phil-color-text-muted` est le jeton `text-muted` du groupe `color`. La valeur du mode sombre, pour laquelle le format n'a
pas de place, est dans l'extension `ca.ph-il.phil-ux` du jeton. Une surcharge sans type dans le format, comme `65ch`, n'est
pas écrite.

Lus : les couleurs en `oklch` et en `srgb`, les dimensions en `px` et en `rem`, les durées, les nombres, les graisses et
familles de police, les courbes de Bézier, les ombres, et les alias comme `{brand.40}`. Laissés de côté et nommés dans
`skipped` : un jeton qu'aucune feuille ne déclare, un autre espace de couleur ou un autre type, une valeur
sombre ailleurs que sur une couleur, une couleur hors de sRGB, et une couleur translucide là où le thème en a une opaque.
`$ref` et `$extends` ne sont pas suivis.

## shadcn/ui

`ShadcnFormat` écrit les variables de shadcn/ui, `:root` pour le mode clair et `.dark` pour le sombre, et les relit :

```php
use Phil\ThemeBuilder\Format\ShadcnFormat;

$format = new ShadcnFormat($builder);
$css = $format->write($palette->theme);
$imported = $format->read($css);
```

Lues : `background`, `foreground`, `card`, `primary`, `secondary`, `accent`, `destructive`, leurs `-foreground`,
`muted-foreground`, `border`, `ring` et `radius`, en OKLCH ou en hexadécimal. Les autres sont seulement écrites, dont
`chart-1` à `chart-5` et `sidebar-*` : chacune est un second nom d'un jeton. Une couleur translucide devient la couleur opaque
vue sur le fond. `card-foreground` est aussi seulement écrite, phil-ux ayant un seul texte pour la page.

`--radius` est le grand rayon de phil-ux ; donnez `dimensions.css` au constructeur pour qu'il soit écrit et lu.

## Limites

Un fichier de jetons a au plus 512 Kio et 2000 jetons, une feuille de style 128 Kio ; au-delà, ou sur un fichier d'un autre
format, `read()` lève `UnreadableThemeFile`. Rien d'un fichier n'arrive tel quel dans la feuille de style : les nombres sont
réécrits à partir de leur valeur, les noms sont vérifiés.

Un groupe dont le chemin dépasse 256 octets n'est pas parcouru : `skipped` le nomme une fois, coupé, pour tout ce qu'il
contient.

## Garder un thème

Gardez `$theme->declarations`, un tableau de textes, et reconstruisez le thème à partir de lui avec `theme()`. Il est alors
vérifié sur les jetons tels qu'ils sont aujourd'hui, après une mise à jour de phil/ux-css par exemple :

```php
$theme = $builder->theme($declarations);

if ($theme->isAccessible()) {
    file_put_contents('public/theme.css', $theme->css());
}
```

`theme()` ne prend que des propriétés personnalisées nommées `--phil-…`, et refuse par `InvalidDeclaration` une valeur qui
terminerait sa déclaration, laisserait une parenthèse ou un guillemet ouvert, ou chargerait un fichier.
