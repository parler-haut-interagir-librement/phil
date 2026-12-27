# Embargo and expiry

Every date is an instant: give it with its time zone. It is kept in UTC, to the second.

## An embargo

```php
$planner->embargo($actor, $page, new DateTimeImmutable('2027-02-01 06:00', new DateTimeZone('America/Toronto')));
$planner->liftEmbargo($actor, $page);
```

The content is published at the date, by the `publish` transition of `phil/content-bundle`. A content already online is
refused: take it offline first. So is a content with no draft in this language. Lifting an embargo cancels its publication and
does not publish.

`EmbargoGuard` keeps the content from being published before the date, by a schedule, by the administration or by
`ContentManager::publish()`. Move the date with the planner, not with the schedule of the administration: a `publish` brought
forward there is refused, and not tried again.

## An expiry

```php
$planner->expireAt($actor, $page, $at);                    // the action of the kind
$planner->expireAt($actor, $page, $at, 'move', 'archives');
$planner->keep($actor, $page);                             // no expiry any more
```

| Action | Class | At the date |
|---|---|---|
| `mark` | `MarkExpired` | Nothing changes online; the content is shown as expired |
| `unpublish` | `UnpublishContent` | The content is taken offline in this language; its draft stays |
| `move` | `MoveToSection` | The target is written in the field of the section, and published |
| `archive` | `ApplyTransition` | A transition of a workflow of the application is applied |

`mark` is always offered; the application registers the others. A move is refused while the draft holds any other change, since
it would publish unfinished work: the schedule tries again, then gives up.

A date set with an action the application no longer offers hides the content once it has come, and the schedule fails: set the
date again with another action.

A content its expiry took offline cannot be published again until its date is moved or removed.

## The trash

An action never deletes for good. An application with `phil/trash-bundle` and a `TrashHandler` for its contents writes the
strongest one:

```php
namespace App\Content;

use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\Content\ContentRoot;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentExpiry\Contract\ExpiryAction;
use Phil\TrashBundle\Application\Trash;

final readonly class TrashContent implements ExpiryAction
{
    public function __construct(
        private ContentRootRepository $roots,
        private Trash $trash,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return 'trash';
    }

    #[Override]
    public function hides(): bool
    {
        return true;
    }

    #[Override]
    public function apply(Publication $publication, ?string $target): void
    {
        $root = $this->roots->find($publication->reference);

        if ($root instanceof ContentRoot) {
            $this->trash->trash($root);
        }
    }
}
```

It takes every language of the content with it.

## What the public sees

```php
use Phil\ContentExpiry\State\Audience;

$visibility->isVisible($page);                   // for the public, now
$visibility->isVisible($page, Audience::Drafts); // for someone who may read drafts: always
$visibility->preview($page);                     // one second before each date, and at the date
```

The dates hold at the very second, even when the schedule runs late. The library does not stand between a reader and a page:
a controller of the application that wants that second asks `isVisible()` and answers 404. `isVisible()` speaks of the dates
only; whether a content is online stays the matter of `phil/content-bundle`.

## A deleted content

When a planned transition comes for a content deleted since, `ExpiryTransitionHandler` classes it stale, with « Content
deleted » as its reason, and closes the record with `ClosureReason::ContentDeleted`. `ExpiryClosed` is dispatched. The daily run
does the same for every record, before the date comes, and cancels what was planned.

In a batch of transitions, a deleted content undoes the whole batch, and the closure of its record with it: the reason is kept
on the transitions, and the daily run closes the record.
