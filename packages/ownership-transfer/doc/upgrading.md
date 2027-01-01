# Upgrading

## From 0.2 to 0.3

`accept()` asks `mayKeep()` again and throws `RoleRefused` when the role offered is no longer allowed: an application
that calls it catches it, and a policy of its own expects the question on acceptance. The offer still waits; its maker
cancels it and makes another.

## From 0.1 to 0.2

- **A store of the application** adds `waitingTo()` and `waitingFrom()`: the pending offers to a member, or made by them,
  that expire after the time given, the oldest first. Compare the expiry in the query, before the limit.
  `InMemoryOwnershipTransferStore` and the store of `phil/ownership-transfer-bundle` 0.2 have them.
- **The transaction.** Pass a `Contract\TransactionInterface` as the `transaction` argument of `OwnershipTransfers` when
  the owner registry and the store write to the same database: see [Transfers](transfers.md#answering). Without it,
  nothing changes.
- **The order of the events.** When a forced transfer ends a waiting offer, `OwnershipTransferred` now comes before
  `TransferCancelled` or `TransferExpired`. A listener that relied on the former order changes.
- **The offer of a former owner** is cancelled, with `TransferCancelled`, when the new owner makes theirs; before,
  `offer()` threw `TransferPending`.
