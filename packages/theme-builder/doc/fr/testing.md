<!-- phil-dev source-sha256=7f63580b83a23b1bbe658791ac3f67a08141e92966b72545b9235cdefb61893e -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests/Unit tests/Integration tests/Functional
node --import ./tests/js/register.mjs --test 'tests/js/**/*.test.mjs'
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données ni réseau, sur les feuilles de jetons que
livre phil/ux-css. `tests/Integration` génère des palettes à partir de couleurs prises tout autour du cercle, claires et
sombres, grises et vives : aucune n'enfreint la règle de contraste. `tests/Functional` ouvre la page des thèmes dans une
application qui importe les services, les routes et les gabarits comme le dit [Page des thèmes](page.md). Les scripts se
testent avec Node.js.

`tests/Browser` pilote la page dans un Chrome sans fenêtre large de 320 pixels, avec symfony/panther, sous une politique de
sécurité du contenu stricte : le formulaire sans JavaScript, les curseurs, l'aperçu qui les suit, ses échecs, et axe-core
sur ce qui est montré. Depuis le monodépôt :

```sh
vendor/bin/phpunit --configuration=phpunit.browser.dist.xml packages/theme-builder/tests/Browser
```

Elle est sautée sans un chromedriver pour le Chrome installé, et en partie sans les paquets de la suite de navigateur de
`phil/ux-kit-bundle` (`npm ci` dans son `tests/Browser`).

Trois cibles de fuzz, lancées par `phil-dev fuzz`, lisent n'importe quels octets : `color-input` comme une couleur saisie,
`dtcg-format` et `shadcn-format` comme un fichier de thème. La couleur ou le thème est lu, ou refusé par l'exception du
paquet, rien d'autre ; une couleur lue s'écrit comme elle se relit, et `theme()` reprend un thème lu.

## Tester du code qui construit un thème

Construire le thème sur les feuilles de jetons de phil/ux-css et vérifier ce qu'il a trouvé, plutôt que la seule feuille
de style :

```php
$tokens = 'vendor/phil/ux-css/css/tokens/';
$theme = ThemeBuilder::fromFiles($tokens.'palette.css', $tokens.'colors.css')->brand('#f5c211');

self::assertFalse($theme->isAccessible());
self::assertStringContainsString('(light)', (string) $theme->violations[0]);
```
