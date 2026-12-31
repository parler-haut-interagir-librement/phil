# Using the forums

Each part of a forum has its own service, public in the container. The services take member identifiers — stable
strings of up to 191 characters, without a final space, never an email address the member may change — and check them.
Threads and replies are named by ULIDs the bundle draws.

| Service | What it does |
|---|---|
| `Forums` | Creates, renames, moves and deletes forums; sets their tags, slow mode and archiving delay |
| `Threads` | Starts, revises and deletes threads; pins, closes, opens, archives, moves, hides, slows down and times them |
| `Replies` | Posts, revises and deletes replies; hides and shows them |
| `Votes` | Votes for a thread or a reply, and withdraws the vote |
| `Splits` | Merges a thread into another, splits replies off into a new thread |
| `ReadMarks` | Marks threads read, and tells what is new since |
| `ForumPages` | Lists the threads of a forum, pages through a thread, gives the former texts of a post, finds where a reply lives now |
| `ForumMaintenance` | Runs the timers, archives inactive threads, refreshes the Hot keys, forgets an erased member |

Every refusal is an exception implementing `Domain\Exception\ForumExceptionInterface`, with a message meant for the
member:

| Exception | When |
|---|---|
| `InvalidForum` | A value out of shape: an empty title, a link that is not http or https, a tag the forum does not offer, a page too large |
| `ForumNotFound`, `ThreadNotFound`, `PostNotFound` | No such forum, thread or reply — or one the viewer may not see |
| `ActionNotAllowed` | The policy refuses, the member does not moderate, or the member replied to blocks the author |
| `PostingRefused` | The thread is closed or full, a new account reached its limit, or the slow mode asks to wait: `retryAfter` gives the seconds |
| `ModerationRefused` | A move, merge or split the threads involved do not allow |

## Forums

`Forums` is called from the application's administration, which decides who may use it: the service checks the shape
of the tree and nothing about the person acting.

```php
$forums->create('course', 'Course', description: 'Everything about the course.');
$forums->create('course/week-1', 'Week 1', parent: 'course');
$forums->offerTags('course/week-1', ['question', 'resource'], required: true);
$forums->slowDown('course/week-1', 30);       // seconds between two replies of a member in a thread
$forums->archiveAfter('course/week-1', 90);   // days without activity; null for never
$forums->childrenOf('course');                // by title, then key
```

A key is 1 to 191 letters, digits and `._:/-`, starting with a letter or a digit. A forum sits at most eight levels
deep and holds at most 500 forums; moving a forum under one of its own forums is refused. A forum is deleted once it
holds neither threads nor forums.

## Threads

A thread holds a link, a text or both, and up to five tags its forum offers. The title is 3 to 150 characters; a text,
up to 50,000 characters, in the format the application renders — the bundle stores it as given and never renders it.
A link is an absolute http or https address of up to 2,048 bytes, normalised by `phil/url`.

```php
$thread = $threads->start('member-9', 'course/week-1', 'Question on exercise 3', null, 'Why does…', ['question']);
$threads->revise($thread->id(), 'member-9', 'Question on exercise 3 (solved)', null, 'Why does…', ['question']);
$threads->delete($thread->id(), 'member-9');
```

The author or a moderator revises a thread. The author deletes it while it has no reply, a moderator at any time;
deleting removes its replies, votes and read marks.

## Replies

A reply answers the opening of its thread, or another reply of the same thread, which it keeps as its parent. The
application shows the conversation flat, in date order, or nested by parent.

```php
$first = $replies->reply($thread->id(), 'tutor-7', 'Look at the second hint.');
$replies->reply($thread->id(), 'member-9', 'Thanks!', parentId: $first->id());
$replies->revise($first->id(), 'tutor-7', 'Look at the second hint, then the third.');
$replies->delete($first->id(), 'tutor-7');
```

A thread holds at most 10,000 replies. The author revises a reply while the thread takes replies; a moderator at any
time. Deleting a reply removes its votes; the replies that answered it keep its identifier as their parent.

## Former texts

Each revision of a thread or of a reply keeps the text it replaces, with its author and its date. A revision that
changes no text keeps nothing, and two revisions at the same moment lose none.

```php
$formerTexts = $pages->history($replyId, viewer: 'member-9', limit: 50);   // the latest first
$formerTexts[0]->body;         // the text, with title and link for a thread
$formerTexts[0]->author;       // who wrote it: the author, or a moderator
$formerTexts[0]->writtenAt;    // null for the text posted first
$formerTexts[0]->replacedAt;
```

- **Only the author and the moderators read them**; anyone else is refused with `ActionNotAllowed`. Those of a post a
  moderator hid, or of a post in a hidden thread, are for the moderators alone: to its author, the post is not found.
- **A correction leaves nothing**, neither a former text nor the date of an edit, when its author makes it within five
  minutes of posting, no one else has answered and the post was never edited. `correction_seconds` sets the time, `0`
  to keep every revision. A reply of someone else in the thread answers its opening; a reply to a reply answers it. The
  revision of a moderator is always kept.
- They last as long as their post: deleted with it, moved with it by a merge or a split, and erased with the account of
  its author.

`editedAt()` and `editedBy()` of the post say when its text last changed and who changed it.

## Votes

```php
$count = $votes->vote($thread->id(), 'member-3');    // a thread or a reply
$count = $votes->unvote($thread->id(), 'member-3');
```

One vote per member and post, never against, never for one's own post, never in an archived thread, never for a hidden
post. Voting twice is no error and counts once; the count is read again from the votes after each change.

## Pages

```php
use Phil\ForumBundle\Domain\Enum\PostSort;
use Phil\ForumBundle\Domain\Enum\ThreadSort;

$list = $pages->threads('course/week-1', ThreadSort::Hot, viewer: 'member-9', limit: 30, offset: 0);
$page = $pages->page($threadId, viewer: 'member-9', sort: PostSort::Votes, limit: 50);
$page->thread;        // the thread shown, after the merges
$page->posts;         // its replies
$page->redirected;    // true when $threadId was merged into $page->thread
$voted = $pages->votedBy('member-9', $page);   // the posts of the page the member voted for
$threadNow = $pages->locate($replyId);         // the thread a reply lives in after splits and merges
```

| Thread sort | Order |
|---|---|
| `Latest` | The latest reply first, or the latest thread when it has none |
| `New` | The newest thread first |
| `Top` | The most votes first |
| `Hot` | The Hot key of phil/ranking: votes, decayed by age |

The pinned threads come first in each order. Archived threads leave the listings unless `withArchived: true`. Replies
are listed oldest first, newest first, or by votes — the lower bound of Wilson, over the first 1,000 replies. A page
holds 1 to 200 rows.

The viewer is checked against the policy before anything is read. Hidden threads and replies are listed for the
moderators of the forum only; to anyone else, a hidden thread is not found. Without a viewer, nothing hidden is listed.

## Read marks

One mark per member and thread, moved forward as the member reads; never one per post.

```php
$marks->markRead($threadId, 'member-9');                   // read until now
$marks->markRead($threadId, 'member-9', $lastPostSeenAt);  // read until the latest post shown
$unread = $marks->unread('member-9', $list);               // the identifiers of the threads with something new
$count = $marks->unreadCount($threadId, 'member-9');
$firstUnread = $marks->firstUnread($threadId, 'member-9'); // open the thread where the member stopped
```

A mark never moves back, nor past the present.

## Moderation

The policy names the moderators of each forum; those of a forum moderate the forums under it. Moderators skip the
limits of new accounts, the slow mode and the closing of a thread.

```php
use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Enum\Visibility;

$threads->pin($threadId, 'tutor-7');
$threads->close($threadId, 'tutor-7');                    // stays listed and readable
$threads->open($threadId, 'tutor-7');
$threads->archive($threadId, 'tutor-7');                  // no replies nor votes, out of the listings, for good
$threads->move($threadId, 'tutor-7', 'course/week-2');    // a moderator of both forums
$threads->show($threadId, 'tutor-7', Visibility::Hidden);
$replies->show($replyId, 'tutor-7', Visibility::Hidden);
$threads->slowDown($threadId, 'tutor-7', 120);            // apart from the forum's; null to follow it again
$threads->schedule($threadId, 'tutor-7', TimerAction::Open, new DateTimeImmutable('+1 day'));
$threads->clearTimer($threadId, 'tutor-7');
```

A thread carries one timer: `Close`, `Open`, `Archive` or `Unpin`, at most ten years ahead. A closing for a while is a
close now and a timer that opens. A thread moved to another forum keeps the tags that forum offers.

With `moderation: true`, phil/moderation-bundle receives reports on threads and replies under the types
`forum.thread` and `forum.post`. Its decisions apply here: approve and restore show the post, hide hides it, remove
deletes it; dismiss and warn leave it as it is.

## Merges and splits

```php
$into = $splits->merge($duplicateId, $originalId, 'tutor-7');
$new = $splits->split($threadId, [$replyId1, $replyId2], 'Exercise 4, separately', 'tutor-7', toForum: 'course/week-2');
```

A merge moves the replies and votes of a thread into another; its opening becomes a reply there, under the same
identifier, and the merged thread stays as a pointer that `ForumPages::page()` follows, without title, link or text. A
split moves 1 to 100 replies into a new thread opened by the earliest of them, which keeps its identifier; the others
follow, with their votes. Every post keeps its identifier, its votes and the post it answers, so that every address and
every vote still leads to it. A moderator of each forum involved.

## New accounts

A new account starts `threads_per_day` threads and posts `replies_per_day` replies in any 24 hours, and posts no link
unless `links` is true: neither a thread's link nor an address — `http://`, `https://` or `www.` — in a text, revisions
included. Who is new comes from phil/trust-levels — the members whose level does not open `newcomers.privilege` — or
from the application's `NewcomersInterface`.

## Maintenance

`ForumMaintenance` works in bounded batches of 1 to 1,000 threads; the command `phil:forum:maintain` runs its first
four parts, or one with `--timers`, `--archive`, `--keys` or `--merged`.

| Method | What it does |
|---|---|
| `runTimers()` | Applies the timers fallen due, the earliest first |
| `archiveInactive()` | Archives the threads without activity for the days their forum sets, forum after forum |
| `refreshKeys()` | Computes again the Hot keys stored while they still decay, the oldest first |
| `emptyMerged()` | Takes the title, the link and the text out of the threads merged before 0.4, by identifier |
| `forgetMember()` | Forgets an erased member: their votes go with the counts they gave, their read marks go, and their threads and replies pass to `stand_in`, without their former texts |
| `exportMember()` | Gives what a member wrote, hidden posts included, with their former texts: the answer to an access request |

The application calls `forgetMember()` from its own erasure of an account, then deletes or rewrites the texts if its
rules ask for it.

With `privacy: true`, `ForumPrivacy` answers the erasure and access requests of `phil/privacy-bundle` with these two
methods, as the module `forum`. A former text that a moderator wrote is said not to be the member's; the moderator is
not named.

## Events

Each change is dispatched to the PSR-14 event dispatcher of the container, when there is one. The events carry
identifiers only, never a text: a listener reads what it needs from the services.

| Event | Dispatched when |
|---|---|
| `ThreadStarted` | A member started a thread |
| `ReplyPosted` | A member replied, with the post answered |
| `ThreadDeleted`, `PostDeleted` | A thread or a reply was deleted, by a member or by the moderation queue (`by: "moderation"`) |
| `ThreadClosed`, `ThreadOpened`, `ThreadArchived` | A moderator acted, or a timer or inactivity did (`by: null`) |
| `ThreadMoved` | A thread moved to another forum |
| `VisibilityChanged` | A thread or a reply was hidden or shown, by a moderator or by the moderation queue (`by: null`) |
| `ThreadsMerged`, `ThreadSplit` | A moderator merged or split threads |

A notification, a search index or an activity feed listens to them; Messenger messages built from them carry the same
identifiers.
