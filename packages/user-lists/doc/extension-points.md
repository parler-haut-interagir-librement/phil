# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the lists elsewhere | Implement `Contract\UserListsStoreInterface` and pass it to `UserLists`. |
| Decide who may be put on a list | Implement `Contract\MembershipPolicyInterface` and pass it to `UserLists`. |
| Clear a cached feed, update a count | Listen to `Event\MemberAdded`, `Event\MemberRemoved`, `Event\ListUpdated` and `Event\ListDeleted` on the PSR-14 dispatcher. |
| React to a list made | Listen to `Event\ListCreated`. |
| Read a list from a form, an API request or an import | Pass the array to `ListDefinition::fromArray()`. |
| Freeze time | Pass a PSR-20 clock. |

No event is meant to notify the member put on a list: the library keeps lists without telling the members listed.

## Implementing the store

- Key the lists by identifier and index them by owner; give back an owner's lists in the order they were made.
- Keep the members of a list in a table keyed by list and member, so a member is on a list once at most, with the
  order they were put on it; index it by member too, for `listsContaining()` and `forget()`.
- `add()` records a new list unless its owner keeps the most lists already; `update()` changes a list's definition,
  keeps its members, and leaves a list deleted meanwhile deleted; `delete()` removes the list and its members.
- `addMembers()` puts on only the members not on the list yet, gives them back, and refuses the whole batch past the
  list's bound. `countMembers()`, `membersAmong()` and `membersOfLists()` are each one query, the identifiers bound as
  lists.
- `add()` and `addMembers()` count and write as one step: under a lock, as [Storage](storage.md) describes for the DBAL
  store, so that two requests at once never pass a bound.
- `forget()` deletes the lists the member owns with their members, and the member's rows on everyone's lists.
- The library checks every identifier before it calls the store.
