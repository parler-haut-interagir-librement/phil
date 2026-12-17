# phil/mind-map

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/mind-map/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/mind-map)

**Mind maps as trees of topics with ids to lease: OPML, Markdown, Freeplane and UJO outlines, and JSON Canvas.**

phil/mind-map is a plain PHP library.

A mind map here is an outline: a root topic, the topics under it, and theirs, each one line of plain text with an
id. The library keeps that tree in immutable objects, always valid, and changes it one topic at a time, so that
writers who lease topics one by one, with `phil/edit-lock-bundle`, never touch a topic another holds. It stores the
map in a JSON of its own, the one format that keeps every id and fold, and reads and writes the outlines other tools
exchange: OPML, the Markdown outlines of Markmap, the `.mm` files of Freeplane and FreeMind, and a UJO list.

A map is shown two ways. As HTML, it is a nested list whose parents fold in `<details>`: it reads as a list by
keyboard and by screen reader, with no script. As a picture, it is laid out as a JSON Canvas, through
`phil/json-canvas`, for Obsidian and the PHIL whiteboards. The free canvas without a tree is
`phil/collab-whiteboard`'s; the proprietary format of XMind is not read.

## Status

| Part | State |
|---|---|
| `MindMap` and `Topic`: a valid tree, ids unique, at most 64 levels and 10,000 topics | Implemented |
| Changes by id: adding, renaming, folding, moving and removing topics; the ids a writer leases | Implemented |
| `MindMapJson`: the stored form, strict, every id and fold kept | Implemented |
| `Opml`, `MarkdownOutline`, `Freeplane`, `UjoOutline`: outlines read and written, folds where the format has them | Implemented |
| `CanvasExport`: the map laid out as a JSON Canvas | Implemented |
| `OutlineHtml`: the map as an accessible nested list | Implemented |
| Reading a JSON Canvas back into a map | Not planned for 1.0 |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | The map and its changes, leasing topics, storing, the outline formats, the canvas and the HTML list. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/mind-map
```

```php
use Phil\MindMap\Format\{MarkdownOutline, MindMapJson};
use Phil\MindMap\Html\OutlineHtml;
use Phil\MindMap\Topic;

$map = MarkdownOutline::decode(file_get_contents('plot.md'));
$map = $map->withTopic($map->root->id, new Topic($map->freshId(), 'The heist fails'));

file_put_contents('plot.json', MindMapJson::encode($map));
echo OutlineHtml::render($map, 'The plot');
```

## Requirements

PHP 8.5 or later, with the dom, libxml, mbstring and sodium extensions.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
