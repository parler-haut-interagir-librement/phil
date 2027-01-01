# Using the ideas

Each part of the idea box has its own service, public in the container. The services take member identifiers —
stable strings of up to 191 bytes, without a final space, never an email address the member may change — and check them.
Ideas, updates and consultations are named by ULIDs the bundle draws.

| Service | What it does |
|---|---|
| `Ideas` | Submits, revises and deletes ideas; gets an idea, shows the idea a merged one points to |
| `Supports` | Supports an idea and withdraws the support; which ideas a member supports; the supports left |
| `Statuses` | Changes the status of an idea, responds to it; its history; the ideas awaiting a response |
| `Merges` | Merges a duplicate into the idea it repeats |
| `IdeaPages` | Lists the ideas of a board, its roadmap |
| `Consultations` | Opens and closes consultations, closes those fallen due |
| `IdeasMaintenance` | Refreshes the Hot keys, forgets an erased member |

Every refusal is an exception implementing `Domain\Exception\IdeasExceptionInterface`, with a message meant for the
member:

| Exception | When |
|---|---|
| `InvalidIdea` | A value out of shape: a title too short, an empty text, a decline without reason, a page too large |
| `IdeaNotFound`, `ConsultationNotFound` | No such idea or consultation |
| `ActionNotAllowed` | The policy refuses, the member is neither the author nor a moderator, the idea was merged, or an open consultation holds it |
| `SupportRefused` | The idea is the member's own or no longer considered, or the member's budget on the board is spent |

## Ideas

```php
$idea = $ideas->submit('member-9', 'product', 'A dark theme for the editor', 'Easier on the eyes at night.');
$ideas->revise('member-9', $idea->id(), 'A dark theme for the whole app', 'And the settings too.');
$ideas->delete('member-9', $idea->id());
```

A title is 10 to 150 characters on one line, a text 1 to 20,000 characters, line breaks allowed, in the format the
application renders. An idea starts open, without supports: its author does not support it, so that the count stays a
signal of the others. The author revises and deletes it while it is open; a moderator at any time. An idea that
duplicates were merged into is not deleted, nor an idea an open consultation offers.

`get()` returns the idea itself; `show()` the idea to show at its address — the idea it was merged into, when it was.

## Supports and budgets

```php
$supports->support('member-4', $idea->id());       // returns the idea with its count
$supports->withdraw('member-4', $idea->id());
$supports->supportedAmong('member-4', $ids);       // which of these ideas, in one query, 200 at most
$supports->remaining('member-4', 'product');       // null when the board sets no budget
```

A support is never against, one per member and idea — supporting twice changes nothing — and never for one's own
idea. A done, declined or merged idea takes no more supports. The count is read again from the store after each
change, one change of an idea at a time. Call the service outside a transaction of your own: the count and the budget
need to see what the other requests wrote. The key of the member and the idea holds even when two requests support at
once, a double click say: the store adds the support once, and the second request changes nothing.

A board with a budget lets a member have so many supports **active** at once. A support is active while its idea is
considered — open, under review, planned or in progress. When an idea is done or declined, it keeps its count but its
supports stop counting against the budgets, in one update; if it is reconsidered later, they count again, even when the
member has spent their budget meanwhile: the budget refuses new supports, never takes old ones away.

The budget is counted again once the support is added. Of two requests of the same member that spend their last
support at once, on two ideas, each sees the other's support and takes its own back: both are refused, the member is
never past the budget, and supports again.

## Statuses and responses

```php
$statuses->change('member-1', $idea->id(), IdeaStatus::UnderReview);
$statuses->change('member-1', $idea->id(), IdeaStatus::Declined, 'Out of scope for this product.');
$statuses->respond('member-1', $idea->id(), 'We are measuring how many people would use it.');
$statuses->history($idea->id());                   // the oldest first
```

Only a moderator changes a status or responds. The statuses are `open`, `under_review`, `planned`, `in_progress`,
`done`, `declined` and `merged`; `merged` comes only from a merge, a merged idea keeps it, and the same status twice is
refused. A declined idea always says why. The reason given with a status becomes the idea's **official response**,
which `respond()` also sets without changing the status; each response replaces the previous one, and the history keeps
them all, with who gave them.

## The response threshold

When a board has a response threshold, the first support that brings an idea to it marks the instant and dispatches
`ResponseThresholdReached`, once: an idea that falls below and rises again is not flagged twice. Until a response comes,
the idea is listed by `Statuses::awaitingResponse('product')`, the earliest flagged first.

## Merges

```php
$merges->merge('member-1', $duplicateId, $intoId);
```

A moderator merges a duplicate into an idea of the same board. The supports of the duplicate move once per member: a
member who supported both keeps one support, and the author of the idea gains no support of their own. The moved
supports are active only while that idea is considered. The ideas already merged into the duplicate point to the idea
too, so that a merged idea always sits one step from the idea to show. An idea already merged, or offered by an open
consultation, is not merged. `IdeaMerged` names both ideas: an application that keeps followers moves them on it.

## Lists and roadmap

```php
$pages->list('product', IdeaSort::Hot);                                 // 50 by default, 200 at most
$pages->list('product', IdeaSort::Top, [IdeaStatus::Open], limit: 20, offset: 20);
$pages->roadmap('product');                                             // planned and in progress, most supported first
```

| Sort | Order |
|---|---|
| `Hot` | The Hot key of phil/ranking: supports weighed down by the age of the idea |
| `Top` | The most supports first |
| `New` | The newest first |
| `Active` | The latest activity first: a support, a status, a response, a merge |

Ties go to the newest. Merged ideas are never listed. The Hot key is stored with the idea and refreshed by the
maintenance while it decays, so that a board sorts in SQL on an index.

## Consultations

With `consultations.enabled`, a moderator asks the community to choose among ideas:

```php
$consultation = $consultations->open('member-1', 'product', 'Which should come first?', [$a, $b, $c],
    ConsultationBallot::Ranked, closesAt: new DateTimeImmutable('+14 days'));

// …members vote through phil/poll-bundle, on the poll $consultation->pollId()

$closed = $consultations->close('member-1', $consultation->id());
$closed->result()?->winners();
```

A consultation offers 2 to 20 considered ideas of one board, through a single, multiple or ranked ballot. With
phil/poll-bundle, the poll is named, its results are shown once it is over, its subject is
`phil_ideas.consultation:<id>`, and it is created and closed in the name of the member who opened the consultation —
the default policy of phil/poll-bundle lets only its creator manage a poll; the ideas bundle checks itself that whoever
closes moderates the board.

The result is kept **once**, by a conditional update the database lets through once: of two closings at the same
moment, one keeps the result and dispatches `ConsultationClosed`, the other reads the kept result. A consultation with a
closing instant is closed by `closeDue()`, which the maintenance command runs, with no member named as its closer.
While a consultation is open, its ideas are neither merged nor deleted.

## Events

Every change dispatches a PSR-14 event carrying identifiers only, after the change is saved:

| Event | When |
|---|---|
| `IdeaSubmitted` | An idea was submitted |
| `IdeaRevised` | Its title or text changed |
| `IdeaDeleted` | It was deleted |
| `IdeaSupported`, `SupportWithdrawn` | A member supported it, or withdrew the support |
| `IdeaStatusChanged` | Its status changed, with the status before and after |
| `IdeaResponded` | It received an official response, alone or with a status |
| `ResponseThresholdReached` | Its supports reached the board's threshold, for the first time |
| `IdeaMerged` | A duplicate was merged into it |
| `ConsultationOpened`, `ConsultationClosed` | A consultation opened, or its result was kept |

Without an event dispatcher in the container, the services run the same and dispatch nothing.

## Export and erasure

`IdeasMaintenance::forgetMember('member-9')` removes the member's supports, 500 at a time, and reads the counts of
their ideas again; their ideas, the updates and responses they wrote and the consultations they opened or closed go to
the stand-in, `deleted-member` by default. It returns how many values changed hands.

`IdeasMaintenance::export('member-9')` gives the ideas the member wrote, the ideas they support, and the changes of
status and responses they wrote as a moderator, each with the identifier of its idea. It also gives the consultations
they opened or closed, with the question.

With phil/privacy-bundle installed, `IdeasPrivacy` does both for the module `ideas` of an access or erasure request, the
data subject being the member, and reports the supports deleted and the authors handed to the stand-in. A subject
that cannot be a member, such as an email address, has nothing here.
