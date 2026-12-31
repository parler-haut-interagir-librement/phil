# phil/abandoned-cart-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/abandoned-cart-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/abandoned-cart-bundle)

**One reminder of a cart left behind, sent only to a customer who expressly asked for it.**

phil/abandoned-cart-bundle watches the carts of `phil/commerce-bundle` whose customer gave an email address and agreed
to be reminded, and sends each one reminder once it has been left untouched long enough. A cart reminder is a
commercial electronic message under Canada's anti-spam legislation (CASL): the bundle is built so that none leaves
without the consent the Act asks for.

- **Express consent only.** An address is reminded only after the customer gave their consent by their own act — a
  box they ticked at checkout, never ticked for them — and every change of consent is kept with its wording, as proof.
  Consent implied by a business relationship is never assumed; nothing is kept of an address that did not consent.
- **One reminder per cart**, after a delay that starts again at each change of the cart, ten hours by default. A cart
  left longer than the window, seven days by default, is never reminded of. No second reminder, no discount.
- **Read again before it leaves**: a cart bought, cancelled, emptied or placed, or an address that withdrew its
  consent in the meantime, gets no reminder. `OrderEndListener` ends the watch as soon as the order is paid.
- **Two links per reminder**, of which only the SHA-256 is kept: one reopens the cart without signing in, for 48 hours
  by default; the other withdraws the consent at once, and works for as long as the reminded cart is kept, at least the
  60 days the Act asks for.
- **The sender is named**: every reminder carries the store's name, mailing address and a way to reach it.
- **In the customer's language**: the language they chose is kept with the cart, and the reminder is written in it, as
  Québec's Charter of the French language asks (Law 96).
- **One-click unsubscription**: with `phil/notifications-bundle`, an HTTPS unsubscribe link goes in `List-Unsubscribe`
  and `List-Unsubscribe-Post` (RFC 8058).
- **One sweep at a time**: the sweep takes its own lock, so that two never remind of the same cart.

- **Law 25**: with `phil/privacy-bundle`, a person's consents and watched carts are in the export of their data; their
  erasure deletes the carts and withdraws the consent, whose history survives as the proof CASL asks of the sender
  (s. 13) for the three years of the prescription.

It is a Symfony bundle on `phil/commerce-bundle` and Doctrine. The reminder leaves by the email channel of
`phil/notifications-bundle`, or through a `ReminderSender` of the application; the application schedules the two
commands of the sweep and the purge, and routes the two links.

## Status

| Part | State |
|---|---|
| `ReminderConsents`: express consent given and withdrawn, kept as proof with its wording | Implemented and tested |
| `AbandonedCarts::watch()`: carts of consenting addresses only, delay started again at each change | Implemented and tested |
| `AbandonedCarts::sweep()`: one reminder per cart, order and consent read again, window, limit, under its own lock | Implemented and tested |
| The customer's language kept with the cart and given to the sender | Implemented and tested |
| The reopen link and the unsubscribe link, hashed, each with its expiry | Implemented and tested |
| `OrderEndListener` on `OrderPurchased` and `OrderCancelled` | Implemented and tested |
| `purge()`: carts ended without a reminder, and those reminded past the retention | Implemented and tested |
| `purgeConsents()`: consent histories withdrawn longer ago than the prescription | Implemented and tested |
| Stores in memory and through Doctrine DBAL, with their tables added to the ORM's schema | Implemented and tested |
| A save in one upsert, safe on PostgreSQL, MySQL, MariaDB and SQLite, that never takes back a reminder or an end | Implemented and tested, on PostgreSQL 17 and MySQL 8.4 too |
| `NotificationsReminderSender`: the reminder by the email channel of `phil/notifications-bundle`, in English and French, with `List-Unsubscribe` | Implemented and tested |
| `AbandonedCartPrivacy`: the export and the erasure of `phil/privacy-bundle`, the consent history surviving | Implemented and tested |
| The bundle: configuration, services, listener, commands `phil:abandoned-cart:sweep` and `purge` | Implemented and tested |
| A fuzz target on addresses, languages and link tokens, and a benchmark | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, the configuration, the sender, the schedule and the tables. |
| [Reminders](doc/reminders.md) | Asking for consent, watching a cart, the sweep, the delays by default, the two links, the purge, and what CASL asks. |
| [Sending](doc/sending.md) | The reminder by the email channel of `phil/notifications-bundle`, or by a sender of the application. |
| [Privacy requests](doc/privacy.md) | The export and the erasure of a person's data, with `phil/privacy-bundle`. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, and testing code that reminds. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/abandoned-cart-bundle
```

```yaml
phil_abandoned_cart:
    sender:
        name: Dice Shop
        mailing_address: 1 Main Street, Montréal QC H2X 1Y4
        contact: https://shop.example/contact
```

```php
use Phil\AbandonedCartBundle\Application\AbandonedCarts;
use Phil\AbandonedCartBundle\Application\ReminderConsents;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\EmailAddress;

// The customer ticked the box at checkout:
$consents->give(EmailAddress::fromString($email), ConsentSource::Checkout, $wordingShown, $now);

// After each change of their cart, with the language they chose:
$carts->watch($cart, $email, $now, $request->getLocale());
```

Then turn on `notifications` with the routes of the two links, or alias
`Phil\AbandonedCartBundle\Application\Port\ReminderSender` to your sender, and schedule `phil:abandoned-cart:sweep` and
`phil:abandoned-cart:purge`.

## Requirements

PHP 8.5 or later with `ext-filter` and `ext-mbstring`, Symfony 8.2.2 with `symfony/lock`, `phil/commerce-bundle`,
Doctrine DBAL and ORM.

The bundle also requires `phil/ddd-bundle` 0.5, 0.6 or 0.7, the shared vocabulary of the bundles with a Domain layer,
which brings `phil/ddd`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
