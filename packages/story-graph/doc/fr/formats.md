<!-- phil-dev source-sha256=f9bb57e5eb808181c66af8a832b969b560edef40a61f9d57f6c75820d7ab6d7d -->
# Formats

## La forme JSON d'une histoire

`Json\StoryWriter` écrit une histoire sous la forme `{"version": 1, "story": {…}}` et `Json\StoryReader` la relit en
la même histoire. C'est la forme sans perte : tout ce que contient une histoire est conservé.

```json
{"version": 1, "story": {
    "id": "lesson-3", "revision": "1", "title": "Handling a complaint", "start": "Intro",
    "variables": {"readCase": false, "score": 0},
    "nodes": [
        {"id": "Intro", "body": "A customer calls…", "tags": ["opening"], "choices": [
            {"id": "read", "label": "Read the case", "target": "Case",
             "effects": [{"set": "readCase", "value": true}]},
            {"id": "decide", "label": "Decide now", "target": "Decision", "whenLocked": "show",
             "condition": {"version": 1, "condition":
                {"type": "fact.equals", "operands": {"fact": "var.readCase", "value": true}}}}
        ]},
        {"id": "Case", "body": "The file says…", "effects": [{"add": "score", "value": 1}],
         "choices": [{"id": "decide", "label": "Decide", "target": "Decision", "once": true}]},
        {"id": "Good", "kind": "ending", "outcome": "passed"}
    ]
}}
```

| Membre | De | Valeur par défaut |
|---|---|---|
| `id`, `start`, `nodes` | l'histoire | obligatoire |
| `revision` | l'histoire | `"1"` |
| `title`, `variables` | l'histoire | aucune |
| `id` | un nœud | obligatoire |
| `kind` | un nœud | `"passage"` ; sinon `"ending"` |
| `title`, `body`, `tags`, `effects`, `outcome`, `choices` | un nœud | aucune |
| `id`, `label`, `target` | un choix | obligatoire |
| `condition` | un choix | aucune ; une règle sous la forme JSON versionnée de `phil/rules` |
| `once`, `fallback` | un choix | `false` |
| `whenLocked` | un choix | `"hide"` ; sinon `"show"` |
| `effects` | un choix | aucune ; chacun `{"set": name, "value": v}` ou `{"add": name, "value": n}` |

L'écrivain place les membres dans cet ordre et omet ceux qui portent leur valeur par défaut, de sorte qu'une même
histoire s'écrit toujours avec le même texte ; `fingerprint()` est le SHA-256 de ce texte, utilisable comme révision.
Le lecteur est strict : un membre inconnu, une valeur d'un autre genre, une version autre que 1, un JSON de plus de 64
niveaux de profondeur, ou une condition que `phil/rules` n'accepte pas font refuser toute l'histoire avec
`Exception\InvalidStory`, en nommant le pointeur JSON fautif ; les bornes de `Limits` tiennent pendant la lecture, la
taille de la source d'abord. Les conditions sont lues avec les `ConditionTypes` donnés au lecteur, et les limites de
`phil/rules` qu'on lui donne bornent chacune d'elles.

## Les lectures conservées

`Json\ReadingCodec` encode une lecture en JSON versionné et la décode :

```json
{"version": 1, "reading": {"story": "lesson-3", "revision": "1", "node": "Case",
  "variables": {"readCase": true, "score": 1}, "visits": [["Intro", 1], ["Case", 1]],
  "used": [], "turns": 1, "history": [["Intro", "read", "Case"]]}}
```

Les visites et les choix utilisés sont des listes de paires plutôt que des objets, afin qu'un nœud nommé `7` se relise
tel que le texte qu'il est. Chaque membre est obligatoire, dans cet ordre ; le décodeur vérifie chacun d'eux et les
bornes de `Limits`, et lève `Exception\InvalidReading` ou `Exception\LimitExceeded`. Il n'a pas besoin de l'histoire :
`Navigator` vérifie la lecture contre l'histoire quand il s'en sert. Une lecture conservée porte les valeurs des
variables, qui peuvent dire ce qu'un apprenant a choisi : conservez-la comme l'application conserve les réponses de
l'apprenant.

## Twee 3

Twee est la forme textuelle des histoires de Twine. `Twee\TweeReader::read($source, $id = null)` donne un
`Twee\TweeImport` : l'histoire et les notes de ce qu'elle a laissé de côté.

- Chaque passage devient un nœud qui porte son nom, avec ses étiquettes ; le bloc de métadonnées d'un en-tête (les
  positions pour l'éditeur de Twine) est vérifié comme du JSON et mis de côté ; les échappements des en-têtes sont lus.
- Ses liens — `[[Target]]`, `[[Label|Target]]`, `[[Label->Target]]`, `[[Target<-Label]]` — deviennent ses choix, `c1`,
  `c2`… dans leur ordre. Une ligne qui ne contient que des liens quitte le corps ; un lien au milieu d'une phrase y
  laisse son libellé.
- Un passage sans lien est une fin.
- `StoryTitle` donne le titre ; `StoryData` donne l'identifiant (son IFID) et le départ, sinon le passage `Start`
  démarre l'histoire ; sans IFID, `$id` est l'identifiant.
- Les passages de script et de feuille de style, les liens vers des passages qui n'existent pas, les fixeurs (`][…`) et
  le texte avant le premier passage sont laissés de côté et notés avec leur ligne : 100 notes au plus sont gardées,
  `noteCount` les compte toutes, et `isComplete()` dit si rien n'a été laissé de côté.
- Les macros des formats d'histoire — Harlowe, SugarCube et d'autres — sont gardées comme du texte dans le corps et
  jamais exécutées. Les conditions et les effets sont ceux de l'histoire, dans sa forme JSON.

Le lecteur refuse avec `Exception\InvalidTwee`, en nommant la ligne : une source qui n'est pas en UTF-8, un passage
nommé deux fois ou dont le nom n'est pas un identifiant de nœud, un en-tête mal formé, un `StoryData` qui n'est pas un
objet JSON, un départ ou un identifiant manquant, un libellé de plus de 1 024 octets. Les retours chariot et une marque
d'ordre des octets sont lus.

`Twee\TweeWriter::write($story)` écrit du Twee que le lecteur relit en le même Twee : `StoryTitle`, `StoryData` avec
l'identifiant de l'histoire comme IFID — Twine attend un UUID — et le départ, puis un passage par nœud, son corps dont
les lignes qui commencent par `::` sont échappées, et un lien par ligne ensuite, `[[Target]]` quand le libellé est la
cible, sinon `[[Label->Target]]`. Twee ne porte que le texte, les liens et les étiquettes : les titres des nœuds, les
variables, les effets, les conditions, les réglages des choix, les résultats et la révision ne sont pas écrits, et un
passage sans choix se relit comme une fin. L'écrivain refuse, avec `Exception\InvalidTwee`, ce que Twee relirait
autrement : un corps qui contient `[[`, un libellé qui contient `|`, `[[`, `]]` ou `][` ou une espace à une extrémité,
et un nœud nommé `StoryTitle` ou `StoryData` ou portant l'étiquette `script` ou `stylesheet`.

## La carte JSON Canvas

`Canvas\CanvasExporter` donne la carte d'une histoire comme un document JSON Canvas 1.0, en tableau ou en JSON, à
ouvrir dans un éditeur de canevas : un nœud de texte par nœud de l'histoire, qui montre son titre ou son identifiant et
le résultat d'une fin, et une arête par choix, étiquetée du choix. Les nœuds sont disposés en colonnes selon leur
distance au départ, les nœuds qu'aucun choix n'atteint dans une dernière colonne ; le départ est vert (préréglage `4`)
et les fins violettes (préréglage `6`). Les corps ne sont pas copiés. Les identifiants du canevas sont `n1`, `n2`… et
`e1`, `e2`… dans l'ordre de l'histoire, de sorte qu'une même histoire donne toujours le même document. La carte est une
image de l'histoire, non une forme dont on la relit.
