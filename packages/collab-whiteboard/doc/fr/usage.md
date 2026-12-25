<!-- phil-dev source-sha256=e40022f4b0134ebc4072633a087825c87e4607bfc480c5fec3554174eb97558e -->
# Utilisation

## Le tableau

Une `Scene` est ce que montre un tableau : le `Canvas` de `phil/json-canvas`, dont les cartes sont des nœuds de texte,
de lien, de fichier et de groupe reliés par des arêtes, et les `Stroke` d'encre tracés par-dessus. Les traits sont
dessinés au-dessus de toutes les cartes, le premier au fond. Un identifiant est unique entre les nœuds, les arêtes et
les traits ensemble ; `freshId()` en donne un que rien n'a sur le tableau.

Un trait a un identifiant, un `StrokeKind`, ses `Point`, la largeur de son crayon et une `Color` facultative, l'encre
du thème quand elle est nulle :

| Genre | Points |
|---|---|
| `Freehand` | Chaque point par où le crayon est passé, au moins un ; un seul point fait un point. |
| `Line` | Du premier point au second. |
| `Arrow` | Une ligne avec une pointe de flèche à son second point. |
| `Rectangle` | Le rectangle dont les deux points sont des coins opposés. |
| `Ellipse` | L'ellipse inscrite dans ce rectangle. |

Les coordonnées sont les unités entières de JSON Canvas. Les objets sont immuables : chaque changement donne une
nouvelle scène.

## Fichiers

`WhiteboardFile::encode()` écrit un tableau en fichier `.canvas`, indenté par tabulations comme l'écrit Obsidian, ou
compact ; `WhiteboardFile::decode()` en lit un et le vérifie contre les `Limits`. L'encre va dans le champ
`collab-whiteboard:strokes` du canevas, que les autres lecteurs de JSON Canvas laissent de côté : Obsidian montre les
cartes et les arêtes, et garde l'encre quand il réécrit le fichier. Un canevas sans ce champ est un tableau sans
encre, et un tableau sans encre s'écrit exactement comme le canevas a été lu.

## Opérations

Un participant envoie une opération à la fois, en JSON ; `Operations::decode()` la lit, et refuse tout le reste par
`InvalidWhiteboard` avant que cela n'atteigne le tableau.

| `op` | Champs | Effet |
|---|---|---|
| `draw` | `stroke` | Ajoute un trait devant les autres. |
| `place` | `node` | Ajoute une carte devant les autres. |
| `update-node` | `node` | Met une carte à la place de celle qui a son identifiant : son texte, sa taille, sa couleur. |
| `connect` | `edge` | Relie deux cartes. |
| `update-edge` | `edge` | Met une arête à la place de celle qui a son identifiant. |
| `move` | `ids`, `dx`, `dy` | Déplace des cartes et des traits ; les arêtes suivent leurs cartes. |
| `erase` | `ids` | Efface des cartes, des arêtes et des traits, et les arêtes des cartes effacées. |
| `restack` | `id`, `to` : `front` ou `back` | Déplace une carte parmi les cartes, ou un trait parmi les traits. |
| `clear` | — | Vide le tableau. |

Un trait s'écrit `{"id": "…", "kind": "freehand", "points": [[x, y], …], "width": 2, "color": "1"}` ; un nœud et une
arête s'écrivent comme les écrit JSON Canvas.

Le serveur applique les opérations dans l'ordre où il les reçoit, chacune au tableau le plus récent : le dernier
changement d'un élément l'emporte. Une opération sur un élément qu'un autre participant a effacé est refusée,
sauf un déplacement ou un effacement, qui le passent, pour que deux participants qui effacent la même chose
réussissent tous deux.

## Collaboration

`Collaboration` applique les opérations des participants à leurs tableaux. L'application authentifie chaque
participant et lui donne un `Participant` : un identifiant opaque, jamais un nom ni une adresse, puisqu'il voyage vers
les autres avec chaque changement, et un `Role`.

| Rôle | Peut |
|---|---|
| `Viewer` | Voir le tableau, les pointeurs laser et la vue du présentateur. |
| `Editor` | Aussi tracer, écrire, déplacer, effacer et pointer au laser. |
| `Facilitator` | Aussi vider le tableau, le remplacer par un tableau importé et mener la vue des autres. |

`apply()` vérifie le rôle, applique l'opération au tableau enregistré, vérifie le résultat contre les `Limits` et
l'enregistre sous la version suivante. Le magasin ne garde un tableau que si sa version enregistrée est encore la
précédente : deux serveurs qui appliquent en même temps des opérations au même tableau n'en perdent aucune.
L'opération est appliquée de nouveau au tableau plus récent, jusqu'à cinq fois, puis `WhiteboardBusy` demande au
participant de la renvoyer. Une opération refusée laisse le tableau tel qu'il était et ne prévient personne.

`open()` donne le tableau enregistré, ou un tableau vide à la version 0. Un participant le charge en arrivant, et de
nouveau quand un changement ne suit pas la version qu'il a : il en a manqué un.

`point()` montre où pointe un éditeur, et `present()` mène la vue de chaque participant au `Viewport` de l'animateur,
une fois ou en continu, jusqu'à `FollowMode::Stop`. Ni l'un ni l'autre n'est gardé. Chaque participant ajuste la zone
du présentateur à son propre écran.

Pour importer un fichier `.canvas` ou un export dans un tableau, lisez-le, puis appliquez un `ReplaceScene` en tant
qu'animateur. Les participants apprennent seulement que le tableau a été remplacé, et le chargent de nouveau.

## Mises à jour

`MercureWhiteboardUpdates` publie ce qui se passe sur un tableau sur son sujet, `phil-collab-whiteboard/boards/{id}`
par défaut, l'identifiant du tableau encodé :

```json
{"type": "change", "version": 7, "by": "m-42", "operation": {"op": "erase", "ids": ["8f2c41d0a9e3b765"]}}
{"type": "laser", "by": "m-42", "x": 120, "y": -40}
{"type": "view", "by": "m-7", "follow": "continuous", "x": 0, "y": 0, "width": 1280, "height": 720}
```

Les mises à jour sont privées : elles portent le contenu du tableau, alors l'application autorise chaque participant
à s'abonner au sujet de son tableau, par le témoin d'autorisation ou un jeton du hub, et `subscribeUrl()` donne
l'adresse à laquelle son navigateur s'abonne, dans la version du protocole réglée pour le hub : `match` pour
Mercure 1.0, `topic` pour un hub 0.x. Le hub donne à chaque mise à jour son propre identifiant.

Un autre transport implémente `WhiteboardUpdates`.

## Limites

`Limits` borne un tableau à chaque lecture de fichier et après chaque opération, pour qu'aucun participant ne remplisse
le magasin, le hub ou le navigateur des autres :

| Limite | Par défaut |
|---|---|
| Nœuds, arêtes et traits ensemble | 5 000 |
| Points de tous les traits ensemble | 250 000 |
| Points d'un trait | 5 000 |
| Octets UTF-8 d'un texte, d'une étiquette, d'une adresse ou d'un chemin | 20 000 |
| Distance d'une coordonnée à l'origine, et une taille | 10 000 000 |
| Largeur du crayon | 64 |
| Octets du tableau écrit en JSON, et d'un fichier lu | 16 Mio |
| Octets d'une opération | 512 Kio |

Un déplacement va jusqu'au double de la plus grande coordonnée : la plus grande coordonnée vaut donc au plus le quart
de `PHP_INT_MAX`. Les champs des autres applications qui accompagnent les cartes comptent dans la taille du tableau en
JSON.

La limitation du débit des opérations et du pointeur laser d'un participant revient à l'application, avec
`symfony/rate-limiter` par exemple.

## Exports

`SvgExport::export()` dessine un tableau en image SVG : les cartes avec leur texte montré tel qu'écrit, jamais rendu
en balisage, les arêtes entre les côtés qui se font face ou ceux qu'elles nomment, avec leurs flèches et leurs
étiquettes, puis l'encre. Les six couleurs prédéfinies viennent d'une `Palette`, celle d'Obsidian par défaut. L'image
passe par `phil/svg-sanitizer` avant d'être rendue, pour qu'elle puisse être servie sous la politique du contenu
d'usager.

L'image porte le tableau dans son élément `<metadata>`, son JSON échappé en ASCII. `SvgExport::import()` le relit,
sans réseau, type de document ni entités, et le vérifie contre les limites.

Une image PNG est dessinée par le navigateur. `PngScene::embed()` y ajoute le tableau, dans un bloc iTXt au mot-clé
`phil-collab-whiteboard`, avant sa fin, à la place d'un tableau qu'elle portait déjà ; les autres programmes
montrent l'image et laissent le bloc de côté. `PngScene::extract()` relit le tableau, après avoir vérifié le CRC de
chaque bloc jusqu'à la fin.

## Normes

- JSON Canvas 1.0, 2024-03-11 : <https://jsoncanvas.org/spec/1.0/>.
- Mercure, brouillon Internet de l'IETF `draft-dunglas-mercure` : <https://mercure.rocks/spec>.
- Scalable Vector Graphics (SVG) 1.1 (Second Edition), recommandation du W3C, 2011-08-16.
- Extensible Markup Language (XML) 1.0 (Fifth Edition), section 2.2, les caractères qu'un document peut contenir.
- Portable Network Graphics (PNG) Specification (Third Edition), recommandation du W3C, 2025-06-24, sections 5 et
  11.3.3.4.
