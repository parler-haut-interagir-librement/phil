# phil/coupons-bundle

**Promo codes in Symfony for donations, tickets and memberships sold off the catalogue: limits per code, batches, links
that apply a code, uses counted on order.**

phil/coupons-bundle is a Symfony bundle. It keeps promo codes apart from the promotions of the catalogue: a code here
gives a discount on a donation, a ticket or a membership, which the application sells without products.

An **offer** is the discount: a percentage, a fixed amount, or no discount at all but hidden items it **unlocks** — a
ticket kept off the public list for the sponsors. A **coupon** is a code that gives an offer, under its own **terms**:
how many uses, for which customer, a first purchase only, from when to when, and a **budget** of discount for all its
uses together. One offer has many codes, each with its limits: a code on a flyer, a batch for a partner, one code per
member.

While the customer pays, `Coupons::check()` says what a code gives the purchase, or why it gives nothing — unknown,
withdrawn, not open yet, expired, used up, budget spent, given to someone else, for a first purchase only, or covering
nothing in the purchase —, a reason the application tells the customer in their words, translated in English and
French. Nothing is counted then: `Coupons::redeem()` counts the use **once the order is placed**, in one atomic step
that never lets two orders placed at once go past a limit, and `Coupons::release()` gives it back if the order is
cancelled.

Codes are read as a person types them — lowercase, spaces and hyphens dropped — and generated codes leave out the
characters a person confuses when reading them aloud. A **batch** never fills more than a hundredth of the codes its
format allows, so that a code cannot be found by trying its neighbours, and a withdrawn code is never given again. A
**link** such as `/donate?coupon=SPRING-26` keeps the code in the session, through the sign-in, until the checkout. Once
an order is confirmed, `NextOrderCoupons` issues a code for the same customer's next order.

## Status

| Part | State |
|---|---|
| `PhilCouponsBundle` and its configuration `phil_coupons` | Implemented and tested |
| Offers (percentage, amount, unlock), coupons and their terms, the check and its reasons | Implemented and tested |
| The uses counted once the order is placed, in one atomic step, and given back on cancellation | Implemented and tested |
| Codes read leniently, generated in batches, `phil:coupons:generate` | Implemented, tested and fuzzed |
| The link that keeps a code in the session, the next-order coupon | Implemented and tested |
| The offers, codes and uses in Doctrine DBAL (three tables, added to the ORM's schema) or in memory | Implemented and tested |
| An administration page, the import of codes from CSV, the sending of codes to a list through `phil/notifications-bundle` | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing and the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Coupons](doc/coupons.md) | Offers, codes and their terms, the check, the uses, batches, links and the next-order coupon. |
| [Extension points](doc/extension-points.md) | The services to replace, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests and its fuzz target. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\CouponsBundle\PhilCouponsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_coupons.yaml
phil_coupons:
    next_order:
        offer: thank-you
```

```php
$coupons->define(Offer::percentage('members', 15, ['membership', 'ticket']));
$coupons->create('MEMBERS-2026', 'members', new Terms(maxUses: 500, endsAt: new DateTimeImmutable('2027-01-01')));

$purchase = new Purchase(Currency::of('CAD'), [new Item('ticket:gala', Money::of(8_000, Currency::of('CAD')))], $customerId);
$result = $coupons->check('members-2026', $purchase);   // Accepted, with ->discount, or a Refusal

// once the order is placed
$coupons->redeem('members-2026', $orderNumber, $purchase);
```

## Requirements

PHP 8.5 or later with mbstring, Symfony 8.2 or later with Doctrine DBAL 4, a PSR-20 clock service (FrameworkBundle
registers one with `symfony/clock`) and `phil/money`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
