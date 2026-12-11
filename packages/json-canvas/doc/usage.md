# Usage

## Reading and writing

`JsonCanvas::decode()` reads the text of a `.canvas` file into a `Canvas`; `JsonCanvas::encode()` writes it back,
indented with tabs as Obsidian does, or compact with `pretty: false`. `Canvas::fromArray()` reads a canvas already
decoded, as objects or as arrays with keys, and `Canvas::toArray()` gives it back as arrays.

The fields are written in the order of the specification, the unset ones left out, then the fields the format does
not define in the order they were read. A file Obsidian wrote, read and written back unchanged, comes out byte for
byte the same, so that a version control system shows only what changed.

A file that breaks the format throws `InvalidCanvas`. Its message names the field, such as
`The canvas is invalid at nodes[3].color: …`, and its `path` and `reason` give the two parts apart. The format is
refused where it speaks:

- every node has an id, a type, and its position and size as integers — `10.0` is read as `10`, `10.5` is refused —
  and no size is negative;
- a text node has its text, a file node its path, a link node its address; a subpath starts with `#`;
- a color is a preset from `"1"` to `"6"` or a hex color of 3 or 6 digits;
- a side, an end and a background style are among the values of the specification;
- an id is never empty, and is taken only once among the nodes and the edges together;
- every edge starts and ends at a node of the canvas.

A `null` field is read as absent. The text is read in JSON, at most 64 levels deep.

## Nodes and edges

A canvas holds four types of nodes, all with an id, a `Rectangle` and an optional `Color`:

| Node | Holds |
|---|---|
| `TextNode` | Text in Markdown. |
| `FileNode` | The path of a file, and optionally a `subpath`, a heading or a block such as `#Act 1`. |
| `LinkNode` | The address of a web page. |
| `GroupNode` | A frame, with an optional label, background image and `BackgroundStyle`. |

A node of a type the format does not define is read as an `UnknownNode`: it keeps its type and its fields, and is
written back as it was read.

The order of the nodes is their stacking order: the first is drawn at the back, the last in front. A group lists no
node: it holds those that lie wholly inside it, which `Canvas::nodesIn()` finds, nested groups and their nodes
included.

An `Edge` joins two nodes, optionally from a `Side` of each. Its ends are `EdgeEnd::None` or `EdgeEnd::Arrow`; left
unset, they are drawn as the format says — no arrow at the start, an arrow at the end — which `startShape()` and
`endShape()` give, and they stay unset when written back.

The six preset colors are left to the application, so that they follow its theme: `Color::presetColor()` gives the
`PresetColor`, red, orange, yellow, green, cyan or purple, and null for a hex color.

## Editing

The objects are immutable: every change gives a new object. A `Canvas` is valid whatever is done to it, so a change
that would break it throws `InvalidCanvas` and leaves the canvas as it was.

| To | Call |
|---|---|
| Find a node or an edge | `node()`, `edge()`, `edgesFrom()`, `edgesTo()` |
| Add a node, in front of the others | `withNode()`, with an id from `freshId()`, 16 hex digits as Obsidian writes them |
| Change a node in its place | `replacingNode()`, with a node built from it: `withText()`, `withBox()`, `movedBy()`, `withColor()`, `withLabel()` |
| Remove a node and the edges that touch it | `withoutNode()` |
| Add, change or remove an edge | `withEdge()`, `replacingEdge()`, `withoutEdge()` |
| Restack a node | `bringToFront()`, `sendToBack()` |
| Frame every node | `bounds()`, null for an empty canvas |

## Extensions

Every field the format does not define, on the canvas, a node or an edge, is kept in its `extra` array and written
back after the fields of the format. An application keeps its own data the same way: `withExtra()` adds a field and
`withoutExtra()` removes it. The name carries a prefix of lowercase letters, digits and dashes, such as
`mind-map:folded`, so that it never meets a field a later version of the format adds, and other applications pass it
over. A name of a field of the format is refused.

## Showing a canvas safely

A canvas comes from anywhere, and the format accepts any string as a path or an address. Before showing one:

- resolve the path of a `FileNode` only when `hasConfinedPath()` is true — a relative path, without a `..` segment, a
  scheme or a NUL byte — and still within the folder the canvas belongs to;
- show or follow the address of a `LinkNode` only when `isWebAddress()` is true, an http or https address, never a
  `javascript:` or `data:` one;
- convert the Markdown of a `TextNode` with a converter that purifies the HTML, such as `phil/markup`, which also
  gives it as UJO;
- put a `Color` in a style attribute as it is: a preset or a hex color, it holds nothing else.

## Standards

- JSON Canvas 1.0, 2024-03-11, published by Obsidian under the MIT license: <https://jsoncanvas.org/spec/1.0/>.
- RFC 8259, The JavaScript Object Notation (JSON) Data Interchange Format.
