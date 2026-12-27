# phil/curated-lists

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/curated-lists/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/curated-lists)

**Hand-picked, annotated lists of any content: books for a first campaign, the articles to read before a talk, the
best games of a year; private, closed or open to contributions, ranked or not, exported as Markdown or OPML.**

phil/curated-lists keeps, for each member, up to two hundred **lists** of the application's content. A list has a
title, a description and up to 1 000 **entries**; each entry points to one item — a game, a book, an article, an
event, any type the application names — and carries the **note** its curator wrote beside it. The item is pointed to,
never copied: one item stands in as many lists as hold it, and the lists that hold it show on its page.

A list is **private**, seen by its curators alone; **closed**, seen by anyone and filled by its curators; or **open**,
seen by anyone and filled by any member the application's contribution policy accepts — nobody but its curators until
the application plugs one in. Its **curators** are its owner
and up to twenty collaborators the owner invites. A list may be **ranked**: its order is then a rank, numbered in an
export; any list keeps the order its curators give it.

- The owner changes a list and invites or takes off collaborators; the member invited accepts or declines, and a
  collaborator may leave.
- A curator adds, annotates, moves and removes any entry; a contributor to an open list changes and removes only the
  entries they added.
- A private list the member does not curate reads as no list at all.
- A list exports as a CommonMark document, as an "awesome" list on a forge reads, or as an OPML 2.0 outline, every text
  escaped.

It is a plain PHP library on `psr/clock`, `psr/event-dispatcher` and `symfony/uid`. The lists live in a store behind
one interface: in memory for tests and scripts, or in four tables through Doctrine DBAL, where two requests at once
never pass a bound nor put an item twice on a list. It holds no state between calls and runs in a worker. The pages and
the labels of the items belong to the application or to a bundle.

## Status

| Part | State |
|---|---|
| Lists of a member: title, description, private, closed or open, ranked or not; two hundred per member | Implemented and tested |
| Collaborators: twenty per list, invited by the owner, once they accept, leaving on their own | Implemented and tested |
| Entries pointing to any item, with a note; once per list, 1 000 per list; moved, annotated, removed | Implemented and tested |
| Open lists filled under the application's contribution policy, refused to all but curators without one; contributors keep their own entries | Implemented and tested |
| The lists holding an item, as the viewer may see them | Implemented and tested |
| Markdown and OPML exports, every text escaped, with a fuzz target | Implemented and tested |
| A list read strictly from an array, with a fuzz target | Implemented and tested |
| Events with identifiers only; the export of a member's data; forgetting a member or an item | Implemented and tested |
| In-memory store | Implemented and tested |
| Doctrine DBAL store, its schema, the bounds held under concurrent requests (SQLite, MySQL, PostgreSQL) | Implemented and tested |
| A Symfony bundle: pages, the erasure of an account | [phil/curated-lists-bundle](https://github.com/parler-haut-interagir-librement/curated-lists-bundle) |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the service. |
| [Lists](doc/lists.md) | What a list and an entry hold, who sees and fills a list, its bounds, and the format a form or an API gives. |
| [Integrating a feature](doc/integrating.md) | The page of an item, an open list and its policy, the exports, a member's data and the erasure of content. |
| [Storage](doc/storage.md) | The stores in memory and on Doctrine DBAL, their tables, and the bounds under concurrent requests. |
| [Extension points](doc/extension-points.md) | The ports, events and arguments an application chooses or replaces. |
| [Testing](doc/testing.md) | The package's tests, fuzz targets and benchmark, and how to test code that reads lists. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/curated-lists
```

```php
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Symfony\Component\Clock\NativeClock;

$lists = new CuratedLists(new InMemoryCuratedListsStore(), new NativeClock());

$best = $lists->create('member-7', ListDefinition::fromArray([
    'title' => 'Best games of 2026',
    'access' => 'closed',
    'ranked' => true,
]));
$lists->add('member-7', $best->id, new ItemRef('game', '1817'), 'Long, and worth every hour.');
$lists->add('member-7', $best->id, new ItemRef('game', '2201'));

$lists->entries(null, $best->id);                            // two entries, in their order
$lists->listsContaining(null, new ItemRef('game', '1817'));  // [$best]
```

## Requirements

PHP 8.5 or later with `ext-mbstring` and `ext-uri`; `doctrine/dbal` 4.6 or later for the database store.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
