# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the releases and pre-orders elsewhere | Alias `Phil\PreordersBundle\Domain\Contract\PreorderStore` to your own service |
| Bill pre-orders without the commerce core | Alias `Phil\PreordersBundle\Application\Port\DeferredBilling` to your own service |
| Tell each buyer the release is out | Listen to `ReleaseNoticeDue`, for instance with phil/notifications-bundle, then call `Preorders::confirmNotice()`: no balance is called before |
| Keep the deferred sales outside the default entity manager | Alias `Phil\PreordersBundle\Application\Port\UnitOfWork` to your own service |
| Charge the buyer when the balance is called | Listen to `PreorderBilled`, dispatched once the balance is written, not to `BalanceCalled` of phil/commerce-bundle, dispatched before, and charge `Preorders::amountDue()`, or `DeferredSales::amountDue()`: both apply the price guarantee. Charge once per order number, then call `Preorders::confirmBilling()`: it is told again until then |
| Refund a withdrawn pre-order | Listen to `PreorderWithdrawn` |
| Refund a cancelled pre-order | Listen to `PreorderCancelled`, refund once per payment, then call `Preorders::confirmCancellation()`: it is told again until then |
| Tell the buyers of a new date | Listen to `ReleasePostponed` |
| Remind each buyer before the lock | Listen to `LockReminderDue`, with a link that calls `Preorders::stopReminders()` |
| Tell the buyers of a new lock time or a reopening | Listen to `ReleaseLockMoved` and `ReleaseReopened` |

The events are dispatched once the store kept the change, through the `event_dispatcher` service when there is one.
They carry the order number, the release key and the time, never personal data.
