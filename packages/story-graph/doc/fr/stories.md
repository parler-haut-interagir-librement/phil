<!-- phil-dev source-sha256=613a98548ae56b810406969570a5fbd84fcdb9afe65d7fd79887269f7da05fca -->
# Histoires et lectures

## Le modèle

Une `Story` contient son identifiant, sa révision, un titre facultatif, le nœud où commence une lecture, ses nœuds dans
l'ordre que l'auteur leur a donné, et ses variables avec leurs valeurs initiales.

| Type | Contient |
|---|---|
| `Node` | Un identifiant, un genre (`NodeKind::Passage` ou `NodeKind::Ending`), un corps, un titre facultatif, des étiquettes, des choix, des effets appliqués à l'entrée, et le résultat d'une fin |
| `Choice` | Un identifiant unique dans son nœud, un libellé, un nœud cible, une condition facultative, ses réglages `once`, `whenLocked` et `fallback`, et des effets appliqués quand il est pris |
| `Effect` | `Effect::set($variable, $value)` ou `Effect::add($variable, $integer)` |

Le corps est le texte de l'auteur — Markdown, UJO (Universal JSON Output) en JSON, ou texte brut — gardé tel quel. La
bibliothèque ne le met pas en forme et ne l'assainit pas : la page qui l'affiche l'échappe ou en produit le rendu comme
pour n'importe quel texte écrit par un auteur.

### Les noms

| Nom | Forme |
|---|---|
| Identifiant de nœud | Jusqu'à 200 octets d'UTF-8, aucun caractère de contrôle, aucune espace à l'une ou l'autre extrémité, aucun de `[`, `]`, `{`, `}`, `\|`, `\`, `->`, `<-` — le nom d'un passage Twee, comme `The dark cave` |
| Identifiant de choix, nom de variable, résultat | Une lettre, puis jusqu'à 63 lettres, chiffres, `_`, `.` ou `-` |
| Étiquette | Un mot d'au plus 64 octets, sans `[`, `]`, `{`, `}` ni `\` |
| Identifiant d'histoire | Une lettre ou un chiffre, puis jusqu'à 127 lettres, chiffres, `_`, `.`, `:` ou `-` ; un UUID convient |
| Révision | De 1 à 64 caractères ASCII imprimables sans espace ; `1` par défaut |
| Titre, libellé | Une ligne de 1 à 1 024 octets |

Une variable contient un entier entre −2⁵³ + 1 et 2⁵³ − 1, un booléen, ou un texte d'au plus 1 024 octets ; son genre
est celui de sa valeur initiale.

### Ce qu'une histoire refuse

Le constructeur refuse, avec `Exception\InvalidStory` : deux nœuds de même identifiant, un départ ou une cible de choix
que l'histoire ne contient pas, une fin qui a des choix, un résultat sur un passage, deux choix ou deux étiquettes de
même nom dans un nœud, un effet sur une variable que l'histoire ne déclare pas, un `set` d'un autre genre, un `add` sur
une variable qui n'est pas un entier. Au-delà d'une borne de ses `Limits`, il lève `Exception\LimitExceeded`. Une
histoire qui passe peut tout de même être mal formée — un passage sans issue, un nœud que personne n'atteint — : c'est
ce que signale [le vérificateur](checking.md).

## Les conditions

Une condition est une `Phil\Rules\Rule`. Elle lit des faits, que `ReadingFacts` donne depuis la lecture, puis depuis
l'application :

| Fait | Valeur |
|---|---|
| `var.<name>` | La valeur d'une variable que l'histoire déclare |
| `visits.<node>` | Le nombre de fois où le lecteur est entré dans le nœud, 0 s'il n'y est jamais entré |
| `story.node` | L'identifiant du nœud courant |
| `story.turns` | Le nombre de choix pris |
| tout autre nom | Demandé aux faits que passe l'application, comme `quiz.score` ou `enrolment.date` |

Les noms sous `var.`, `visits.` et `story.` ne sont jamais demandés à l'application, qui ne peut donc pas masquer la
lecture. Un nom de fait de `phil/rules` est un identifiant — lettres, chiffres, `_`, `.`, `:`, `/` et `-` —, de sorte
que `visits.<node>` ne lit que les nœuds dont les identifiants ont cette forme, comme `case-2`, non `The dark cave`.
Une condition peut employer chaque type intégré de `phil/rules` et chaque type que l'application enregistre dans les
`ConditionTypes` avec lesquels elle lit les histoires.

```json
{"version": 1, "condition": {"all": [
    {"type": "fact.compare", "operands": {"fact": "var.score", "operator": "gte", "value": 3}},
    {"type": "fact.compare", "operands": {"fact": "quiz.score", "operator": "gte", "value": 80}}
]}}
```

## Le navigateur

`Navigator` fait avancer une lecture dans une histoire ; il ne garde aucun état.

| Méthode | Donne |
|---|---|
| `start($story)` | Une lecture au départ, avec les variables initiales et les effets du départ appliqués |
| `choices($story, $reading, $facts = null)` | Les `ChoiceOption` que voit le lecteur |
| `choose($story, $reading, $choiceId, $facts = null)` | La lecture après le choix |
| `current($story, $reading)` | Le nœud où se trouve la lecture |
| `isFinished($story, $reading)` | Si ce nœud est une fin |
| `adopt($story, $reading)` | Une lecture d'une révision antérieure, amenée à celle-ci |

### Les choix que voit un lecteur

Dans l'ordre du nœud :

1. un choix à usage unique déjà pris dans cette lecture est écarté ;
2. un choix dont la condition échoue est verrouillé : écarté quand son `whenLocked` est `Hide`, la valeur par défaut,
   listé avec `open: false` et le `Result` de la condition quand il est `Show` — `Result::explanation()` donne les
   feuilles qui ont échoué, pour « lisez d'abord le cas » ;
3. un choix de repli n'est listé que si aucun autre choix n'est ouvert.

Une fin ne donne aucun choix.

### Prendre un choix

`choose()` applique les effets du choix, entre dans sa cible — compte la visite, garde le choix à usage unique comme
utilisé, ajoute une `Step` à l'historique — et applique les effets de la cible. Les effets s'exécutent dans leur ordre ;
un `add` sature à la borne des entiers. Il lève `Exception\ChoiceUnavailable` avec une `reason` stable :

| Raison | Quand |
|---|---|
| `choice.unknown` | Le nœud ne contient aucun choix de ce nom |
| `choice.locked` | Sa condition échoue |
| `choice.used` | Il ne peut être pris qu'une fois et l'a été |
| `choice.fallback` | C'est un choix de repli et un autre choix est ouvert |
| `reading.ended` | La lecture se trouve sur une fin |

## Les lectures

Une `Reading` contient l'identifiant de l'histoire, la révision, le nœud courant, les variables, les visites de chaque
nœud, les choix à usage unique utilisés, le nombre de choix pris et les derniers pas — `Limits::$maxHistory` au plus,
500 par défaut, les plus anciens écartés d'abord. Elle ne contient aucun identifiant de personne : l'application la
stocke à côté de l'apprenant ou du joueur, dans une colonne ou par `Json\ReadingCodec`. Une lecture est une valeur :
chaque pas en donne une nouvelle.

## Les révisions

La révision d'une histoire nomme sa version : un compteur, une date, ou l'empreinte que donne
`Json\StoryWriter::fingerprint()`. Une lecture garde la révision sur laquelle elle a été lue, et `choices()`,
`choose()` et `current()` refusent, avec `Exception\InvalidReading`, une lecture d'une autre histoire ou d'une autre
révision. `adopt()` amène une lecture d'une révision antérieure à l'histoire telle qu'elle est :

- les variables que l'histoire ne déclare plus sont écartées, les nouvelles prennent leur valeur initiale, et une
  variable dont le genre a changé est remise à zéro ;
- les visites des nœuds supprimés, et les choix utilisés qui sont supprimés ou ne sont plus à usage unique, sont
  oubliés ;
- le nœud courant, le nombre de pas et l'historique sont gardés.

Une lecture qui se trouve sur un nœud que l'histoire ne contient plus est refusée : l'application la recommence, ou la
déplace vers un nœud de son choix en construisant une `Reading`.
