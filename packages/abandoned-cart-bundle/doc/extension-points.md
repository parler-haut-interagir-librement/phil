# Extension points

The bundle registers the services — see [Installation](installation.md). The application gives its `ReminderSender`,
unless it turns on the one of `phil/notifications-bundle`, and may replace a store or `SubjectAddresses` by aliasing its
interface to a service of its own.

## `Application\Port\ReminderSender`

Writes and sends a reminder. With `notifications` turned on, the bundle aliases it to
`Infrastructure\Notifications\NotificationsReminderSender`; otherwise the application aliases it to its own service —
see [Sending](sending.md).

| Method | Contract |
|---|---|
| `send(Reminder $reminder): void` | Sends one message to `$reminder->address`, with the sender identity, the unsubscribe link and the reopen link; throws `ReminderNotSent` when it could not |

The cart is already marked reminded when `send()` is called: a sender never retries on its own behalf.

## `Domain\Contract\WatchedCarts`

Keeps the watched carts, one per order number. `Infrastructure\Doctrine\DbalWatchedCarts` keeps them in a table,
`Infrastructure\Memory\InMemoryWatchedCarts` in memory.

| Method | Contract |
|---|---|
| `find()`, `findByReopenHash()`, `findByUnsubscribeHash()` | The cart, or `null` |
| `save(WatchedCart $cart)` | Stores the cart whole, new or changed; never takes back a reminder, an end or a later activity another process stored first |
| `remove(string $orderNumber)` | Deletes it |
| `ofAddress(EmailAddress $address)` | The carts of the address, by order number, for an access or erasure request |
| `due(DateTimeImmutable $idleSince, int $limit)` | The open carts last changed at `$idleSince` or before, the longest left first, then by order number |
| `purgeable(DateTimeImmutable $remindedBefore, int $limit)` | The order numbers, in byte order, of the carts ended without a reminder or reminded before `$remindedBefore` |

## `Domain\Contract\ConsentLedger`

Keeps the changes of consent: every record is added, none is changed; a history goes only once its consent was
withdrawn longer ago than the prescription.
`Infrastructure\Doctrine\DbalConsentLedger` keeps them in a table, `Infrastructure\Memory\InMemoryConsentLedger` in
memory.

| Method | Contract |
|---|---|
| `add(ConsentRecord $record)` | Adds the record |
| `latest(EmailAddress $address)` | The last record of the address, or `null` |
| `history(EmailAddress $address)` | Every record of the address, the oldest first |
| `forget(EmailAddress $address)` | Deletes every record of the address |
| `withdrawnBefore(DateTimeImmutable $before, int $limit)` | The addresses whose last record is a withdrawal made before `$before`, the oldest withdrawal first |

## `Application\Port\SubjectAddresses`

The addresses a person of an access or erasure request of `phil/privacy-bundle` is known by. The default,
`Infrastructure\Privacy\SubjectIsAddress`, reads the identifier as the address — see [Privacy requests](privacy.md).

| Method | Contract |
|---|---|
| `addressesOf(string $subject)` | The addresses of the person, none when the identifier names nobody |

## Choices

| Point | How |
|---|---|
| The delays | `delay_minutes`, `window_days`, `reopen_hours`, `retention_days` and `consent_proof_years` — see [Reminders](reminders.md#the-sweep) |
| The lock of the sweep | `lock_factory`, the service id of a `LockFactory` whose store every host shares |
| Who sends | `sender` |
| How the reminders leave | `notifications`, or a `ReminderSender` of the application — see [Sending](sending.md) |
| The access and erasure requests | `privacy`, on by default with `phil/privacy-bundle` — see [Privacy requests](privacy.md) |
| How many carts a call handles | `--limit` of the two commands, or the `$limit` of `sweep()`, `purge()` and `purgeConsents()` |
| Why a watch ends besides a payment or a cancellation | `AbandonedCarts::end()` with a `WatchEnd` |

## Stability

The package is not published yet. Until its first release, every public type may change; from then on, the contracts,
the configuration and the fields of `Reminder`, `ConsentRecord` and `SweepResult` change only with a new minor version.
