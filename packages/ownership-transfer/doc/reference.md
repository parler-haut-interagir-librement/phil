# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `OwnershipTransfers` | The service: `offer()`, `accept()`, `decline()`, `cancel()`, `force()`, `expire()`, `find()`, `pendingFor()`, `offersTo()`, `offersFrom()`, `historyOf()`, `exportOf()`, `forgetMember()`, `forgetResource()`. |
| `Transfer` | A transfer kept: identifier, resource, former owner, recipient, role kept, status, moments offered, expiring and settled, who settled it, reason; `isPendingAt()`, `settled()`, `involves()`, `withoutMember()`, `toArray()`. |
| `Status` | Pending, accepted, declined, cancelled, expired or forced; `moved()`. |
| `ResourceRef` | A resource of the application by type and identifier; `fromKey()`, `key()`, `equals()`. |
| `Identifier` | The checks of members, names, transfer identifiers and reasons. |
| `Contract\OwnerRegistryInterface`, `InMemoryOwnerRegistry` | Who owns what, and moving a resource; the in-memory one adds `own()` and `roleOf()`. |
| `Contract\TransferPolicyInterface`, `NamedAdministrators` | Who receives, which roles are kept, who forces; named administrators and roles by default. |
| `Contract\OwnershipTransferStoreInterface`, `InMemoryOwnershipTransferStore` | Where the transfers are kept. |
| `Contract\TransactionInterface` | The transaction that moves a resource and records it together. |
| `Event\TransferOffered`, `Event\TransferDeclined`, `Event\TransferCancelled`, `Event\TransferExpired` | Dispatched after an offer is made, declined, cancelled or expires, with identifiers only. |
| `Event\OwnershipTransferred` | Dispatched after a resource changed hands, with identifiers only and whether it was forced. |
| `Exception\OwnershipTransferExceptionInterface` | Every exception of the package. |
| `Exception\InvalidTransfer` | An identifier, a resource, a role, a reason, a lifetime, a limit or an offset refused, or a transfer to the owner itself. |
| `Exception\NotOwner` | The member does not own the resource it offers. |
| `Exception\NotAllowed` | The member may not answer, cancel or force, without a reason. |
| `Exception\RecipientRefused` | The policy refuses the recipient, without a reason. |
| `Exception\RoleRefused` | On acceptance, the policy no longer allows the role offered to the former owner. |
| `Exception\TransferNotFound` | No transfer has this identifier. |
| `Exception\TransferNotPending` | The offer no longer waits for an answer. |
| `Exception\TransferPending` | The resource is already offered to someone. |
| `Exception\OfferLimitReached` | The recipient has fifty offers waiting already. |
