# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `JsonCanvas` | Reads a `.canvas` file into a `Canvas`, and writes one back, indented with tabs or compact. |
| `Canvas` | The nodes in stacking order and the edges, always valid; finding, editing and restacking them. |
| `Node\Node` | What every node has: an id, a `Rectangle`, a color and its extension fields. |
| `Node\TextNode` | A node of Markdown text. |
| `Node\FileNode` | A node that shows a file by its path, with an optional subpath, and whether that path is confined. |
| `Node\LinkNode` | A node that shows a web page, and whether its address is an http or https one. |
| `Node\GroupNode` | A frame around the nodes inside it, with a label and a background image. |
| `Node\UnknownNode` | A node of a type the format does not define, kept with its fields as read. |
| `Edge` | A line from one node to another, its sides, its ends, its color and its label. |
| `Rectangle` | A position and a size in canvas pixels; containment, union and moving. |
| `Color` | A preset or a hex color, nothing else. |
| `PresetColor` | The six preset colors of the format: red, orange, yellow, green, cyan and purple. |
| `Side` | The side of a node an edge is attached to. |
| `EdgeEnd` | No arrow, or an arrow. |
| `BackgroundStyle` | Cover, ratio or repeat, for the background of a group. |
| `Exception\JsonCanvasException` | Every exception the library throws. |
| `Exception\InvalidCanvas` | A canvas that breaks the format, with the path of the field and the reason. |
