<!-- phil-dev source-sha256=2ff17b1393855d8e1e82b7b5f0ee459204994f06a2641351584bb3d6e13c912d -->
# phil/json-canvas

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/json-canvas/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/json-canvas)

**Lire et écrire le JSON Canvas 1.0 comme Obsidian : champs inconnus gardés, identifiants et arêtes vérifiés.**

phil/json-canvas est une bibliothèque PHP.

JSON Canvas est le format ouvert des canevas infinis, conçu pour Obsidian Canvas et publié sous licence MIT : des
nœuds de texte, de fichiers, de liens et de groupes placés en pixels, et les arêtes qui les relient. Cette
bibliothèque lit un fichier `.canvas` en objets immuables, laisse une application les changer et réécrit le fichier.
C'est le format commun des cartes mentales, des tableaux blancs et des diagrammes de PHIL.

La lecture est tolérante là où le format peut grandir et stricte là où il parle. Un champ ou un type de nœud qu'il ne
définit pas est gardé et réécrit, si bien qu'un fichier d'Obsidian ou d'une version ultérieure ne perd rien en
chemin. Un champ qu'il définit doit être comme il le dit : une position qui n'est pas un entier, une couleur qui n'est
ni prédéfinie ni hexadécimale, deux objets au même identifiant ou une arête vers un nœud absent du canevas sont
refusés, avec le chemin du champ. Un fichier écrit par Obsidian, lu puis réécrit sans changement, ressort identique
octet pour octet.

## État

| Partie | État |
|---|---|
| `JsonCanvas` : lecture et écriture des fichiers `.canvas`, indentés par tabulations comme le fait Obsidian | Implémenté |
| `Canvas` : les nœuds dans l'ordre d'empilement, les arêtes, des identifiants uniques entre les deux, les arêtes vérifiées contre les nœuds | Implémenté |
| Nœuds de texte, de fichier, de lien et de groupe, et nœuds d'un type inconnu gardés tels que lus | Implémenté |
| Édition : ajout, remplacement, retrait et ordre d'empilement des nœuds et des arêtes, contenu des groupes, limites | Implémenté |
| Champs d'extension, nommés avec un préfixe, gardés sur le canevas, ses nœuds et ses arêtes | Implémenté |
| Vérifications de sûreté pour l'affichage : chemins de fichier confinés, adresses web seulement | Implémenté |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis et installation. |
| [Utilisation](doc/fr/usage.md) | Lecture et écriture, nœuds et arêtes, édition, extensions et affichage sûr d'un canevas. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/json-canvas
```

```php
use Phil\JsonCanvas\{Edge, JsonCanvas, Rectangle};
use Phil\JsonCanvas\Node\TextNode;

$canvas = JsonCanvas::decode(file_get_contents('plot.canvas'));

$plan = $canvas->node('6f0ad84f44ce9c17');
$idea = new TextNode($canvas->freshId(), new Rectangle(300, 0, 250, 60), 'The **heist** fails');
$canvas = $canvas->withNode($idea);
$canvas = $canvas->withEdge(new Edge($canvas->freshId(), $plan->id, $idea->id, label: 'then'));

file_put_contents('plot.canvas', JsonCanvas::encode($canvas));
```

## Prérequis

PHP 8.5 ou une version plus récente, avec l'extension sodium, livrée avec PHP.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
