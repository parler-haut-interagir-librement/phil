# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\PreordersBundle\PhilPreordersBundle` | The bundle: its configuration `phil_preorders` and its services. |
| `Domain\Release` | A release: `announce()`, `postpone()`, `lock()`, `release()`, `cancel()`; `isLockedAt()`, `expectedOn()`, `locksAt()`. |
| `Domain\ReleaseState` | `Announced`, `Locked`, `Released`, `Cancelled`; `isPending()`. |
| `Domain\Preorder` | An order that waits for one release: `place()`, `change()`, `notice()`, `withdraw()`, `bill()`, `lapse()`, `cancel()`; `mayDeliver()`, `announcedTotal()`, the price guaranteed, `addedUnits()`, `noticedAt()`. |
| `Domain\PreorderState` | `Open`, `Billed`, `Lapsed`, `Withdrawn`, `Cancelled`. |
| `Domain\PreorderLine` | A line: the sellable reference, the quantity and the `Delivery`. |
| `Domain\Delivery` | `OnPurchase` or `OnRelease`. |
| `Domain\Contract\PreorderStore` | Where the releases and pre-orders are kept. |
| `Domain\Event\PreorderEvent` | The base of `PreorderPlaced`, `ReleaseNoticeDue`, `PreorderWithdrawn`, `PreorderBilled`, `PreorderLapsed`, `PreorderCancelled`. |
| `Domain\Event\ReleaseNoticeDue` | The release is out: tell this buyer, before the balance is called. |
| `Domain\Event\ReleaseOut` | The release came out. |
| `Domain\Event\ReleasePostponed` | The estimated date moved, with the previous one. |
| `Domain\Exception\PreordersException` | Every exception of the bundle. |
| `Domain\Exception\InvalidPreorder` | A value no release or pre-order may hold. |
| `Domain\Exception\PreorderRefused` | A step the release or the pre-order does not allow where it stands. |
| `Application\Preorders` | `announce()`, `postpone()`, `lock()`, `place()`, `change()`, `withdraw()`, `release()`, `cancel()`, `find()`, `findRelease()`, `mayDeliver()`, `amountDue()`. |
| `Application\Port\DeferredBilling` | How a pre-order is paid later: `open()`, `guaranteePrice()`, `bill()`, `cancel()`, `amountDue()`. |
| `Application\Port\BillingOutcome` | `Called`, `Paid` or `Unpaid`. |
| `Infrastructure\Commerce\CommerceDeferredBilling` | The billing by the deferred sales of phil/commerce-bundle. |
| `Infrastructure\Doctrine\DbalPreorderStore` | The store in two tables, through Doctrine DBAL. |
| `Infrastructure\Doctrine\PreorderTables` | The tables `phil_preorders_releases` and `phil_preorders_preorders`. |
| `Infrastructure\Doctrine\PreorderSchemaListener` | Adds the tables to the schema the ORM generates. |
| `Infrastructure\Memory\InMemoryPreorderStore` | The store in memory, for tests. |
| `Infrastructure\Console\ReleaseCommand` | `phil:preorders:release <key> [--batch=100] [--cancel]`. |
