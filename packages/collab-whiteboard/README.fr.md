<!-- phil-dev source-sha256=779bbee96ca609296543be97c7c84c2b222134c26d34058698abf22920882248 -->
# phil/collab-whiteboard

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/collab-whiteboard/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/collab-whiteboard)

**Dessiner, écrire et relier des cartes sur un tableau partagé en temps réel : JSON Canvas, Mercure, laser, exports.**

phil/collab-whiteboard est une bibliothèque PHP.

Un tableau porte les cartes et les liens d'un JSON Canvas — textes, liens, fichiers, groupes et les arêtes qui les
relient — et l'encre tracée par-dessus : traits à main levée, lignes, flèches, rectangles et ellipses. Les
participants envoient des opérations ; le serveur les applique dans l'ordre où il les reçoit, vérifie le tableau
contre ses limites, l'enregistre sous une version que chaque opération augmente de un, et prévient les autres
participants par un hub Mercure. Le pointeur laser et la vue du présentateur passent par le même chemin, sans être
gardés.

Un tableau s'enregistre et s'échange en fichier `.canvas` : Obsidian et les autres lecteurs de JSON Canvas ouvrent ses
cartes et ses arêtes, et un canevas qu'ils ont écrit s'ouvre comme un tableau. Son export SVG et l'image PNG qu'un
navigateur en dessine portent le tableau lui-même : l'image réimportée redonne le tableau tel qu'il était.

## État

| Partie | État |
|---|---|
| `Scene` : les cartes et les arêtes d'un JSON Canvas, et les traits d'encre dans leur propre champ du canevas | Implémenté |
| `WhiteboardFile` : lecture et écriture d'un tableau en fichier `.canvas` | Implémenté |
| Neuf opérations, lues du JSON dans les limites : tracer, poser, modifier une carte, relier, modifier une arête, déplacer, effacer, réempiler, tout effacer | Implémenté |
| `Limits` : éléments, points, texte, coordonnées, largeur du crayon et octets, vérifiés à chaque fichier et après chaque opération | Implémenté |
| `Collaboration` : rôles, versions enregistrées en concurrence optimiste, pointeur laser, vue du présentateur suivie une fois ou en continu | Implémenté |
| `MercureWhiteboardUpdates` : mises à jour privées sur un sujet par tableau | Implémenté |
| `SvgExport` : une image SVG du tableau passée par `phil/svg-sanitizer`, qui porte le tableau pour l'importation | Implémenté |
| `PngScene` : un tableau porté dans une image PNG de lui-même, dans un bloc iTXt | Implémenté |
| Un client de navigateur qui dessine et écoute le hub | Prévu |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Utilisation](doc/fr/usage.md) | Le tableau, les opérations, la collaboration, les mises à jour, les limites et les exports. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et ses cibles de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/collab-whiteboard symfony/mercure
```

```php
use Phil\CollabWhiteboard\Collaboration\{Collaboration, Participant, Role};
use Phil\CollabWhiteboard\Mercure\MercureWhiteboardUpdates;
use Phil\CollabWhiteboard\Operation\Operations;

$updates = new MercureWhiteboardUpdates($hub);
$collaboration = new Collaboration($store, $updates);

// In the controller that receives what a participant sends:
$change = $collaboration->apply($boardId, new Participant($memberId, Role::Editor), new Operations()->decode($request->getContent()));
```

## Prérequis

PHP 8.5 ou une version plus récente, avec les extensions dom et libxml. `symfony/mercure` envoie les mises à jour par
un hub Mercure.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
