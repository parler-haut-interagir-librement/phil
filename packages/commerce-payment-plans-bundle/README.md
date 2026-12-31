# phil/commerce-payment-plans-bundle

**Instalment payments for the commerce core: minimum amount, deadline, grace period to fix a declined payment, and
nothing ships until the last payment.**

phil/commerce-payment-plans-bundle is a Symfony bundle.

A shop offers to pay an order in instalments, under terms it names in its configuration: how many instalments, how far
apart, from what order total — taxes and shipping included —, by what deadline, and how many days a declined
instalment may still be paid. The buyer sees the schedule before paying the first instalment at checkout; the others
fall due one interval apart. A month counted from the 31st falls on the last day of a shorter month, without drifting
from then on. The total is split evenly, and the cents left over go to the first instalments, so that the same total
always gives the same schedule.

As the deadline nears, fewer instalments are offered; once fewer than two fit before it, the plan is not offered at
all. A plan copies its schedule and its correction period when it opens: a change to the terms reaches only the orders
placed after it.

Each plan opens a deferred sale of `phil/commerce-bundle` whose deposit is the first instalment, whose goods are put
aside from the order and leave only once it is settled: `DeferredSales::mayFulfil()` stays false until the last
instalment is paid, for every module that ships. A payment larger than asked pays the next instalments early; a refund
makes the instalments it uncovers due again, with a correction period of their own.

When the charge of a due instalment is declined, the buyer is told until when to fix it: its due date and the
correction period, which a decline does not move. A plan still unpaid after that defaults, and its goods are released.

A layaway at the counter is a plan whose first instalment is the deposit; a reseller's deposit with the balance asked
later is a plan of two instalments. Credit by a third-party lender is not part of it: it is credit, under the rules of
consumer credit.

## Status

| Part | State |
|---|---|
| Terms from the configuration: count, interval, minimum, deadline, correction period | Implemented |
| Schedule: even split, cents to the first instalments, months clamped to their last day | Implemented |
| Plans: instalments paid as the payments cover them, early payment, refunds, completion | Implemented |
| Declined instalments, correction period, default and cancellation | Implemented |
| Deferred sale of commerce: goods put aside, nothing shipped before the last instalment | Implemented |
| Storage in two tables through DBAL, added to the ORM's schema, or in memory | Implemented |
| Charging an instalment from the buyer's stored payment method | Left to the application, through `PaymentPlans::due()` |
| Refunding a plan defaulted or cancelled | Left to the application, as its conditions of sale say |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | Offering a plan, opening it, charging, declines, defaults. |
| [Extension points](doc/extension-points.md) | The services to replace, the events to listen to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests and fuzz target. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\CommercePaymentPlansBundle\PhilCommercePaymentPlansBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_commerce_payment_plans.yaml
phil_commerce_payment_plans:
    plans:
        three_months:
            instalments: 3
            interval: P1M
            currency: CAD
            minimum: '150.00'
            grace_days: 7
```

```php
use Phil\CommercePaymentPlansBundle\Domain\Instalment;
use Phil\Money\Money;

$paymentPlans->offers($order, $clock->now());                    // the terms offered for this order
$schedule = $paymentPlans->preview($order, 'three_months', $clock->now());   // 66.67, 66.67, 66.66 for 200.00

// once the buyer accepts it, often in a later request: a schedule that changed since then is refused
$accepted = array_map(static fn (Instalment $instalment): Money => $instalment->amount, $schedule);
$entityManager->wrapInTransaction(static fn () => $paymentPlans->open($order, 'three_months', $clock->now(), $accepted));
```

## Requirements

PHP 8.5 or later, with the mbstring extension; Symfony 8.2 or later; `phil/commerce-bundle` and Doctrine DBAL 4.6 or
later.

The bundle also requires `phil/ddd-bundle` 0.5, 0.6 or 0.7, the shared vocabulary of the bundles with a Domain layer,
which brings `phil/ddd`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
