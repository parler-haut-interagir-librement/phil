<!-- phil-dev source-sha256=0dfa1bcc7ef162ac15a94c18b021d3488cdc1968c6e54e392fdb85182cbd97b4 -->
# phil/theme-builder

**Un thème sur les jetons de conception de PHIL UX : une couleur de marque saisie par une personne, son texte qui se
replie sur ce que donne contrast-color(), chaque paire vérifiée par la règle de contraste avant l'écriture de la feuille
de style.**

phil/theme-builder compose un thème sur les feuilles de jetons de
[phil/ux-css](https://github.com/parler-haut-interagir-librement/ux-css), à partir d'une ou deux couleurs, et rend les
surcharges à charger après les jetons, ou les paires qui échouent.

- **Une couleur telle qu'on la saisit** : `#rrggbb` venu d'un sélecteur de couleur, `#rgb`, ou `oklch(L C H)` à la
  main. Elle est convertie en OKLCH et arrondie aux chiffres écrits : la couleur vérifiée est la couleur servie. Une
  couleur translucide, ou hors de la gamme sRGB, est refusée : son contraste à l'écran ne peut pas être connu.
- **Un texte qui reste lisible** : au repos, au survol et à l'appui. Le rôle garde son propre ton `on-loud` quand il
  atteint 4,5:1 dans les trois états ; sinon, `on-loud` prend le blanc ou le noir, mode par mode.
- **Une seule couleur pour les deux modes** : là où les surfaces sombres l'avaleraient, une couleur plus claire de la même
  teinte la remplace.
- **Une palette entière** : treize tons à partir d'une couleur, un second rôle à partir d'une autre, les liens avec eux,
  à 4,5:1 ou à 7:1.
- **Le thème entier vérifié** : `ContrastRule` de phil/ux-css s'applique aux jetons avec les surcharges. Un thème qui
  échoue liste ses violations et refuse d'écrire sa feuille de style ; la couleur la plus proche qui convient est
  suggérée, jamais mise à sa place sans le dire.
- **Des fichiers** : un thème s'écrit et se lit en jetons de conception (DTCG 2025.10) et en variables de shadcn/ui.
- **Une page pour choisir** : une couleur en OKLCH avec des curseurs natifs, et un aperçu en direct dans les deux modes.
  Elle fonctionne sans JavaScript.

Le paquet ne garde rien : l'endroit où la feuille de style est conservée relève de l'application.

## État

| Partie | État |
|---|---|
| La couleur saisie, lue en OKLCH, vérifiée et arrondie | Implémenté, testé et fuzzé |
| Le thème vérifié par `ContrastRule` avant l'écriture de sa feuille de style | Implémenté et testé |
| Le fond fort d'un rôle et son texte, lisible dans tous les états | Implémenté et testé |
| La palette, les fonds nommés, les paires lisibles | Implémenté et testé |
| Les fichiers DTCG et shadcn/ui | Implémenté, testé et fuzzé |
| La page des thèmes, son aperçu et ses scripts | Implémenté et testé, dans un navigateur aussi |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, un premier thème. |
| [Palette](doc/fr/palette.md) | Une palette d'une ou deux couleurs, les fonds et les paires qui se lisent. |
| [Fichiers](doc/fr/files.md) | Les jetons de conception et shadcn/ui, écrits et lus ; garder un thème. |
| [Page des thèmes](doc/fr/page.md) | Les services, les routes, les scripts et l'aperçu. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut changer, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests, les cibles de fuzz, tester du code qui construit un thème. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/theme-builder
```

```php
use Phil\ThemeBuilder\ThemeBuilder;

$tokens = 'vendor/phil/ux-css/css/tokens/';
$theme = ThemeBuilder::fromFiles($tokens.'palette.css', $tokens.'colors.css')->brand('#c64600', '#ff8f4f');

if (!$theme->isAccessible()) {
    // Show the person each failing pair: (string) $violation names it, its scheme and its ratio.
    return $theme->violations;
}

file_put_contents('public/theme.css', $theme->css());
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, phil/ux-css, Twig, et les composants DependencyInjection,
HttpFoundation, Routing et Security de Symfony, dont la page des thèmes se sert.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
