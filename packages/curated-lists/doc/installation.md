# Installation

```sh
composer require phil/curated-lists
```

The package needs PHP 8.5 or later with `ext-mbstring` and `ext-uri`, and installs `psr/clock`,
`psr/event-dispatcher` and `symfony/uid`.

## Building the service

`CuratedLists` takes a store, a PSR-20 clock and, optionally, a PSR-14 event dispatcher and a contribution policy:

```php
use Phil\CuratedLists\CuratedLists;
use Symfony\Component\Clock\NativeClock;

$lists = new CuratedLists(
    $store,                 // an implementation of Contract\CuratedListsStoreInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives ListCreated, EntryAdded and the others
    $policy,                // optional: a Contract\ContributionPolicyInterface; only curators add without it
);
```

- **The store** keeps the lists and their entries. `InMemoryCuratedListsStore` serves tests and scripts;
  `Dbal\DbalCuratedListsStore` keeps them in a database through Doctrine DBAL, with `doctrine/dbal` installed, as
  [Storage](storage.md) describes; another store implements `Contract\CuratedListsStoreInterface`, as
  [Extension points](extension-points.md) describes.
- **The clock** gives the moments a list and an entry are made and changed: a frozen one in tests.
- **The dispatcher** receives an event after each list made, changed or deleted, each collaborator added or taken off,
  and each entry added, changed, moved or removed, with identifiers only.
- **The policy** says whether a member who does not curate an open list may add to it; see
  [Integrating a feature](integrating.md#an-open-list-and-its-policy).

The exports take the application's presenter of items:

```php
use Phil\CuratedLists\Export\MarkdownExport;
use Phil\CuratedLists\Export\OpmlExport;

$markdown = new MarkdownExport($presenter);   // a Contract\ItemPresenterInterface
$opml = new OpmlExport($presenter);
```

The service and the exports hold no state between calls: one instance serves every request of a worker.
