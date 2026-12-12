<!-- phil-dev source-sha256=0409898dc25b4f46e7a7a9bf4bbf3b80fc4b07ccf80352f00c74c4a373d5810e -->
# phil/heatmaps

**Des cartes de chaleur de clics et de défilement des pages déclarées, comptées par affichage, sans aucun identifiant.**

phil/heatmaps est une bibliothèque PHP.

Un affichage de page envoie, une fois, où il a reçu des clics et jusqu'où il a été lu, en fractions de la page. La
bibliothèque le compte sous la route déclarée de la page, la classe d'appareil et la période, une fois par cellule
d'une grille hiérarchique : chaque compte est un nombre d'affichages distincts, jamais de clics, et rien de ce qui
pourrait désigner un visiteur n'est gardé — ni identifiant, ni élément, ni texte saisi, ni instant. Un navigateur qui
envoie Do Not Track ou Global Privacy Control ne compte rien, et un clic dans une zone que le site exclut, comme un
formulaire, est écarté.

Une carte se lit sous le seuil de petit nombre que choisit le site, le même que pour ses autres agrégats. Une cellule que trop peu d'affichages ont
atteinte est montrée fondue dans une plus grande, et une carte entière sous le seuil est retenue ; les profondeurs de
défilement sont regroupées de la même façon. Aucun nombre montré, ni aucune différence entre deux nombres montrés, ne
compte moins d'affichages que le seuil.

## État

| Partie | État |
|---|---|
| `ContributionJson` : la balise d'un affichage, lue dans ses limites | Implémenté |
| `HeatmapPlan` : routes déclarées, niveau le plus fin, période, seuil et zones exclues | Implémenté |
| `ContributionRecorder` : signaux de vie privée, routes déclarées, un compte par cellule et par affichage | Implémenté |
| `GridCell` : la grille hiérarchique, de la page entière jusqu'à 256 × 256 cellules | Implémenté |
| `HeatmapPeriod` : semaines ISO ou mois, en UTC | Implémenté |
| `HeatmapStore` et `InMemoryHeatmapStore`, avec la rétention par période | Implémenté |
| `HeatmapReader` : cartes de clics et de défilement sous le seuil de petit nombre | Implémenté |
| `SvgHeatmapRenderer` : un SVG à poser sur une capture de la page | Implémenté |
| Un magasin sur une table de base de données | Prévu |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Exigences et installation. |
| [Utilisation](doc/fr/usage.md) | La balise, le plan, l'enregistreur, la grille, les périodes, le lecteur et le rendu. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/heatmaps
```

```php
use Phil\Heatmaps\{ContributionJson, ContributionRecorder, DeviceClass};
use Phil\Heatmaps\Reading\HeatmapReader;

// When a page view ends and sends its beacon; $optedOut is true under `DNT: 1` or `Sec-GPC: 1`:
$recorder = new ContributionRecorder($store, $clock);
$recorder->record('shop', $plan, new ContributionJson()->decode($body), DeviceClass::Mobile, $optedOut);

// When the administration opens a map:
$map = new HeatmapReader($store)->clicks($key, $plan);
```

## Exigences

PHP 8.5 ou une version plus récente, `symfony/routing` pour les routes déclarées, et une horloge PSR-20 comme
`symfony/clock`. `phil/analytics-bundle` lit la classe d'appareil et les signaux de vie privée d'un affichage, et garde
le seuil des autres agrégats du site.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
