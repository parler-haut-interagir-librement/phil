<!-- phil-dev source-sha256=3760253033a746fc27c5b3512b3ee9e9ddb1e6db41c5ec0d0da23b7c880d86fb -->
# Utilisation

## Lecture et écriture

`JsonCanvas::decode()` lit le texte d'un fichier `.canvas` en `Canvas` ; `JsonCanvas::encode()` le réécrit, indenté
par tabulations comme le fait Obsidian, ou compact avec `pretty: false`. `Canvas::fromArray()` lit un canevas déjà
décodé, en objets ou en tableaux à clés, et `Canvas::toArray()` le rend en tableaux.

Les champs sont écrits dans l'ordre de la spécification, sans ceux qui ne sont pas fixés, puis viennent les champs que
le format ne définit pas, dans l'ordre où ils ont été lus. Un fichier écrit par Obsidian, lu puis réécrit sans
changement, ressort identique octet pour octet, si bien qu'un gestionnaire de versions ne montre que ce qui a changé.

Un fichier qui enfreint le format lance `InvalidCanvas`. Son message nomme le champ, par exemple
`The canvas is invalid at nodes[3].color: …`, et ses propriétés `path` et `reason` en donnent les deux parties. Le
format est refusé là où il parle :

- chaque nœud a un identifiant, un type, et sa position et sa taille en entiers — `10.0` se lit `10`, `10.5` est
  refusé — et aucune taille n'est négative ;
- un nœud de texte a son texte, un nœud de fichier son chemin, un nœud de lien son adresse ; un sous-chemin commence
  par `#` ;
- une couleur est une couleur prédéfinie de `"1"` à `"6"` ou une couleur hexadécimale de 3 ou 6 chiffres ;
- un côté, une extrémité et un style de fond font partie des valeurs de la spécification ;
- un identifiant n'est jamais vide, et n'est pris qu'une fois parmi les nœuds et les arêtes ensemble ;
- chaque arête part d'un nœud du canevas et aboutit à un nœud du canevas.

Un champ `null` se lit comme absent. Le texte est lu en JSON, sur au plus 64 niveaux.

## Nœuds et arêtes

Un canevas contient quatre types de nœuds, tous avec un identifiant, un `Rectangle` et une `Color` facultative :

| Nœud | Contient |
|---|---|
| `TextNode` | Du texte en Markdown. |
| `FileNode` | Le chemin d'un fichier et, au besoin, un `subpath`, un titre ou un bloc tel que `#Act 1`. |
| `LinkNode` | L'adresse d'une page web. |
| `GroupNode` | Un cadre, avec un libellé, une image de fond et un `BackgroundStyle` facultatifs. |

Un nœud d'un type que le format ne définit pas se lit comme un `UnknownNode` : il garde son type et ses champs, et
il est réécrit tel qu'il a été lu.

L'ordre des nœuds est leur ordre d'empilement : le premier est dessiné au fond, le dernier devant. Un groupe ne
liste aucun nœud : il contient ceux qui se trouvent entièrement à l'intérieur, que `Canvas::nodesIn()` trouve, groupes
imbriqués et leurs nœuds compris.

Une `Edge` relie deux nœuds, au besoin depuis un `Side` de chacun. Ses extrémités sont `EdgeEnd::None` ou
`EdgeEnd::Arrow` ; non fixées, elles sont dessinées comme le dit le format — pas de flèche au départ, une flèche à
l'arrivée — ce que donnent `startShape()` et `endShape()`, et elles restent non fixées à l'écriture.

Les six couleurs prédéfinies sont laissées à l'application, pour qu'elles suivent son thème :
`Color::presetColor()` donne la `PresetColor`, rouge, orange, jaune, vert, cyan ou violet, et null pour une couleur
hexadécimale.

## Édition

Les objets sont immuables : chaque changement donne un nouvel objet. Un `Canvas` est valide quoi qu'on lui fasse :
un changement qui le briserait lance `InvalidCanvas` et laisse le canevas tel qu'il était.

| Pour | Appelez |
|---|---|
| Trouver un nœud ou une arête | `node()`, `edge()`, `edgesFrom()`, `edgesTo()` |
| Ajouter un nœud, devant les autres | `withNode()`, avec un identifiant de `freshId()`, 16 chiffres hexadécimaux comme les écrit Obsidian |
| Changer un nœud à sa place | `replacingNode()`, avec un nœud construit à partir de lui : `withText()`, `withBox()`, `movedBy()`, `withColor()`, `withLabel()` |
| Retirer un nœud et les arêtes qui le touchent | `withoutNode()` |
| Ajouter, changer ou retirer une arête | `withEdge()`, `replacingEdge()`, `withoutEdge()` |
| Changer l'empilement d'un nœud | `bringToFront()`, `sendToBack()` |
| Encadrer tous les nœuds | `bounds()`, null pour un canevas vide |

## Extensions

Tout champ que le format ne définit pas, sur le canevas, un nœud ou une arête, est gardé dans son tableau `extra` et
réécrit après les champs du format. Une application garde ses propres données de la même façon : `withExtra()` ajoute
un champ et `withoutExtra()` le retire. Le nom porte un préfixe de lettres minuscules, de chiffres et de tirets, tel
que `mind-map:folded`, pour qu'il ne rencontre jamais un champ qu'une version ultérieure du format ajouterait, et que
les autres applications le laissent passer. Le nom d'un champ du format est refusé.

## Afficher un canevas en sûreté

Un canevas vient de n'importe où, et le format accepte n'importe quelle chaîne comme chemin ou comme adresse. Avant
d'en montrer un :

- résolvez le chemin d'un `FileNode` seulement si `hasConfinedPath()` est vrai — un chemin relatif, sans segment `..`,
  sans schéma ni octet NUL — et toujours dans le dossier auquel appartient le canevas ;
- montrez ou suivez l'adresse d'un `LinkNode` seulement si `isWebAddress()` est vrai, une adresse http ou https,
  jamais une adresse `javascript:` ou `data:` ;
- convertissez le Markdown d'un `TextNode` avec un convertisseur qui purifie le HTML, tel que `phil/markup`, qui le
  donne aussi en UJO ;
- mettez une `Color` telle quelle dans un attribut de style : prédéfinie ou hexadécimale, elle ne contient rien
  d'autre.

## Normes

- JSON Canvas 1.0, 2024-03-11, publié par Obsidian sous licence MIT : <https://jsoncanvas.org/spec/1.0/>.
- RFC 8259, The JavaScript Object Notation (JSON) Data Interchange Format.
