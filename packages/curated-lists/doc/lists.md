# Lists

A list is kept by one member, its **owner**, and holds **entries**, each pointing to one item of the application. The
library names members by the stable identifier the application gives them — 1 to 191 bytes of printable UTF-8, never
an email address — and lists and entries by a ULID it makes, 26 characters of uppercase base 32.

## What a list holds

| Field | What it is | Default |
|---|---|---|
| `title` | 1 to 100 characters on one line, trimmed, without a control character | required |
| `description` | Up to 1 000 characters, trimmed, line breaks allowed, no other control character; `\r\n` becomes `\n` | empty |
| `access` | `private`, `closed` or `open` | `private` |
| `ranked` | Whether the order of the entries is a rank, numbered in an export | `false` |

`ListDefinition` holds these, and `CuratedList` adds the identifier, the owner, the collaborators, and the moments the
list was made and last changed. The entries are read apart: a list of 1 000 entries is not loaded to show its title.

## What an entry holds

An `Entry` points to an `ItemRef`: the item's **type**, 1 to 32 characters among lowercase ASCII letters, digits, `_`
and `-`, starting with a letter (`game`, `book`, `blog-post`), and its **identifier** within that type, 1 to 191 bytes
of printable UTF-8. The library never reads the item: the application shows its label, its picture and its page.

Beside the item, an entry keeps its **note**, up to 1 000 characters, trimmed, line breaks allowed, no other control
character, and who wrote it; who added the item; and when it was added and last changed. An item is on a list once at most; one item stands in
as many lists as hold it.

The entries keep the order their curators give them: a new one goes last, and `move()` sets one at a place counted
from 1. On a ranked list, that place is its rank.

## Who sees a list, who fills it

The **curators** of a list are its owner and its collaborators.

| Access | Who sees the list and its entries | Who adds to it |
|---|---|---|
| `private` | Its curators | Its curators |
| `closed` | Anyone with its address, signed in or not | Its curators |
| `open` | Anyone with its address, signed in or not | Its curators, and any member the contribution policy accepts |

- A private list the member does not curate reads as **no list at all**: `get()`, `entries()`, `add()` and the others
  throw `Exception\ListNotFound`, with the same message as for a list that does not exist.
- A member who may see a list but not do what they ask — add to a closed list, change an entry someone else added,
  move an entry of a list they do not curate — gets `Exception\ContributionRefused`, which names no reason.
- A curator adds, annotates, moves and removes any entry. A contributor to an open list annotates and removes only the
  entries they added, and moves none.
- The owner alone changes the list itself (`update()`, `delete()`) and invites collaborators
  (`inviteCollaborator()`). The owner takes a collaborator off; a collaborator takes themselves off. Their entries stay
  on the list.

## Inviting a collaborator

Nobody curates a list without having agreed to it. The owner invites a member with `inviteCollaborator()`, and the member
answers from their own page:

```php
$lists->inviteCollaborator($owner, $listId, $member);

foreach ($lists->invitationsOf($member) as $list) {
    // The title, the description and the owner of the list, which the member reads before they answer.
}

$lists->acceptInvitation($member, $listId);    // the member curates the list from now on
$lists->declineInvitation($member, $listId);   // the invitation is gone
```

- Until they accept, an invited member has no right on the list: a private one still reads as no list, and its entries
  are not theirs to see.
- `CuratedList::$invited` names the members who have not answered, for the owner. Show it to nobody else: they have not
  agreed to be seen there.
- `removeCollaborator()` lets the owner withdraw an invitation, as it takes a collaborator off.
- The owner may invite again a member who declined. The library keeps no trace of the refusal: an application where a
  member may block another asks its own rule before `inviteCollaborator()`.

## Bounds

| Bound | Value | Refused with |
|---|---|---|
| Lists per member | `CuratedLists::MAX_LISTS`, 200 | `Exception\ListLimitReached` |
| Entries per list | `CuratedLists::MAX_ENTRIES`, 1 000 | `Exception\ListLimitReached` |
| Collaborators per list, the members invited counted with them | `CuratedLists::MAX_COLLABORATORS`, 20 | `Exception\ListLimitReached` |

The note, the item and the rights are checked before the store is written. The store counts and writes as one step:
two requests adding at the same moment never pass a bound, nor put an item twice on a list, the second waiting for the
first, as [Storage](storage.md) describes.

## The format of a form or an API

`ListDefinition::fromArray()` reads a list as a form, an API request or an import gives it, and `toArray()` gives it
back in the same shape:

```json
{
    "title": "Best games of 2026",
    "description": "Our picks.\nPlayed at least twice.",
    "access": "closed",
    "ranked": true
}
```

Only `title` is required. An unknown key, a value of the wrong type — `"ranked": 1`, `"access": "public"` —, a title
or a description out of its bounds is refused with `Exception\InvalidCuratedList`, never read loosely.
