# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the lists elsewhere | Implement `Contract\CuratedListsStoreInterface` and pass it to `CuratedLists`. |
| Decide who may add to an open list | Implement `Contract\ContributionPolicyInterface` and pass it to `CuratedLists`. |
| Show the items in an export | Implement `Contract\ItemPresenterInterface` and pass it to `Export\MarkdownExport` or `Export\OpmlExport`. |
| Tell an owner of a contribution, tell a member they were invited | Listen to `Event\EntryAdded` and `Event\CollaboratorInvited` on the PSR-14 dispatcher. |
| Tell an owner of the answer to an invitation | Listen to `Event\CollaboratorAdded`, and to `Event\InvitationRemoved` whose `by` is the member. |
| Clear a cached page, update a count | Listen to `Event\EntryAdded`, `Event\EntryUpdated`, `Event\EntryRemoved`, `Event\ListUpdated` and `Event\ListDeleted`. |
| React to a list made, a collaborator gone | Listen to `Event\ListCreated` and `Event\CollaboratorRemoved`. |
| Read a list from a form, an API request or an import | Pass the array to `ListDefinition::fromArray()`. |
| Freeze time | Pass a PSR-20 clock. |

## Implementing the store

- Key the lists by identifier and index them by owner; give back an owner's lists in the order they were made. Keep
  the collaborators with the list, or in a table of their own indexed by member, for `listsWithCollaborator()`
  and `listsWithInvitation()`.
- Keep the entries in a table keyed by identifier, with a unique key on the list and the item, so an item is on a list
  once at most, and a position column; index it by item, for `listsContaining()` and `forgetItem()`, and by the
  member who added it, for `entriesAddedBy()` and `forget()`.
- `add()` records a new list unless its owner owns the most lists already; `update()` writes the definition and the
  moment it changed, keeps the collaborators and entries, and leaves a list deleted meanwhile deleted; `delete()`
  removes the list, its collaborators and its entries.
- `invite()` and `addEntry()` put the newcomer last, unless the list would pass its bound, the members invited counted with
  the collaborators; `addEntry()` also refuses an item on the list already.
- `acceptInvitation()` makes a collaborator of a member who is invited, and of nobody else. `removeInvitation()` leaves
  a collaborator in place, and `removeCollaborator()` an invitation. The four say whether anything changed.
- `add()`, `invite()` and `addEntry()` count and write as one step: under a lock, as [Storage](storage.md)
  describes for the DBAL store, so that two requests at once never pass a bound.
- `reorder()` receives every identifier of the list's entries, each once, and writes their positions in one
  transaction, an entry added meanwhile last; `saveEntry()` replaces the note and the moment it changed, and keeps the
  place.
- `forget()` deletes the lists the member owns with their entries, takes the member off every list's collaborators and
  invitations, and deletes every entry they added.
- The library checks every identifier and right before it calls the store.
