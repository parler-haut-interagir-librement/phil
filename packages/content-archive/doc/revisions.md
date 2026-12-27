# Revisions

The application keeps the revisions of its contents; the library reads them. A `RevisionHistory` holds them, the oldest
first, with the one that is current. Two revisions are the same text when no editorial field differs: the bookkeeping
fields of the [model](archives.md#models), such as a view counter, never count.

```php
use Phil\ContentArchive\Revision\RevisionHistory;
use Phil\ContentArchive\Revision\Revisions;
use Phil\ContentTransfer\ItemRef;

$revisions = new Revisions($models);
$history = new RevisionHistory(new ItemRef('page', '42'), $saved, currentId: 'r7');
```

## A lighter history

`groups()` gathers the saves that follow each other without an editorial change. A text brought back stays visible: the
sequence A, B, A makes three groups, and `returnsTo` of the last one is the last revision of the first.

`matchingCurrent()` gives the older revisions whose text is the current one again. It compares the title and the body, or
the fields you name; each match says which fields it covers, and lists the others that differ all the same, such as an
image.

## A review link on one revision

```php
use Phil\ContentArchive\Revision\RevisionRef;
use Phil\ShareLinks\SharedResource;

$ref = new RevisionRef(new ItemRef('page', '42'), 'r5');
$resource = new SharedResource(RevisionRef::RESOURCE_TYPE, $ref->resourceId());

// When the link is opened.
$review = $revisions->review($history, RevisionRef::fromResourceId($resource->id));
```

`Review` holds the revision the link points to, never a later one in its place, the revisions saved since, and what they
change: `isOutdated()` tells the reviewer that the text moved. Keep `resourceId()` with each comment, so that it stays on
the text its author had in front of them. `review()` gives `null` when the revision was purged.

## Purging drafts

```php
use Phil\ContentArchive\Revision\RevisionPurge;

$purge = new RevisionPurge($store, $revisions);
$plan = $purge->preview(new ItemRef('page', '42'), drafts: 20);

$plan->kept();    // each revision that stays, and why
$plan->removed(); // each revision that goes, and why
$purge->apply($plan);
```

| Reason | |
|---|---|
| `Current`, `Published`, `Labelled` | Kept: the landmarks of the content. |
| `Autosave` | Kept: a save of the editor on its own is not a draft, and has its own purge. |
| `Recent` | Kept: among the latest drafts asked for. |
| `Repeated` | Removed: the revision kept beside it holds the same text. |
| `OverQuota` | Removed: enough later drafts are kept. |

Only a text takes a place among the drafts kept: a hundred saves that move a counter take one, and the texts before them
stay. `apply()` throws `StalePurge`, and removes nothing, when the history changed since the preview.
