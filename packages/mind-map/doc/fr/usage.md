<!-- phil-dev source-sha256=b24041f54a16a640b2619df96f5987d58ed13bdedef641a46b3174d736bba82d -->
# Utilisation

## La carte

Une `MindMap` tient un `Topic` racine. Un sujet a un identifiant, une ligne de texte brut, ses enfants dans leur
ordre, et s'il est replié : un sujet replié ne montre que sa propre ligne jusqu'à ce qu'on le déplie, ses enfants
restant dans la carte.

```php
use Phil\MindMap\{MindMap, Topic};

$map = new MindMap(new Topic('plot', 'The plot', [
    new Topic('act1', 'Act 1', [new Topic('heist', 'The heist')], folded: true),
    new Topic('act2', 'Act 2'),
]));

$map->topic('heist');          // the topic, or null
$map->parentOf('heist');       // act1; null for the root
$map->depthOf('heist');        // 2
$map->topics();                // every topic, the root first, then each subtree in turn
```

Toute carte est valide ; son constructeur refuse, par `InvalidMindMap` qui nomme l'endroit (`root.children[1].id`) :

- un identifiant qui n'est pas de 1 à 64 lettres, chiffres, `_` ou `-` — les identifiants des blocs UJO comme des
  nœuds de Freeplane ;
- un identifiant pris deux fois ;
- un texte vide, de plus de 1 000 caractères, ou pas dans la forme que donne `Topic::normalizeText()` : une ligne,
  ses espaces simples, aucune à l'un ou l'autre bout, aucun caractère de contrôle ;
- une carte de plus de 64 niveaux ou de plus de 10 000 sujets.

Passez ce qu'un rédacteur a tapé par `Topic::normalizeText()` avant d'en faire un sujet.

## Changer la carte

Un changement rend une nouvelle carte et nomme par identifiant les sujets qu'il touche ; `UnknownTopic` dit qu'un
identifiant n'est pas, ou plus, dans la carte.

```php
$map = $map->withTopic('act1', new Topic($map->freshId(), 'A twist'), position: 0);
$map = $map->withText('heist', 'The robbery');
$map = $map->withFolded('act1', false);
$map = $map->moving('heist', 'act2');           // with the topics under it, last among act2's children
$map = $map->withoutTopic('act1');              // with the topics under it
```

`freshId()` tire 16 chiffres hexadécimaux qu'aucun sujet n'a, comme JSON Canvas nomme ses nœuds. Un sujet ne se
déplace jamais sous lui-même, et la racine n'est jamais retirée.

## Plusieurs rédacteurs

La bibliothèque ne garde aucune réservation : `phil/edit-lock-bundle` le fait, une par partie d'une ressource. Faites
de la carte la ressource et de chaque sujet une partie, et ne changez un sujet qu'en tenant sa réservation :

```php
use Phil\EditLockBundle\Domain\ValueObject\LeaseKey;

$key = LeaseKey::of('mind-map:'.$mapId, $topicId);
$editLocks->whileHolding($key, $holder, function () use ($maps, $mapId, $topicId, $text): void {
    $map = $maps->load($mapId);
    $maps->save($mapId, $map->withText($topicId, $text));
});
```

Ajouter un sujet touche son parent ; en déplacer ou en retirer un touche chaque sujet sous lui, que liste
`idsUnder()`, et les parents qu'il quitte et rejoint. Chargez la carte pendant la réservation, comme ci-dessus, pour
qu'un changement fait entre-temps par un autre rédacteur ne se perde pas.

## Ranger une carte

`MindMapJson` est la forme rangée, la seule qui garde chaque identifiant et chaque repli :

```json
{"mind-map":1,"root":{"id":"plot","text":"The plot","children":[{"id":"act1","text":"Act 1","folded":true}]}}
```

`folded` n'est écrit que s'il est vrai, `children` que s'il y en a. `encode()` écrit un JSON compact, ou indenté avec
`pretty: true` ; `toArray()` et `fromArray()` donnent la même forme en tableau, pour une colonne JSON. La lecture est
stricte : un champ que le format ne définit pas, une version autre que 1 ou une valeur du mauvais type est refusé,
avec son chemin. Un fichier de plus de 8 Mio est refusé sans être lu, par chaque lecteur.

## Plans

Quatre formats portent une carte en plan. Chaque lecteur rend une carte valide ou lance `InvalidMindMap` ; chacun
prend un `Random\Randomizer` facultatif, qui tire les identifiants que le format ne donne pas, pour qu'un test lui
donne une graine.

| Format | Classe | Identifiants | Replis |
|---|---|---|---|
| OPML 2.0 | `Opml` | Neufs | L'`expansionState` de l'en-tête |
| Plan Markdown, comme le lit Markmap | `MarkdownOutline` | Neufs | `<!-- markmap: fold -->` au bout d'une ligne |
| `.mm` de Freeplane et de FreeMind | `Freeplane` | Gardés s'ils sont valides et libres | `FOLDED="true"` |
| Bloc de liste UJO | `UjoOutline` | Neufs | Aucun |

L'unique élément du haut d'un plan est la racine. Plusieurs éléments du haut demandent un titre, qui devient la racine
au-dessus d'eux : le titre de l'en-tête en OPML, un bloc d'en-tête avant la liste en UJO ; un plan Markdown donne sa
racine en premier titre.

**OPML.** `Opml::encode()` écrit la racine comme l'unique `outline` du haut du corps, son texte aussi titre de
l'en-tête, et les replis comme l'`expansionState` : les lignes du plan tel qu'il s'affiche, comptées depuis 0, qui
sont dépliées. À la lecture, un sujet qu'il ne déplie pas est replié ; un fichier qui n'en a pas n'a rien de replié.
Seul `<outline text>` est lu.

**Markdown.** `MarkdownOutline::encode()` écrit la racine comme un titre de niveau 1 et les sujets sous elle comme une
liste indentée de deux espaces par niveau. À la lecture, chaque titre et chaque élément de liste est l'enfant de la
ligne la plus proche au-dessus de lui d'un rang plus bas : un titre d'un niveau plus bas, ou un élément moins indenté,
chaque titre au-dessus de chaque élément ; les tabulations indentent jusqu'au prochain arrêt de quatre. Une ligne
indentée sous un élément continue son texte ; toute autre ligne est refusée, avec son numéro. Les sujets sont du texte
brut : `escape()` écrit avec une barre oblique inverse les caractères que Markdown lirait comme du balisage, la
lecture les défait et décode les entités, et une marque écrite dans un fichier, comme `**`, reste dans le texte telle
qu'écrite.

**Freeplane.** `Freeplane::encode()` écrit `<map version="freeplane 1.9.13">`, que Freeplane ouvre sans
avertissement, et chaque sujet comme un `<node>` avec son `TEXT`, son `ID` et `FOLDED`. À la lecture, le texte d'un
nœud est son `TEXT`, sinon le texte brut de son contenu riche `NODE`, sinon son `LOCALIZED_TEXT` ; un identifiant
invalide ou déjà pris est remplacé. Icônes, styles, notes, attributs, liens et nuages ne sont pas lus.

**UJO.** `UjoOutline::toDocument()` donne un `Phil\Ujo\Document` d'un bloc de liste qui imbrique les sujets, la racine
son unique élément du haut et son identifiant celui du bloc. `fromDocument()` lit le premier bloc de liste d'un
document, son balisage en ligne comme du texte brut ; passez-lui un document que `phil/ujo` a décodé, pour que ses
blocs soient vérifiés.

Les lecteurs XML refusent une déclaration de type de document : aucune entité n'est déclarée, donc aucune ne s'étend
et aucun fichier externe n'est chargé.

## Mettre en page un canevas

`CanvasExport::toCanvas()` met la carte en page comme un `Phil\JsonCanvas\Canvas`, que `JsonCanvas::encode()` écrit
en fichier `.canvas` :

```php
use Phil\JsonCanvas\JsonCanvas;
use Phil\MindMap\Format\CanvasExport;

file_put_contents('plot.canvas', JsonCanvas::encode(CanvasExport::toCanvas($map)));
```

La racine est à gauche et chaque niveau une colonne à sa droite ; chaque sujet est un nœud de texte de 260 pixels de
large, aussi haut que son texte, centré sur la bande que prennent ses enfants ; une ligne sans flèche le relie à son
parent, de son côté droit au côté gauche de l'enfant. Un nœud garde l'identifiant de son sujet, son texte échappé en
Markdown ; le nœud d'un sujet replié porte le champ d'extension `mind-map:folded`.

## Montrer une carte

`OutlineHtml::render()` écrit la carte en liste imbriquée : chaque sujet qui a des enfants dans un `<details>`, ouvert
sauf si le sujet est replié, dont le `<summary>` le replie et le déplie ; chaque `<li>` porte `data-topic-id`. Claviers
et lecteurs d'écran s'en servent sans script. Donnez à la liste un nom accessible par le second argument quand la page
ne lui en donne pas. Une application qui dessine la carte en image garde cette liste à côté, ou derrière, comme son
texte.

`UjoOutline::toDocument()`, rendu par `phil/ujo`, donne la même liste sans les replis, dans un document plus grand.
