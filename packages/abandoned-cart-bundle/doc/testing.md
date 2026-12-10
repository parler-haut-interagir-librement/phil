# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network, the DBAL stores on SQLite in memory: the
addresses and their keys, the consent records and their wording, the policy's bounds, the sender identity, the watch of
a cart and its delay started again, the sweep — the window, the order and the consent read again, one reminder, a failed
send never retried, the limit, the lock —, the language kept with the cart, the two links and their expiry, the
listener, the purge of the carts and of the consent histories, the two commands, the bundle's
configuration and services, the schema listener, both stores of each kind against the same contract tests, the merge of
two saves of one cart — on SQLite, and on a platform without an upsert —, the export and the erasure of a person, and the
reminder written and handed to the email channel of `phil/notifications-bundle`. In the monorepo, Infection holds the
package at 100 % of covered mutants.

The integration suite, under `tests/Integration`, runs both stores on PostgreSQL 17 and MySQL 8.4,
read from `PHIL_TEST_POSTGRESQL_URL` and `PHIL_TEST_MYSQL_URL` (`phil-dev services up`), and is skipped without them:
the contract tests of each, the merge of two saves, a save that finds the row another connection inserted inside the
application's transaction, and two saves of the same cart that keep one row.

The fuzz target `abandoned-cart-links`, under `tests/Fuzz`, takes any string as an address, as a language and as the
token of each link: an address is read or refused with the package's exception, reads back to itself with its domain in
lowercase, a language likewise reads back to itself as a locale,
and no token but the reminder's reopens the cart or withdraws the consent. The benchmark `AbandonedCartsBench` watches a
thousand changes of one cart, and sweeps a thousand carts due.

## Testing code that reminds

Set `store: memory` in the test environment, or build `AbandonedCarts` on the stores in memory and a sender of the
test's own, which keeps the reminders:

```php
$sender = new class implements ReminderSender {
    public array $sent = [];

    public function send(Reminder $reminder): void
    {
        $this->sent[] = $reminder;
    }
};
$consents = new ReminderConsents(new InMemoryConsentLedger());
$carts = new AbandonedCarts(new InMemoryWatchedCarts(), $orders, $consents, $sender, new SenderIdentity('Shop', 'Address', 'Contact'));

$consents->give(EmailAddress::fromString('ann@example.org'), ConsentSource::Checkout, 'Remind me.', $now);
$carts->watch($cart, 'ann@example.org', $now);
$carts->sweep($now->modify('+10 hours'));

self::assertSame($cart->number, $sender->sent[0]->orderNumber);
```
