# Lists

A list is kept by one member, its **owner**, and holds other members. The library names members by the stable
identifier the application gives them — 1 to 191 bytes of printable UTF-8, never an email address — and lists by a ULID
it makes, 26 characters of uppercase base 32.

## What a list holds

| Field | What it is | Default |
|---|---|---|
| `title` | 1 to 100 characters on one line, trimmed, without a control character | required |
| `description` | Up to 500 characters, trimmed, line breaks allowed, no other control character; `\r\n` becomes `\n` | empty |
| `visibility` | `private` or `shared` | `private` |
| `exclusive` | Whether the members' posts leave the owner's home feed, to be read in the list instead | `false` |
| `replies_policy` | Which replies the list's feed shows: `followed` (to anyone the owner follows), `list` (to members of the list), `none` | `list` |

`ListDefinition` holds these, and `UserList` adds the identifier, the owner, and the moments the list was made and last
changed. The members are read apart: a list of 5 000 members is not loaded to show its title.

`exclusive` and `replies_policy` are the owner's choices; the feature composing the feeds reads them. The library
gathers the members of exclusive lists for it, and leaves the feeds to it.

## Who sees a list

- A **private** list is seen by its owner alone: `get()` and `members()` throw `Exception\ListNotFound` for anyone
  else, signed in or not, with the same message as for a list that does not exist. Its existence is never told.
- A **shared** list is seen by anyone who has its address, signed in or not (a `null` viewer), and
  `sharedListsOf()` gives the shared lists of a member for their profile.

Nobody but the owner changes a list, shared or not: `update()`, `delete()`, `add()`, `addMany()`, `remove()` and
`recipientsOf()` read someone else's list as no list at all.

## Who is put on a list

- A member puts other members on their lists, never themselves.
- A member is on a list once at most; putting them again changes nothing and dispatches nothing.
- The **membership policy** of the application is asked for each member not on the list yet, before anything is
  written: one refusal refuses the whole call, with `Exception\MemberRefused`, which names no reason.
- The member put on a list is **never told**. `Event\MemberAdded` is for the application's own bookkeeping — a cached
  feed to clear, a count to update —, never for a notification.

## Bounds

| Bound | Value | Refused with |
|---|---|---|
| Lists per member | `UserLists::MAX_LISTS`, 100 | `Exception\ListLimitReached` |
| Members per list | `UserLists::MAX_MEMBERS`, 5 000 | `Exception\ListLimitReached` |
| Members per call | `UserLists::MAX_BATCH`, 100 | `Exception\ListLimitReached` |

`addMany()` is all or none: every identifier is checked, the owner refused, the policy asked and the limit counted
before the store is written. Only the members not on the list yet count toward the limit. The store counts and writes
as one step: two requests adding at the same moment never pass a bound, the second waiting for the first, as
[Storage](storage.md) describes.

## The format of a form or an API

`ListDefinition::fromArray()` reads a list as a form, an API request or an import gives it, and `toArray()` gives it
back in the same shape:

```json
{
    "title": "Friday table",
    "description": "Our players.\nBring dice.",
    "visibility": "shared",
    "exclusive": false,
    "replies_policy": "list"
}
```

Only `title` is required. An unknown key, a value of the wrong type — `"exclusive": 1`, `"visibility": "public"` —, a
title or a description out of its bounds is refused with `Exception\InvalidUserList`, never read loosely.
