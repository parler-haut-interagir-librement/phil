# Usage

## The map

A `MindMap` holds one root `Topic`. A topic has an id, one line of plain text, its children in their order, and
whether it is folded: a folded topic shows only its own line until it is unfolded, its children staying in the map.

```php
use Phil\MindMap\{MindMap, Topic};

$map = new MindMap(new Topic('plot', 'The plot', [
    new Topic('act1', 'Act 1', [new Topic('heist', 'The heist')], folded: true),
    new Topic('act2', 'Act 2'),
]));

$map->topic('heist');          // the topic, or null
$map->parentOf('heist');       // act1; null for the root
$map->depthOf('heist');        // 2
$map->topics();                // every topic, the root first, then each subtree in turn
```

Every map is valid; its constructor refuses, with `InvalidMindMap` naming the place (`root.children[1].id`):

- an id that is not 1 to 64 letters, digits, `_` or `-` — the ids of UJO blocks and Freeplane nodes alike;
- an id taken twice;
- a text that is empty, longer than 1,000 characters, or not in the form `Topic::normalizeText()` gives: one line,
  its spaces single, none at either end, no control character;
- a map deeper than 64 levels or larger than 10,000 topics.

Pass what a writer typed through `Topic::normalizeText()` before making a topic of it.

## Changing the map

A change returns a new map and names the topics it touches by id; `UnknownTopic` says an id is not, or no longer, in
the map.

```php
$map = $map->withTopic('act1', new Topic($map->freshId(), 'A twist'), position: 0);
$map = $map->withText('heist', 'The robbery');
$map = $map->withFolded('act1', false);
$map = $map->moving('heist', 'act2');           // with the topics under it, last among act2's children
$map = $map->withoutTopic('act1');              // with the topics under it
```

`freshId()` draws 16 hex digits no topic has, as JSON Canvas names its nodes. A topic never moves under itself, and
the root is never removed.

## Several writers

The library keeps no lease: `phil/edit-lock-bundle` does, one per part of a resource. Name the map the resource and
each topic a part, and change a topic only while holding its lease:

```php
use Phil\EditLockBundle\Domain\ValueObject\LeaseKey;

$key = LeaseKey::of('mind-map:'.$mapId, $topicId);
$editLocks->whileHolding($key, $holder, function () use ($maps, $mapId, $topicId, $text): void {
    $map = $maps->load($mapId);
    $maps->save($mapId, $map->withText($topicId, $text));
});
```

Adding a topic touches its parent; moving or removing one touches every topic under it, which `idsUnder()` lists, and
the parents it leaves and joins. Load the map inside the lease, as above, so that a change made by another writer in
the meantime is not lost.

## Storing a map

`MindMapJson` is the stored form, the only one that keeps every id and fold:

```json
{"mind-map":1,"root":{"id":"plot","text":"The plot","children":[{"id":"act1","text":"Act 1","folded":true}]}}
```

`folded` is written only when true, `children` only when there are some. `encode()` writes compact JSON, or indented
with `pretty: true`; `toArray()` and `fromArray()` give the same form as an array, for a JSON column. The reading is
strict: a field the format does not define, a version other than 1 or a value of the wrong type is refused, with its
path. A file larger than 8 MiB is refused unread, by every reader.

## Outlines

Four formats carry a map as an outline. Each reader returns a valid map or throws `InvalidMindMap`; each takes an
optional `Random\Randomizer`, which draws the ids the format does not give, so that a test seeds it.

| Format | Class | Ids | Folds |
|---|---|---|---|
| OPML 2.0 | `Opml` | Fresh | The head's `expansionState` |
| Markdown outline, as Markmap reads it | `MarkdownOutline` | Fresh | `<!-- markmap: fold -->` at the end of a line |
| Freeplane and FreeMind `.mm` | `Freeplane` | Kept when valid and free | `FOLDED="true"` |
| UJO list block | `UjoOutline` | Fresh | None |

An outline's one top item is the root. Several top items need a title, which becomes the root above them: the head's
title in OPML, a header block before the list in UJO; a Markdown outline gives its root as its first heading.

**OPML.** `Opml::encode()` writes the root as the body's one top outline, its text also the head's title, and the
folds as the `expansionState`: the lines of the outline as shown, counted from 0, that are expanded. Reading, a topic
it does not expand is folded; a file without one has nothing folded. Only `<outline text>` is read.

**Markdown.** `MarkdownOutline::encode()` writes the root as a heading of level 1 and the topics under it as a list
indented by two spaces a level. Reading, each heading and list item is the child of the nearest line above it of a
lower rank: a heading of a lower level, or an item indented less, every heading above every item; tabs indent to the
next stop of four. An indented line under an item continues its text; any other line is refused, with its number.
Topics are plain text: `escape()` writes the characters Markdown would read as markup with a backslash, the reading
undoes them and decodes entities, and a mark written in a file, such as `**`, stays in the text as written.

**Freeplane.** `Freeplane::encode()` writes `<map version="freeplane 1.9.13">`, which Freeplane opens without a
warning, and each topic as a `<node>` with its `TEXT`, its `ID` and `FOLDED`. Reading, a node's text is its `TEXT`,
else the plain text of its rich `NODE` content, else its `LOCALIZED_TEXT`; an id invalid or already taken is replaced.
Icons, styles, notes, attributes, links and clouds are not read.

**UJO.** `UjoOutline::toDocument()` gives a `Phil\Ujo\Document` of one list block nesting the topics, the root its one
top item and its id the block's. `fromDocument()` reads the first list block of a document, its inline markup as plain
text; pass it a document `phil/ujo` has decoded, so that its blocks are checked.

The XML readers refuse a document type declaration: no entity is declared, so none expands and no external file is
fetched.

## Laying out a canvas

`CanvasExport::toCanvas()` lays the map out as a `Phil\JsonCanvas\Canvas`, which `JsonCanvas::encode()` writes as a
`.canvas` file:

```php
use Phil\JsonCanvas\JsonCanvas;
use Phil\MindMap\Format\CanvasExport;

file_put_contents('plot.canvas', JsonCanvas::encode(CanvasExport::toCanvas($map)));
```

The root is on the left and each level a column to its right; each topic is a text node 260 pixels wide, as tall as
its text, centred on the band its children take; a line without an arrow joins it to its parent, from its right side
to the child's left. A node keeps its topic's id, its text escaped as Markdown; a folded topic's node carries the
extension field `mind-map:folded`.

## Showing a map

`OutlineHtml::render()` writes the map as a nested list: each topic with children in a `<details>`, open unless the
topic is folded, whose `<summary>` folds and unfolds it; each `<li>` carries `data-topic-id`. Keyboards and screen
readers use it with no script. Give the list an accessible name with the second argument when the page gives it
none. An application that draws the map as a picture keeps this list beside it, or behind it, as its text.

`UjoOutline::toDocument()`, rendered by `phil/ujo`, gives the same list without the folds, inside a larger document.
