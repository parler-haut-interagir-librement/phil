# Installation

```sh
composer require phil/abandoned-cart-bundle
```

The package needs PHP 8.5 or later with `ext-filter` and `ext-mbstring`, `phil/commerce-bundle`, Doctrine DBAL and
ORM, and the Config, Console and DependencyInjection components of Symfony.

## The bundle

Symfony Flex registers the bundle and copies `config/packages/phil_abandoned_cart.yaml`, turned off until the sender
and the way reminders leave are given. Without Flex, enable the bundle yourself. Then configure it:

```php
// config/bundles.php
return [
    Phil\AbandonedCartBundle\PhilAbandonedCartBundle::class => ['all' => true],
];
```

```yaml
# config/packages/phil_abandoned_cart.yaml
phil_abandoned_cart:
    sender:
        name: Dice Shop
        mailing_address: 1 Main Street, Montréal QC H2X 1Y4
        contact: https://shop.example/contact
    delay_minutes: 600
    window_days: 7
    reopen_hours: 48
    retention_days: 90
    consent_proof_years: 3
    lock_factory: lock.factory
```

| Key | Default | Role |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services |
| `store` | `doctrine` | Where the watched carts and the consents are kept: `doctrine`, or `memory` for tests |
| `connection` | `default` | The Doctrine DBAL connection of the tables |
| `sender.name`, `sender.mailing_address`, `sender.contact` | none, required | Who sends the reminders: the name the store does business under, its mailing address, and a telephone number, an email address or a web address to reach it |
| `delay_minutes`, `window_days`, `reopen_hours`, `retention_days` | 600, 7, 48, 90 | The `ReminderPolicy`, default choices of the package — see [Reminders](reminders.md#the-delays-by-default) |
| `consent_proof_years` | 3 | How many years the consent history of an address is kept after its withdrawal, 3 to 10 — see [Privacy requests](privacy.md#the-erasure) |
| `lock_factory` | `lock.factory` | The service id of the `LockFactory` the sweep takes its lock from; its store must be shared by every host that sweeps |
| `privacy.enabled` | `true` | Answers the access and erasure requests of `phil/privacy-bundle`, when it is installed — see [Privacy requests](privacy.md) |
| `notifications.enabled` | `false` | Sends the reminders by the email channel of `phil/notifications-bundle` — see [Sending](sending.md) |
| `notifications.reopen_route`, `notifications.unsubscribe_route` | none, required once enabled | The routes of the two links, each taking the parameter `token` |
| `notifications.channel` | `email` | `email`, or `email/<transport>` for a Mailer transport of its own |
| `notifications.locale` | `null` | The language of the reminders of a cart watched without one; the translator's when `null` |

The sender identity is the one CASL asks every commercial message to show; the bundle refuses to start without it.

The reminders leave by the email channel of `phil/notifications-bundle` once `notifications` is turned on:

```yaml
phil_abandoned_cart:
    notifications:
        enabled: true
        reopen_route: shop_cart_reopen
        unsubscribe_route: shop_cart_unsubscribe
```

Otherwise the application gives a service of its own, the `Application\Port\ReminderSender` that writes and sends the
message — see [Sending](sending.md):

```yaml
# config/services.yaml
services:
    Phil\AbandonedCartBundle\Application\Port\ReminderSender: '@App\Cart\MailedReminderSender'
```

The bundle then registers:

| Service | Role |
|---|---|
| `Application\AbandonedCarts` | The service, public |
| `Application\ReminderConsents` | The consents, public |
| `Application\OrderEndListener` | Listens to `OrderPurchased` and `OrderCancelled` |
| `phil:abandoned-cart:sweep` | Reminds once of each cart left untouched past the delay; fails when a reminder could not be sent, succeeds and does nothing while another sweep runs |
| `phil:abandoned-cart:purge` | Deletes the watched carts no longer needed, then the consent histories past the prescription |
| `Infrastructure\Doctrine\AbandonedCartSchemaListener` | Adds the tables to the schema of the connection |
| `Infrastructure\Notifications\NotificationsReminderSender` | With `notifications`: the `ReminderSender` |
| `Infrastructure\Privacy\AbandonedCartPrivacy` | With `phil/privacy-bundle`: the module `abandoned_cart` of its requests |

Schedule the two commands, the sweep every few minutes, the purge once a day. The sweep takes its own lock,
`phil_abandoned_cart.sweep`, from the `LockFactory` of `lock_factory`: a sweep started while another runs does nothing,
so the schedule needs no lock of its own. The store of that factory must be shared by every host that sweeps, a
database or Redis rather than `flock` once there is more than one:

```yaml
# config/packages/lock.yaml
framework:
    lock: '%env(LOCK_DSN)%'
```

```php
#[AsSchedule]
final readonly class CartSchedule implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return new Schedule()
            ->add(RecurringMessage::every('10 minutes', new RunCommandMessage('phil:abandoned-cart:sweep')))
            ->add(RecurringMessage::every('1 day', new RunCommandMessage('phil:abandoned-cart:purge')));
    }
}
```

## The tables

`doctrine:migrations:diff` writes the migration of the package's two tables, which `AbandonedCartSchemaListener` adds
to the schema of its connection. Without the bundle, `Infrastructure\Doctrine\AbandonedCartTables::configure()` adds
them to a schema:

```php
$schema = AbandonedCartTables::configure($schema, $connection->getDatabasePlatform());
```

| Table | Holds |
|---|---|
| `phil_abandoned_cart_watches` | One row per watched cart: the order number, the address, the last change, the customer's language, and once reminded, the SHA-256 of each link's token and its expiry, then why the watch ended |
| `phil_abandoned_cart_consents` | One row per change of consent, never updated: the address, given or withdrawn, when, where from, and its wording |

Dates are kept as UTC text to the microsecond. On MySQL and MariaDB, the text columns use `utf8mb4_bin`, so that
addresses compare byte by byte.

A cart is saved in one statement on PostgreSQL, SQLite, MySQL and MariaDB — `INSERT … ON CONFLICT DO UPDATE` or
`ON DUPLICATE KEY UPDATE` —, so that two requests racing to watch the same cart never abort the transaction they run
in, as a failed insert does on PostgreSQL. A save never takes back what another process stored first: the reminder and
the address it went to, the end of the watch, a later activity. Elsewhere, the row is updated, or inserted, then
updated again when another process inserted it in between.

## Without the bundle

```php
$consents = new ReminderConsents(new DbalConsentLedger($connection));
$carts = new AbandonedCarts(
    new DbalWatchedCarts($connection),
    $orderRepository,
    $consents,
    $reminderSender,
    new SenderIdentity('Dice Shop', '1 Main Street, Montréal QC H2X 1Y4', 'https://shop.example/contact'),
    new ReminderPolicy(delayMinutes: 600, windowDays: 7, reopenHours: 48, retentionDays: 90),
);

$dispatcher->addListener(OrderPurchased::class, $listener = new OrderEndListener($carts));
$dispatcher->addListener(OrderCancelled::class, $listener);
```

Commit after each call, as for the services of `phil/commerce-bundle`.
