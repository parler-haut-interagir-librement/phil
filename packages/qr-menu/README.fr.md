<!-- phil-dev source-sha256=d5f4e92036ae4528b035b5b30229176f5ed475aa41e90eea3486cb7d466b0bd9 -->
# phil/qr-menu

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/qr-menu/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/qr-menu)

**Des menus lus par code QR : allergènes, articles épuisés, HTML accessible, JSON-LD schema.org et cartes imprimées.**

phil/qr-menu est une bibliothèque PHP.

Un client balaie le code sur la table et lit le menu sur son téléphone : aucune application à installer, une page
web. La bibliothèque garde le menu en objets immuables, toujours valides : des sections, des articles au prix dans
une seule devise avec `phil/money`, les allergènes que contient chaque article et les régimes qui lui conviennent,
et des variantes comme les tailles, chacune à son prix. Un article épuisé reste au menu, grisé et nommé tel ; un
article masqué le quitte jusqu'à son retour.

Le menu s'écrit en page qui se lit dans l'ordre au clavier et au lecteur d'écran, sans script, et en JSON-LD
schema.org pour les moteurs de recherche. Il se range dans un JSON strict qui lui est propre. Chaque table ou
comptoir est un emplacement sous un jeton tiré au hasard, si bien qu'aucun client n'atteint l'adresse d'une autre
table en changeant un chiffre ; sa carte, dessinée par `phil/qr-code`, montre le code et l'adresse courte écrite en
toutes lettres, pour le client sans caméra.

Lire le menu, c'est tout ce que fait ce paquet. Commander, payer et retirer au comptoir reviennent à d'autres
paquets, que l'application assemble : les modules de commerce, `phil/local-pickup` et `phil/reservation`.

## État

| Partie | État |
|---|---|
| `Menu`, `MenuSection`, `MenuItem` et `Variant` : un menu valide dans une devise, au plus 100 sections et 1000 articles | Fait |
| Les quatorze allergènes déclarés et les six régimes de chaque article | Fait |
| Articles et variantes épuisés, de retour ou masqués pendant que les clients lisent le menu | Fait |
| `MenuJson` : la forme rangée, stricte, chaque erreur avec sa place | Fait |
| `MenuHtml` : la page accessible, en anglais, en français ou dans les mots de l'application | Fait |
| `MenuJsonLd` : le menu en `Menu` schema.org | Fait |
| `Spot` et `MenuQr` : des adresses impossibles à deviner, le code et sa carte imprimée | Fait |
| Commander et payer depuis le menu | Non prévu : les modules de commerce et `phil/local-pickup` |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Utilisation](doc/fr/usage.md) | Bâtir et ranger un menu, épuiser un article, la page, le JSON-LD, les emplacements et leurs cartes. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/qr-menu
```

```php
use Phil\QrMenu\{Availability, MenuQr, Spot};
use Phil\QrMenu\Format\MenuJson;
use Phil\QrMenu\Html\MenuHtml;

$menu = MenuJson::decode(file_get_contents('menu.json'));
$menu = $menu->withAvailability('latte', Availability::SoldOut);

echo MenuHtml::render($menu);
echo new MenuQr()->card(Spot::create('Table 4'), 'https://menu.example.com/m');
```

## Prérequis

PHP 8.5 ou une version plus récente, avec les extensions intl et mbstring.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
