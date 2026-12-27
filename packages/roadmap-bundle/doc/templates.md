# Templates

The bundle ships three Twig templates and their English and French messages, in the `phil_roadmap` domain. It has no
route and no controller: the application renders the templates from its own controllers, which read `RoadmapPages` and
`Links`, and puts its own forms, with their CSRF tokens, in the blocks the templates leave empty. TwigBundle finds the
templates under `@PhilRoadmap`.

## The roadmap of a board

```php
return $this->render('@PhilRoadmap/roadmap.html.twig', [
    'board' => 'Product roadmap',
    'columns' => $pages->columns('product'),
    'item_urls' => $itemUrls, // item id => address of its page
    'changelog_url' => $this->generateUrl('roadmap_shipped'),
]);
```

| Variable | What it holds |
|---|---|
| `board` | The title of the board. Required. |
| `columns` | The three columns from `RoadmapPages::columns()`. Required. |
| `item_urls` | The address of each item's page, by id; the title shows unlinked for an item left out. |
| `changelog_url` | The address of the items shipped; no link when absent. |
| `layout` | A layout defining the `head`, `title` and `content` blocks; `@PhilRoadmap/layout.html.twig` by default. |

Each column, "now", "next" and "later", lists its items, the most supported first, with their count. The
`roadmap_actions` block, above the columns, is where the application puts its form to plan an item.

## An item's page

```php
$item = $pages->get($id);

return $this->render('@PhilRoadmap/item.html.twig', [
    'item' => $item,
    'ideas' => $links->ideasOf($item->id()),
    'idea_urls' => $ideaUrls, // idea id => address of its page
    'board_url' => $this->generateUrl('roadmap'),
]);
```

| Variable | What it holds |
|---|---|
| `item` | The `RoadmapItem`. Required. |
| `ideas` | The ideas linked to it, from `Links::ideasOf()`; none by default. |
| `idea_urls` | The address of each idea's page, by id; the title shows unlinked for an idea left out. |
| `board_url` | The address of the roadmap, for the way back; none by default. |
| `layout` | As on the roadmap. |

The page shows the column of an open item, or its state once closed, its count and the date of its last change; a
shipped item names its release, with a link to its notes when they have an address, and a dropped one gives its
reason. The summary shows as plain text, its lines kept, until the application overrides the `item_summary` block with
its own Markdown rendering. Its forms go in `item_actions`: edit, move, link an idea, ship, drop, reopen. The ideas
behind the item follow, each with its count.

## The items shipped or dropped

```php
return $this->render('@PhilRoadmap/changelog.html.twig', [
    'board' => 'Product',
    'items' => $pages->shipped('product', 21, $offset),
    'next_url' => $nextUrl,
]);
```

| Variable | What it holds |
|---|---|
| `board` | The title of the board. Required. |
| `items` | The items from `RoadmapPages::shipped()` or `RoadmapPages::dropped()`. Required. |
| `dropped` | Whether the items are those dropped, for the title; `false` by default. |
| `item_urls` | As on the roadmap. |
| `board_url` | The address of the roadmap, for the way back; none by default. |
| `previous_url`, `next_url` | The addresses of the previous and next pages; a link for each one not null. |
| `layout` | As on the roadmap. |

Each item shows its state, its release — linked to its notes when they have an address —, the date it was closed and,
for a dropped item, its reason.

## Changing the pages

Override a template in `templates/bundles/PhilRoadmapBundle/`, or extend it and fill its blocks. Pass `layout` to put
the page in the application's.

## The stylesheet

The bundle's layout has no inline style, so a strict content security policy holds. It loads
`bundles/philroadmap/roadmap.css`, which `bin/console assets:install` publishes and AssetMapper serves too, and follows
the light or dark theme of the reader. A layout of the application may load the same sheet: its rules apply inside an
element of the class `phil-roadmap`.
