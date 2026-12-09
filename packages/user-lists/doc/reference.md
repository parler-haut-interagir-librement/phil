# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `UserLists` | The service: `create()`, `update()`, `delete()`, `get()`, `listsOf()`, `sharedListsOf()`, `memberCounts()`, `add()`, `addMany()`, `remove()`, `members()`, `recipientsOf()`, `listsContaining()`, `exclusiveMembersOf()`, `exportOf()`, `forgetMember()`. |
| `ListDefinition` | What a member asks of a list: title, description, visibility, exclusive, replies; `fromArray()`, `toArray()`. |
| `UserList` | A list kept: identifier, owner, definition, moments made and changed; `isShared()`, `isVisibleTo()`, `withDefinition()`, `toArray()`. |
| `Visibility` | Private or shared. |
| `RepliesPolicy` | Which replies the list's feed shows: to anyone followed, within the list, or none. |
| `Identifier` | The checks of members and list identifiers. |
| `Contract\MembershipPolicyInterface`, `AnyMemberPolicy` | Whether an owner may put a member on their lists; anyone by default. |
| `Contract\UserListsStoreInterface`, `InMemoryUserListsStore` | Where the lists and their members are kept, the bounds held as one step with the writes. |
| `Dbal\DbalUserListsStore` | The store on Doctrine DBAL: three tables, `configureSchema()`, the bounds held under row locks. |
| `Event\ListCreated`, `Event\ListUpdated`, `Event\ListDeleted` | Dispatched after a list is made, changed or deleted, with identifiers only. |
| `Event\MemberAdded`, `Event\MemberRemoved` | Dispatched after a member is put on a list or taken off it, with identifiers only. |
| `Exception\UserListsExceptionInterface` | Every exception of the package. |
| `Exception\InvalidUserList` | A member, a list identifier, a title, a description or an array refused; the owner put on their own list. |
| `Exception\ListNotFound` | No such list, or someone else's private list, or a list the member does not own. |
| `Exception\ListLimitReached` | The most lists for a member, members for a list, or members for one call. |
| `Exception\MemberRefused` | The membership policy refused a member, without a reason. |
