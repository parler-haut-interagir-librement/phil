# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `PhilAbandonedCartBundle` | The bundle: configuration `phil_abandoned_cart`, services, listener and commands. |
| `Application\AbandonedCarts` | The service: `watch()`, `end()`, `sweep()`, `reopen()`, `unsubscribe()`, `purge()`, `purgeConsents()`. |
| `Application\ReminderConsents` | Express consent given and withdrawn, `allows()`, `history()`, `forgetWithdrawnBefore()`. |
| `Application\OrderEndListener` | Ends the watch of a cart on `OrderPurchased` and `OrderCancelled`. |
| `Application\Port\ReminderSender` | Writes and sends a reminder; the application's own, or the one of `phil/notifications-bundle`. |
| `Application\Port\SubjectAddresses` | The addresses of the person of an access or erasure request. |
| `Domain\WatchedCart` | A cart watched for its one reminder: address, last change, language, reminder, links' hashes and expiries, end. |
| `Domain\WatchEnd` | Why a watch ended: `Purchased`, `Cancelled`, `NotACart`, `Emptied`, `ConsentWithdrawn`, `Stale`. |
| `Domain\Reminder` | What the sender writes from: order number, address, the two tokens and their expiries, sender identity, language. |
| `Domain\ReminderPolicy` | The delay, the window, the reopen link's lifetime, the retention, and how long the proof of consent outlives its withdrawal. |
| `Domain\SenderIdentity` | The name, mailing address and contact every reminder shows. |
| `Domain\SweepResult` | The carts a sweep sent, failed and ended, or `busy()` when another sweep held the lock. |
| `Domain\CustomerLanguage` | The language the customer chose for the cart, a locale such as `fr_CA`. |
| `Domain\EmailAddress` | An address of 254 octets at most, its domain in lowercase: the key of its consent. |
| `Domain\Consent\ConsentRecord` | One change of consent, with its wording. |
| `Domain\Consent\ConsentSource` | Where it came from: `Checkout`, `Preferences`, `Unsubscribe`, `Application`, `Erasure`. |
| `Domain\Contract\WatchedCarts` | Keeps the watched carts. |
| `Domain\Contract\ConsentLedger` | Keeps the changes of consent. |
| `Domain\Exception\AbandonedCartExceptionInterface` | Every exception of the package. |
| `Domain\Exception\InvalidAbandonedCart` | An address, a language, a consent record, a policy or a sender identity refused. |
| `Domain\Exception\ReminderNotSent` | What a sender throws when a reminder could not be sent. |
| `Infrastructure\Console\SweepCommand` | `phil:abandoned-cart:sweep`. |
| `Infrastructure\Console\PurgeCommand` | `phil:abandoned-cart:purge`. |
| `Infrastructure\Doctrine\AbandonedCartTables` | Adds the two tables to a schema. |
| `Infrastructure\Doctrine\AbandonedCartSchemaListener` | Adds them to the schema the ORM generates for their connection. |
| `Infrastructure\Doctrine\DbalWatchedCarts` | The watched carts through Doctrine DBAL. |
| `Infrastructure\Doctrine\DbalConsentLedger` | The ledger of consents through Doctrine DBAL. |
| `Infrastructure\Memory\InMemoryWatchedCarts` | The watched carts in memory, emptied by `reset()`. |
| `Infrastructure\Memory\InMemoryConsentLedger` | The ledger of consents in memory, emptied by `reset()`. |
| `Infrastructure\Notifications\NotificationsReminderSender` | The `ReminderSender` on the email channel of `phil/notifications-bundle`. |
| `Infrastructure\Privacy\AbandonedCartPrivacy` | The module `abandoned_cart` of the access and erasure requests of `phil/privacy-bundle`. |
| `Infrastructure\Privacy\SubjectIsAddress` | The default `SubjectAddresses`: the identifier is the address. |
