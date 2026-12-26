# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the transfers elsewhere | Implement `Contract\OwnershipTransferStoreInterface` and pass it to `OwnershipTransfers`. |
| Say who owns what, and move a resource | Implement `Contract\OwnerRegistryInterface` and pass it to `OwnershipTransfers`. |
| Decide who receives, which roles are kept and who forces | Implement `Contract\TransferPolicyInterface` and pass it to `OwnershipTransfers`. |
| Choose how long an offer waits | Pass an ISO 8601 duration, from `PT1H` to `P30D`, as the `lifetime` argument of `OwnershipTransfers`. |
| Move and record a resource together | Implement `Contract\TransactionInterface` over the database and pass it as the `transaction` argument of `OwnershipTransfers`. |
| Tell the recipient, the owner or the former owner | Listen to the events on the PSR-14 dispatcher. |
| Redirect the old addresses, write the audit trail | Listen to `Event\OwnershipTransferred`. |
| Ask the owner to authenticate again | Check it before calling `offer()`, with the application's security. |
| Freeze time | Pass a PSR-20 clock. |

## Implementing the store

- Key the transfers by identifier and index them by resource, by recipient and by maker, with the status; give back a
  resource's transfers in the order they were offered.
- `pendingFor()` finds the pending transfer of a resource: a unique key on the resource, limited to pending transfers,
  keeps one at most.
- `pendingTo()` and `pendingFrom()` give the pending transfers, expired ones included, the oldest offer first: the
  library ends them all when a member is forgotten.
- `waitingTo()` and `waitingFrom()` give those that expire after a time, the oldest offer first. Compare the expiry in
  the query, before the limit: a page of expired offers would otherwise hide the ones that wait.
- `pendingExpiredAt()` gives the pending transfers whose expiry is at or before a time, the earliest first: index the
  status and the expiry.
- `involving()` gives the transfers a member gave, received or settled; `forgetMember()` sets those names to null and
  keeps the transfers; `forgetResource()` deletes a resource's transfers.
- The library checks every identifier, bound and right before it calls the store: the store keeps what it is given.

## Implementing the owner registry

- `ownerOf()` gives the member who owns the resource, or null.
- `transfer()` makes the recipient the owner and, when a role is given, leaves it to the former owner; without one,
  the former owner keeps no access through ownership. The library calls it once per transfer, before it records the
  transfer: write on the connection of the `transaction` given, and both happen or neither does.
