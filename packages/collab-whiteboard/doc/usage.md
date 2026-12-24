# Usage

## The board

A `Scene` is what a board shows: the `Canvas` of `phil/json-canvas`, whose cards are text, link, file and group nodes
joined by edges, and the `Stroke`s of ink drawn over them. The strokes are drawn above every card, the first at the
back. An id is unique among the nodes, the edges and the strokes together; `freshId()` gives one that nothing on the
board has.

A stroke has an id, a `StrokeKind`, its `Point`s, the width of its pen and an optional `Color`, the ink of the theme
when null:

| Kind | Points |
|---|---|
| `Freehand` | Every point the pen went through, at least one; a single point is a dot. |
| `Line` | From the first point to the second. |
| `Arrow` | A line with an arrowhead at its second point. |
| `Rectangle` | The rectangle whose opposite corners are the two points. |
| `Ellipse` | The ellipse inscribed in that rectangle. |

The coordinates are the integer units of JSON Canvas. The objects are immutable: every change gives a new scene.

## Files

`WhiteboardFile::encode()` writes a board as a `.canvas` file, indented with tabs as Obsidian writes, or compact;
`WhiteboardFile::decode()` reads one and checks it against the `Limits`. The ink goes into the canvas field
`collab-whiteboard:strokes`, which the other readers of JSON Canvas pass over: Obsidian shows the cards and edges, and
keeps the ink when it writes the file back. A canvas without that field is a board without ink, and a board without
ink is written exactly as the canvas was read.

## Operations

A participant sends one operation at a time, as JSON; `Operations::decode()` reads it, and refuses anything else with
`InvalidWhiteboard` before it reaches the board.

| `op` | Fields | Does |
|---|---|---|
| `draw` | `stroke` | Adds a stroke in front of the others. |
| `place` | `node` | Adds a card in front of the others. |
| `update-node` | `node` | Puts a card in place of the one with its id: its text, its size, its color. |
| `connect` | `edge` | Joins two cards. |
| `update-edge` | `edge` | Puts an edge in place of the one with its id. |
| `move` | `ids`, `dx`, `dy` | Moves cards and strokes; the edges follow their cards. |
| `erase` | `ids` | Erases cards, edges and strokes, and the edges of the erased cards. |
| `restack` | `id`, `to`: `front` or `back` | Moves a card among the cards, or a stroke among the strokes. |
| `clear` | — | Empties the board. |

A stroke is `{"id": "…", "kind": "freehand", "points": [[x, y], …], "width": 2, "color": "1"}`; a node and an edge
are written as JSON Canvas writes them.

The server applies the operations in the order it receives them, each to the latest board: the last change of an
element wins. An operation on an element another participant has erased is refused, except a move or an erase,
which pass over it, so that two participants erasing the same thing both succeed.

## Collaboration

`Collaboration` applies the operations of participants to their boards. The application authenticates each
participant and gives them a `Participant`: an opaque id, never a name or an address, since it travels to the others
with every change, and a `Role`.

| Role | May |
|---|---|
| `Viewer` | See the board, the laser pointers and the presenter's view. |
| `Editor` | Also draw, write, move, erase and point with the laser. |
| `Facilitator` | Also clear the board, replace it with an imported one, and lead the others' view. |

`apply()` checks the role, applies the operation to the stored board, checks the result against the `Limits`, and
saves it under the next version. The store keeps a board only if its stored version is still the one before, so two
servers applying operations to one board at once never lose one: the operation is applied again to the newer board,
up to five times, then `WhiteboardBusy` asks the participant to send it again. A refused operation leaves the board
as it was and tells no one.

`open()` gives the board as stored, or an empty one at version 0. A participant loads it when they arrive, and again
when a change does not follow the version they have: they missed one.

`point()` shows where an editor points, and `present()` leads every participant's view to the facilitator's
`Viewport`, once or continuously, until `FollowMode::Stop`. Neither is stored. Each participant fits the presenter's
area to their own screen.

To import a `.canvas` file or an export into a board, read it, then apply a `ReplaceScene` as a facilitator. The
participants hear only that the board was replaced, and load it again.

## Updates

`MercureWhiteboardUpdates` publishes what happens on a board on its topic, `phil-collab-whiteboard/boards/{id}` by
default, with the board id encoded:

```json
{"type": "change", "version": 7, "by": "m-42", "operation": {"op": "erase", "ids": ["8f2c41d0a9e3b765"]}}
{"type": "laser", "by": "m-42", "x": 120, "y": -40}
{"type": "view", "by": "m-7", "follow": "continuous", "x": 0, "y": 0, "width": 1280, "height": 720}
```

The updates are private: they carry the board's content, so the application authorizes each participant to subscribe
to the topic of their board, through the authorization cookie or a token of the hub, and `subscribeUrl()` gives the
address their browser subscribes to, in the version of the protocol set for the hub: `match` for Mercure 1.0, `topic`
for a 0.x hub. The hub gives each update its own id.

Another transport implements `WhiteboardUpdates`.

## Limits

`Limits` bounds a board on every file read and after every operation, so that no participant fills the store, the
hub or the others' browsers:

| Limit | Default |
|---|---|
| Nodes, edges and strokes together | 5,000 |
| Points of every stroke together | 250,000 |
| Points of one stroke | 5,000 |
| UTF-8 bytes of one text, label, address or path | 20,000 |
| Distance of a coordinate from the origin, and a size | 10,000,000 |
| Width of the pen | 64 |
| Bytes of the board written as JSON, and of a file read | 16 MiB |
| Bytes of an operation | 512 KiB |

A move goes up to twice the largest coordinate, so the largest coordinate is at most a quarter of `PHP_INT_MAX`.
The fields of other applications that ride along on the cards count in the size of the board as JSON.

Rate limiting the operations and the laser pointer of a participant is left to the application, with
`symfony/rate-limiter` for instance.

## Exports

`SvgExport::export()` draws a board as an SVG image: the cards with their text shown as written, never rendered into
markup, the edges between the facing sides of their cards or the sides they name, with their arrows and labels, then
the ink. The six preset colors come from a `Palette`, Obsidian's by default. The image goes through
`phil/svg-sanitizer` before it is returned, so that it is safe to serve under the policy of content from people.

The image carries the board in its `<metadata>` element, its JSON escaped to ASCII. `SvgExport::import()` reads it
back, without network, document type or entities, and checks it against the limits.

A PNG image is drawn by the browser. `PngScene::embed()` adds the board to it, in an iTXt chunk with the keyword
`phil-collab-whiteboard`, before its end, in place of a board it already carried; other programs show the image
and pass the chunk over. `PngScene::extract()` reads the board back, after checking the CRC of every chunk up to the
end.

## Standards

- JSON Canvas 1.0, 2024-03-11: <https://jsoncanvas.org/spec/1.0/>.
- Mercure, IETF Internet-Draft `draft-dunglas-mercure`: <https://mercure.rocks/spec>.
- Scalable Vector Graphics (SVG) 1.1 (Second Edition), W3C Recommendation, 2011-08-16.
- Extensible Markup Language (XML) 1.0 (Fifth Edition), section 2.2, the characters a document may hold.
- Portable Network Graphics (PNG) Specification (Third Edition), W3C Recommendation, 2025-06-24, sections 5 and
  11.3.3.4.
