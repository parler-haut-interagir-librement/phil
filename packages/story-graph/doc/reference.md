# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Story` | A branching story: identifier, revision, title, start, nodes and variables, checked whole. |
| `Node` | A passage or an ending: body, title, tags, choices, effects on entry, outcome. |
| `NodeKind` | Passage or ending. |
| `Choice` | A way out of a node: label, target, condition, once-only, locked display, fallback, effects. |
| `WhenLocked` | Hide a locked choice, or show it locked. |
| `Effect` | A change to a variable: set a value or add to an integer. |
| `EffectKind` | Set or add. |
| `Limits` | The bounds of stories, readings and sources. |
| `Navigator` | Starts a reading, lists the choices open, takes one, adopts a reading of an earlier revision. |
| `Reading` | Where one reader stands: node, variables, visits, used choices, turns, latest steps. |
| `Step` | One choice taken: the node left, the choice, the node entered. |
| `ChoiceOption` | A choice as the reader sees it: open or locked, with the result of its condition. |
| `ReadingFacts` | The facts a condition reads: the reading's, then the application's. |
| `Check\GraphChecker` | Finds dead ends, unreachable nodes, traps, stalls, unknown facts, missing endings and loops. |
| `Check\Report` | The findings of one check, errors first. |
| `Check\Finding` | One finding: kind, nodes, choice, subject. |
| `Check\FindingKind` | What was found, with its severity. |
| `Check\Severity` | Error, warning or notice. |
| `Json\StoryReader` | Reads the versioned JSON form of a story, strictly. |
| `Json\StoryWriter` | Writes the versioned JSON form of a story, and its fingerprint. |
| `Json\ReadingCodec` | Readings to and from versioned JSON. |
| `Twee\TweeReader` | Reads a Twee 3 source into a story. |
| `Twee\TweeImport` | The story read from Twee, and the notes of what was left out. |
| `Twee\TweeWriter` | Writes a story as Twee 3. |
| `Canvas\CanvasExporter` | The map of a story as a JSON Canvas 1.0 document. |
| `Exception\StoryGraphException` | Every exception of the package. |
| `Exception\InvalidStory` | A story refused. |
| `Exception\InvalidReading` | A reading refused, or one of another story or revision. |
| `Exception\ChoiceUnavailable` | A choice not open where the reading stands, with its reason. |
| `Exception\InvalidTwee` | A Twee source refused, or a story Twee cannot express. |
| `Exception\LimitExceeded` | A bound crossed. |
| `Exception\InvalidLimit` | A bound out of its range. |
