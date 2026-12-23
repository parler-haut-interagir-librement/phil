# Using the roadmap

The services are `Roadmap` (what editors do with items), `Links` (the ideas behind each item), `RoadmapPages` (what
the public reads) and `RoadmapMaintenance` (the upkeep). A member is a stable identifier, never an email address; a
board is the key phil/ideas-bundle gives the ideas of a product.

## Items and columns

```php
use Phil\RoadmapBundle\Domain\Enum\Horizon;

$item = $roadmap->plan('member-1', 'product', 'Dark mode', 'A dark theme for the editor.', Horizon::Next);
$roadmap->revise('member-1', $item->id(), 'Dark and light modes', null);
$roadmap->move('member-1', $item->id(), Horizon::Now);
```

An item has a title of 3 to 150 characters and an optional summary of up to 5,000. It is planned in the column
`later` unless another is given, and moves between `now`, `next` and `later` while it is open; moving it to the column
it is in is refused. A roadmap promises an order, never a date.

## Links to ideas

```php
$links->link('member-1', $item->id(), $idea->id());
$links->unlink('member-1', $item->id(), $idea->id());

$ideas = $links->ideasOf($item->id());
$item = $links->itemOf($idea->id());
$byIdea = $links->itemsOf($ideaIds);
```

An editor links to an open item the ideas of the same board, at most 50; a merged idea is refused, and the idea it was
merged into is linked instead. An idea belongs to one item: linking it to another is refused until it is unlinked, and
the database keeps that when two editors link it at once. Linking an idea again to its item changes nothing.

The count of an item is the sum of the supports of its ideas, read again from phil/ideas-bundle after each link. With
`listen_to_ideas`, a support given or withdrawn counts the item again; a merged duplicate hands its item to the idea it
was merged into, unless that idea belongs to another item; a deleted idea leaves its item. `Links::recount()` reads
one item again, `RoadmapMaintenance::recount()` the open items of a board.

`itemsOf()` reads, for up to 200 ideas, the item each belongs to, so that a list of ideas shows where each stands.

## Shipping, dropping, reopening

```php
$roadmap->ship('member-1', $item->id(), '2.4', 'https://example.com/releases/2.4');
$roadmap->drop('member-1', $item->id(), 'The editor is being replaced.');
$roadmap->reopen('member-1', $item->id(), Horizon::Next);
$roadmap->delete('member-1', $item->id());
```

An open item ships in a release, named in up to 64 characters, with the address of its notes when there is one: an
HTTPS address naming a host, without credentials, kept in its canonical form by phil/url. A dropped item says why,
in up to 5,000 characters. A shipped or dropped item keeps its links and the column it left, which a reopening without
a column gives back; reopening clears its release or its reason. A deleted item takes its links with it; the ideas
stay, with their statuses.

## Reading the roadmap

```php
$columns = $pages->columns('product');          // ['now' => [...], 'next' => [...], 'later' => [...]]
$next = $pages->column('product', Horizon::Next, 20, 0);
$changelog = $pages->shipped('product');
$dropped = $pages->dropped('product');
$canEdit = $pages->edits('member-1', 'product');
```

A column lists the most supported first, then the oldest; the shipped and dropped items list the latest closed first.
A listing returns 1 to 200 items.

## The statuses of the ideas

With `sync_idea_statuses: true`, each change gives the linked ideas the status of their item through the `Statuses`
service of phil/ideas-bundle: an item in "now" puts them in progress, one in "next" or "later" plans them, a shipped
item makes them done. A dropped item leaves them as they are, and only the ideas still considered change: a done,
declined or merged idea is never brought back. The editor must moderate the ideas of the board; this is checked before
anything is written, so that a refused change leaves the roadmap as it was.

## Events

Each change dispatches an event of `Phil\RoadmapBundle\Domain\Event`, carrying identifiers only, when an event
dispatcher is registered:

| Event | When |
|---|---|
| `ItemPlanned` | An item was put on a roadmap, in a column. |
| `ItemRevised` | Its title or its summary changed. |
| `ItemMoved` | An open item changed columns. |
| `ItemShipped` | An item shipped; its linked ideas are named, to tell their supporters. |
| `ItemDropped` | An item was dropped; its linked ideas are named. |
| `ItemReopened` | A shipped or dropped item came back to a column. |
| `ItemDeleted` | An item was deleted with its links. |
| `IdeaLinked` | An idea was linked to an item. |
| `IdeaUnlinked` | An idea left an item: unlinked, merged into another, or deleted. |

## Erasure

`RoadmapMaintenance::forget($member)` gives the items an erased member created and the links they made to the
stand-in, `deleted-member` unless `stand_in` names another, and returns how many changed. With phil/privacy-bundle
installed, `RoadmapPrivacy` does it in each erasure request, under the module `roadmap`; without it, the application
calls `forget()` when it erases an account.
