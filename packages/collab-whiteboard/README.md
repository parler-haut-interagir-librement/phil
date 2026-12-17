# phil/collab-whiteboard

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/collab-whiteboard/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/collab-whiteboard)

**Draw, write and link cards on a board shared in real time: JSON Canvas files, Mercure, laser pointer, exports.**

phil/collab-whiteboard is a plain PHP library.

A board holds the cards and connections of a JSON Canvas — text, links, files, groups and the edges between them — and
the ink drawn over them: freehand lines, lines, arrows, rectangles and ellipses. Participants send operations; the
server applies them in the order it receives them, checks the board against its limits, saves it under a version
that each operation raises by one, and tells the other participants through a Mercure hub. A laser pointer and the
presenter's view travel the same way without being stored.

A board is saved and exchanged as a `.canvas` file: Obsidian and the other readers of JSON Canvas open its cards and
edges, and a canvas they wrote opens as a board. Its SVG export and the PNG image a browser draws of it carry the
board itself, so that the image imported back gives the board as it was.

## Status

| Part | State |
|---|---|
| `Scene`: the cards and edges of a JSON Canvas, and strokes of ink in their own field of the canvas | Implemented |
| `WhiteboardFile`: reading and writing a board as a `.canvas` file | Implemented |
| Nine operations, read from JSON within the limits: draw, place, update a card, connect, update an edge, move, erase, restack, clear | Implemented |
| `Limits`: elements, points, text, coordinates, pen width and bytes, checked on every file and after every operation | Implemented |
| `Collaboration`: roles, versions saved under optimistic concurrency, laser pointer, presenter's view followed once or continuously | Implemented |
| `MercureWhiteboardUpdates`: private updates on one topic per board | Implemented |
| `SvgExport`: an SVG image of the board through `phil/svg-sanitizer`, carrying the board for import | Implemented |
| `PngScene`: a board carried in a PNG image of it, in an iTXt chunk | Implemented |
| A browser client that draws and listens to the hub | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | The board, the operations, the collaboration, the updates, the limits and the exports. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz targets. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/collab-whiteboard symfony/mercure
```

```php
use Phil\CollabWhiteboard\Collaboration\{Collaboration, Participant, Role};
use Phil\CollabWhiteboard\Mercure\MercureWhiteboardUpdates;
use Phil\CollabWhiteboard\Operation\Operations;

$updates = new MercureWhiteboardUpdates($hub);
$collaboration = new Collaboration($store, $updates);

// In the controller that receives what a participant sends:
$change = $collaboration->apply($boardId, new Participant($memberId, Role::Editor), new Operations()->decode($request->getContent()));
```

## Requirements

PHP 8.5 or later, with the dom and libxml extensions. `symfony/mercure` sends the updates through a Mercure hub.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
