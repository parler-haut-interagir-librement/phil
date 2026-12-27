# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\PreordersBundle\PhilPreordersBundle` | The bundle: its configuration `phil_preorders` and its services. |
| `Domain\Release` | A release: `announce()`, `postpone()`, `lock()`, `scheduleLock()`, `reopen()`, `release()`, `cancel()`; `isLockedAt()`, `expectedOn()`, `locksAt()`. |
| `Domain\ReleaseState` | `Announced`, `Locked`, `Released`, `Cancelled`; `isPending()`. |
| `Domain\Preorder` | An order that waits for one release: `place()`, `change()`, `remind()`, `stopReminders()`, `requestNotice()`, `notice()`, `withdraw()`, `bill()`, `lapse()`, `cancel()`, `retryCancellationNotice()`, `confirmCancellation()`, `retryBillingNotice()`, `confirmBilling()`; `mayDeliver()`, `announcedTotal()`, the price guaranteed, `addedUnits()`, `remindedAt()`, `remindersStopped()`, `noticedAt()`, `noticeRequestedAt()`, `awaitsNotice()`, `cancellationDueAt()`, `awaitsCancellationNotice()`, `billingDueAt()`, `awaitsBillingNotice()`. |
| `Domain\PreorderState` | `Open`, `Billed`, `Lapsed`, `Withdrawn`, `Cancelled`. |
| `Domain\PreorderLine` | A line: the sellable reference, the quantity and the `Delivery`. |
| `Domain\Delivery` | `OnPurchase` or `OnRelease`. |
| `Domain\Contract\PreorderStore` | Where the releases and pre-orders are kept. |
| `Domain\Event\PreorderEvent` | The base of `PreorderPlaced`, `LockReminderDue`, `ReleaseNoticeDue`, `PreorderWithdrawn`, `PreorderBilled`, `PreorderLapsed`, `PreorderCancelled`. |
| `Domain\Event\LockReminderDue` | The release locks soon: remind this buyer, who may still change the pre-order. |
| `Domain\Event\ReleaseNoticeDue` | The release is out: tell this buyer, then confirm it, before the balance is called. |
| `Domain\Event\ReleaseOut` | The release came out. |
| `Domain\Event\ReleasePostponed` | The estimated date moved, with the previous one. |
| `Domain\Event\ReleaseLockMoved` | The lock time was set, moved or cleared, with the previous one. |
| `Domain\Event\ReleaseReopened` | The lock was undone, with the new lock time. |
| `Domain\Exception\PreordersException` | Every exception of the bundle. |
| `Domain\Exception\InvalidPreorder` | A value no release or pre-order may hold. |
| `Domain\Exception\PreorderRefused` | A step the release or the pre-order does not allow where it stands. |
| `Application\Preorders` | `announce()`, `postpone()`, `lock()`, `scheduleLock()`, `reopen()`, `remind()`, `stopReminders()`, `place()`, `change()`, `withdraw()`, `confirmNotice()`, `release()`, `confirmBilling()`, `cancel()`, `confirmCancellation()`, `find()`, `findRelease()`, `mayDeliver()`, `amountDue()`. |
| `Application\PreorderFailures` | What failed during one run of `release()` or `cancel()`: `all()`, `first()`, `contains()`, `add()`, `count()`. |
| `Application\Port\DeferredBilling` | How a pre-order is paid later: `open()`, `guaranteePrice()`, `bill()`, `cancel()`, `amountDue()`. |
| `Application\Port\BillingOutcome` | `Called`, `Paid` or `Unpaid`. |
| `Application\Port\UnitOfWork` | Writes a pre-order and its deferred sale together: `transactional()`. |
| `Infrastructure\Commerce\CommerceDeferredBilling` | The billing by the deferred sales of phil/commerce-bundle. |
| `Infrastructure\Doctrine\DbalPreorderStore` | The store in two tables, through Doctrine DBAL. |
| `Infrastructure\Doctrine\DoctrineUnitOfWork` | The unit of work in a transaction of the entity manager, reset after a failure. |
| `Infrastructure\Doctrine\PreorderTables` | The tables `phil_preorders_releases` and `phil_preorders_preorders`. |
| `Infrastructure\Doctrine\PreorderSchemaListener` | Adds the tables to the schema the ORM generates. |
| `Infrastructure\Memory\InMemoryPreorderStore` | The store in memory, for tests. |
| `Infrastructure\Console\ReleaseCommand` | `phil:preorders:release <key> [--batch=100] [--cancel]`. |
| `Infrastructure\Console\RemindCommand` | `phil:preorders:remind <key> [--batch=100]`. |
