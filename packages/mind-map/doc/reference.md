# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `MindMap` | A valid tree of topics under one root; finding topics, their parents and depths, the ids under a topic, a fresh id, and the changes by id. |
| `Topic` | One line of plain text with its id, its children and whether it is folded; the rules of ids and texts. |
| `Format\MindMapJson` | The stored form of a map, as JSON or as an array. |
| `Format\Opml` | Reads and writes OPML 2.0 outlines, the folds in the `expansionState`. |
| `Format\MarkdownOutline` | Reads and writes Markdown outlines as Markmap does, the folds in a comment; escapes text for Markdown. |
| `Format\Freeplane` | Reads and writes the `.mm` files of Freeplane and FreeMind, with their ids and folds. |
| `Format\UjoOutline` | Turns a map into a UJO document of one list block, and reads one back. |
| `Format\CanvasExport` | Lays a map out as a JSON Canvas. |
| `Html\OutlineHtml` | Writes a map as an accessible nested list that folds in `<details>`. |
| `Exception\MindMapException` | Every exception the library throws. |
| `Exception\InvalidMindMap` | A map or a file that breaks a rule, with the place and the reason. |
| `Exception\UnknownTopic` | A change that names a topic the map lacks, with its id. |
