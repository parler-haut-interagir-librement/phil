# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `CuratedLists` | The service: `create()`, `update()`, `delete()`, `get()`, `listsOf()`, `publicListsOf()`, `listsCuratedBy()`, `invitationsOf()`, `listsContaining()`, `inviteCollaborator()`, `acceptInvitation()`, `declineInvitation()`, `removeCollaborator()`, `add()`, `annotate()`, `remove()`, `move()`, `entries()`, `entryOf()`, `exportOf()`, `forgetMember()`, `forgetItem()`. |
| `ListDefinition` | What a member asks of a list: title, description, access, ranked; `fromArray()`, `toArray()`. |
| `CuratedList` | A list kept: identifier, owner, definition, collaborators, invited members, moments made and changed; `isCurator()`, `isPublic()`, `isVisibleTo()`, `withDefinition()`, `withCollaborators()`, `withInvited()`, `toArray()`. |
| `Access` | Private, closed or open. |
| `Entry` | An item on a list: identifier, list, item, note and who wrote it (`noteBy`), who added it, moments added and changed; `note()`, `withNote()`, `toArray()`. |
| `ItemRef` | An item of the application by type and identifier; `key()`, `equals()`. |
| `ItemView` | How an export shows an item: a label made safe and an absolute web address. |
| `Identifier` | The checks of members, list and entry identifiers. |
| `Contract\ContributionPolicyInterface`, `CuratorsOnlyPolicy`, `AnyMemberPolicy` | Whether a member who does not curate an open list may add to it: nobody by default, anyone under `AnyMemberPolicy`. |
| `Contract\ItemPresenterInterface` | How the application shows an item in an export, or leaves it out. |
| `Contract\CuratedListsStoreInterface`, `InMemoryCuratedListsStore` | Where the lists and their entries are kept, the bounds held as one step with the writes. |
| `Dbal\DbalCuratedListsStore` | The store on Doctrine DBAL: four tables, `configureSchema()`, the bounds held under row locks. |
| `Export\MarkdownExport`, `Export\OpmlExport` | A list as a CommonMark document or an OPML 2.0 outline. |
| `Event\ListCreated`, `Event\ListUpdated`, `Event\ListDeleted` | Dispatched after a list is made, changed or deleted, with identifiers only. |
| `Event\CollaboratorAdded`, `Event\CollaboratorRemoved` | Dispatched after a member accepted an invitation, or a collaborator is taken off, with identifiers only. |
| `Event\CollaboratorInvited`, `Event\InvitationRemoved` | Dispatched after a member is invited, or an invitation is declined or withdrawn, with identifiers only. |
| `Event\EntryAdded`, `Event\EntryUpdated`, `Event\EntryRemoved` | Dispatched after an entry is added, annotated or moved, or removed, with identifiers only. |
| `Exception\CuratedListsExceptionInterface` | Every exception of the package. |
| `Exception\InvalidCuratedList` | A member, an identifier, an item, a title, a description, a note, a place or an array refused; an item already on the list; the owner named as a collaborator. |
| `Exception\ListNotFound` | No such list, a private list the member does not curate, or a list the member does not own. |
| `Exception\EntryNotFound` | No such entry on the list. |
| `Exception\ListLimitReached` | The most lists for a member, entries, or collaborators and invited members, for a list. |
| `Exception\ContributionRefused` | The member sees the list but may not do this to it, without a reason. |
