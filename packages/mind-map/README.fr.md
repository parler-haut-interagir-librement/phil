<!-- phil-dev source-sha256=a81e10f80c4d9cadcc177411b199e09c60dbe7f5a32d7fd80cf2155f7dbbedbc -->
# phil/mind-map

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/mind-map/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/mind-map)

**Des cartes mentales en arbres de sujets à réserver : plans OPML, Markdown, Freeplane et UJO, et JSON Canvas.**

phil/mind-map est une bibliothèque PHP.

Une carte mentale est ici un plan : un sujet racine, les sujets sous lui, et les leurs, chacun une ligne de texte
brut avec un identifiant. La bibliothèque garde cet arbre en objets immuables, toujours valides, et le change un
sujet à la fois, si bien que des rédacteurs qui réservent les sujets un par un, avec `phil/edit-lock-bundle`, ne
touchent jamais un sujet qu'un autre tient. Elle range la carte dans un JSON à elle, le seul format qui garde chaque
identifiant et chaque repli, et lit et écrit les plans que s'échangent les autres outils : OPML, les plans Markdown de
Markmap, les fichiers `.mm` de Freeplane et de FreeMind, et une liste UJO.

Une carte se montre de deux façons. En HTML, c'est une liste imbriquée dont les parents se replient dans des
`<details>` : elle se lit comme une liste au clavier et au lecteur d'écran, sans script. En image, elle est mise en
page comme un JSON Canvas, par `phil/json-canvas`, pour Obsidian et les tableaux blancs de PHIL. Le canevas libre sans
arbre est celui de `phil/collab-whiteboard` ; le format propriétaire de XMind n'est pas lu.

## État

| Partie | État |
|---|---|
| `MindMap` et `Topic` : un arbre valide, des identifiants uniques, au plus 64 niveaux et 10 000 sujets | Implémenté |
| Changements par identifiant : ajout, renommage, repli, déplacement et retrait de sujets ; les identifiants qu'un rédacteur réserve | Implémenté |
| `MindMapJson` : la forme rangée, stricte, chaque identifiant et chaque repli gardés | Implémenté |
| `Opml`, `MarkdownOutline`, `Freeplane`, `UjoOutline` : plans lus et écrits, replis là où le format en a | Implémenté |
| `CanvasExport` : la carte mise en page comme un JSON Canvas | Implémenté |
| `OutlineHtml` : la carte en liste imbriquée accessible | Implémenté |
| Relire un JSON Canvas en carte | Pas prévu pour la 1.0 |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis et installation. |
| [Utilisation](doc/fr/usage.md) | La carte et ses changements, la réservation des sujets, le rangement, les formats de plan, le canevas et la liste HTML. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/mind-map
```

```php
use Phil\MindMap\Format\{MarkdownOutline, MindMapJson};
use Phil\MindMap\Html\OutlineHtml;
use Phil\MindMap\Topic;

$map = MarkdownOutline::decode(file_get_contents('plot.md'));
$map = $map->withTopic($map->root->id, new Topic($map->freshId(), 'The heist fails'));

file_put_contents('plot.json', MindMapJson::encode($map));
echo OutlineHtml::render($map, 'The plot');
```

## Prérequis

PHP 8.5 ou plus récent, avec les extensions dom, libxml, mbstring et sodium.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
