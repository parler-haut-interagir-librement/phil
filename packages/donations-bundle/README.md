# phil/donations-bundle

**One-time or monthly gifts through commerce, to funds with goals that crowdfunding reuses.**

phil/donations-bundle is a Symfony bundle.

A donor gives to a fund — a cause, a project, the general fund of an organization — once or every month, through the
cart and checkout of `phil/commerce-bundle`: a gift is a line of type `donation`, sold at zero, whose amount the donor
chooses within the fund's bounds, as commerce's pay-what-you-want. Beside the amount, the donor may make the gift in
someone's name, in honour or in memory, with an address to tell of it; leave a message, private unless they choose
to show it; and stay anonymous. A fund that offers a tip to the platform suggests it after a choice of zero, never
preselected, on a line of its own under its own tax category.

Once the order is paid in full, each gift is recorded; the first monthly gift opens a pledge that falls due on the same
day each month, the last day of a shorter month standing in, until the donor pauses or cancels it. With
`phil/commerce-subscription-bundle`, a subscription charges each month. A refund takes the same part off each gift of
its order, tip included.

A fund may aim at a goal: its balance, or a year of its budget — the one-time gifts of the last twelve months and
twelve months of each active pledge —, from a starting amount raised elsewhere, in one or more steps. The steps are the
milestones of a `phil/milestones` goal, so a crowdfunding page reuses them as stretch goals. The bar of a goal is
logarithmic below 30 %, so the first gifts show, and linear from there; a receipt or a thank-you recalls the goal from
the same standing.

Each gift received is followed by a thank-you, by a notice to the person the donor named and, for a registered charity,
by an official tax receipt that `phil/receipt-email` issues, one for each gift or one for the year. Whether a gift
qualifies for a receipt, under the rules of the Canada Revenue Agency, stays the charity's decision.

## Status

| Part | State |
|---|---|
| Funds from the configuration: bounds, suggested amounts, monthly gifts, tips | Implemented |
| Gifts in commerce: lines, options, tip lines, tax categories | Implemented |
| Gifts recorded on payment, refunds taken off them | Implemented |
| Monthly pledges: due dates, charges, pause, resume, cancellation | Implemented |
| Funding goals: balance or annual budget, starting amount, steps, bar | Implemented |
| Storage in two tables through DBAL, added to the ORM's schema | Implemented |
| Charging a pledge | By `phil/commerce-subscription-bundle` when registered; otherwise by the application, through `Pledges::due()` |
| Thank-you, and notice of a gift made in someone's name | Implemented |
| Tax receipts for registered charities, one per gift or per year, through `phil/receipt-email` | Implemented |
| Access and erasure requests, through `phil/privacy-bundle` | Implemented |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | Funds, gifts in the cart, recording, pledges and goals. |
| [What follows a gift](doc/follow-ups.md) | The thank-you, the notice, the tax receipts. |
| [Personal data](doc/privacy.md) | Access, erasure, retention. |
| [Extension points](doc/extension-points.md) | The services to replace, the events to listen to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests and its fuzz target. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

With Symfony Flex, the recipe registers the bundle and writes `config/packages/phil_donations.yaml`:

```yaml
# config/packages/phil_donations.yaml
phil_donations:
    funds:
        general:
            title: General fund
            currency: CAD
            minimum: '5.00'
            maximum: '10000.00'
            suggested: ['25.00', '50.00', '100.00']
            goal: { basis: annual_budget, starting: '1200.00', steps: { budget: '30000.00' } }
```

```php
$modifier->add($cart, SellableReference::of('donation', 'general:monthly'), 1, $context, LineConfiguration::of([
    'amount' => OptionValue::chosen('2500'), // 25.00 CAD each month
]));

$goals->standing('general', $clock->now())?->barWidth; // from 0 to 10000
```

## Requirements

PHP 8.5 or later, with the filter and mbstring extensions; Symfony 8.2 or later; `phil/commerce-bundle` and Doctrine
DBAL 4.6 or later.

The bundle also requires `phil/ddd-bundle` 0.5, 0.6 or 0.7, the shared vocabulary of the bundles with a Domain layer,
which brings `phil/ddd`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
