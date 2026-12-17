# phil/json-canvas

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/json-canvas/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/json-canvas)

**Read and write JSON Canvas 1.0 files as Obsidian writes them: unknown fields kept, ids and edges checked.**

phil/json-canvas is a plain PHP library.

JSON Canvas is the open format of infinite canvases, made for Obsidian Canvas and published under the MIT license:
nodes of text, files, links and groups laid out in pixels, and the edges between them. This library reads a
`.canvas` file into immutable objects, lets an application change them, and writes the file back. It is the common
format of the PHIL mind maps, whiteboards and diagrams.

The reading is lenient where the format may grow and strict where it speaks. A field or a node type it does not
define is kept and written back, so a file from Obsidian or from a later version loses nothing on its way through.
A field it defines must be as it says: a position that is not an integer, a color that is neither a preset nor a hex
color, two objects with one id, or an edge to a node the canvas lacks are refused, with the path of the field. A file
Obsidian wrote, read and written back unchanged, comes out byte for byte the same.

## Status

| Part | State |
|---|---|
| `JsonCanvas`: reading and writing `.canvas` files, indented with tabs as Obsidian does | Implemented |
| `Canvas`: nodes in stacking order, edges, ids unique across both, edges checked against the nodes | Implemented |
| Text, file, link and group nodes, and nodes of an unknown type kept as read | Implemented |
| Editing: adding, replacing, removing and restacking nodes and edges, the groups' contents, the bounds | Implemented |
| Extension fields, named with a prefix, kept on the canvas, its nodes and its edges | Implemented |
| Safety checks for renderers: confined file paths, web addresses only | Implemented |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Reading and writing, the nodes and edges, editing, extensions and showing a canvas safely. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/json-canvas
```

```php
use Phil\JsonCanvas\{Edge, JsonCanvas, Rectangle};
use Phil\JsonCanvas\Node\TextNode;

$canvas = JsonCanvas::decode(file_get_contents('plot.canvas'));

$plan = $canvas->node('6f0ad84f44ce9c17');
$idea = new TextNode($canvas->freshId(), new Rectangle(300, 0, 250, 60), 'The **heist** fails');
$canvas = $canvas->withNode($idea);
$canvas = $canvas->withEdge(new Edge($canvas->freshId(), $plan->id, $idea->id, label: 'then'));

file_put_contents('plot.canvas', JsonCanvas::encode($canvas));
```

## Requirements

PHP 8.5 or later, with the sodium extension, bundled with PHP.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
