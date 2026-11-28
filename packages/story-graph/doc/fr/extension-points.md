<!-- phil-dev source-sha256=e9af15d2105c244117f847c8980772e44ce490b452150f067ecee46b2984dd81 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Conditionner un choix par ce que l'application sait — un résultat de quiz, une date, un groupe | Passez un `Phil\Rules\Fact\FactSource` à `Navigator::choices()` et `choose()`, et nommez ses faits dans les conditions |
| Ajouter un genre de condition | Écrivez un type de condition de `phil/rules` et enregistrez-le dans les `ConditionTypes` donnés à `Json\StoryReader` |
| Permettre de plus grandes histoires ou garder un historique plus long | Passez des `Limits` à `Story`, `Json\StoryReader`, `Json\ReadingCodec` et `Twee\TweeReader` |
| Borner les conditions | Passez les limites de `phil/rules` à `Json\StoryReader` |
| Évaluer une lecture | Lisez le `outcome` de la fin que donne `Navigator::current()`, et les variables de la lecture |
| Stocker les histoires et les lectures | Utilisez les formes JSON, ou associez les propriétés publiques à des colonnes |
| Montrer la carte d'une histoire | Utilisez `Canvas\CanvasExporter`, ou parcourez `Story::$nodes` |

## Ce qui est stable

- Les valeurs de `NodeKind`, `WhenLocked`, `EffectKind`, `Check\FindingKind` et `Check\Severity`, et les raisons de
  `Exception\ChoiceUnavailable` : des codes stables qu'une application stocke ou traduit.
- Les faits qu'une condition lit dans la lecture : `var.<name>`, `visits.<node>`, `story.node` et `story.turns`.
- La version 1 de la forme JSON des histoires et des lectures : une forme ultérieure prend une autre version, et les
  lecteurs disent laquelle ils lisent.
- Les identifiants `c1`, `c2`… que le lecteur Twee donne aux liens d'un passage, dans leur ordre.

## Exceptions

Chaque exception implémente `Exception\StoryGraphException` :

- `Exception\InvalidStory` : une histoire, ou sa forme JSON, qui enfreint une règle du modèle ;
- `Exception\InvalidReading` : une lecture, ou sa forme JSON, qui enfreint une règle du modèle, ou une lecture d'une
  autre histoire ou d'une autre révision ;
- `Exception\ChoiceUnavailable` : un choix non ouvert là où en est la lecture, avec sa `reason` ;
- `Exception\InvalidTwee` : une source Twee que le lecteur refuse, ou une histoire que l'écrivain ne peut exprimer ;
- `Exception\LimitExceeded` : une borne de `Limits` franchie ;
- `Exception\InvalidLimit` : une borne de `Limits` hors de son intervalle.

Les messages nomment des nœuds, des choix, des variables et des pointeurs JSON, jamais le corps d'un nœud ni la valeur
d'une variable, de sorte qu'on peut les journaliser.
