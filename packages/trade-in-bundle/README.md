# phil/trade-in-bundle

**Buy used items back against store credit or cash: a buylist priced per condition, quotes checked at inspection, and a purchase register.**

phil/trade-in-bundle is a Symfony bundle.

A shop that buys used items back keeps a buylist: for each item it takes, a cash price per condition, from new to
poor, and at most how many units one trade-in may bring. Every price is the shop's own; none is read live from a
marketplace. The seller takes the cash price, or store credit raised by a bonus the shop sets, 25 % for example: credit
stays in the shop.

A trade-in comes in two steps. The quote estimates what the seller declares — each item, its condition, its quantity —
from the buylist, and stays valid for a number of days. The inspection prices what the shop sees: an item in the
condition declared keeps its quoted price while the quote is valid; one in another condition takes the buylist price of
that condition, never more than quoted; once the quote has expired, the buylist of the day applies. The shop may take
fewer units than declared, or none.

The seller then chooses. Credit is granted as a store credit of phil/commerce-stored-value-bundle, under a key of the
trade-in, so that a payment retried after a failure never grants it twice. Cash is recorded only for a seller whose
identity the shop checked; a shop under a law that asks for it on every purchase checks it for credit too. Every
purchase with a checked identity is in the purchase register, with its items, their condition and what was paid. The
seller may also decline, and keep the items.

## Status

| Part | State |
|---|---|
| The buylist: a cash price per item and condition, a limit of units, the credit bonus | Implemented and tested |
| `TradeIn`: quote, inspection, offer, payment in credit or in cash, decline | Implemented and tested |
| `TradeInDesk`: what the shop does with a trade-in, each change in one transaction | Implemented and tested |
| Credit granted through phil/commerce-stored-value-bundle, once under its key | Implemented and tested |
| The seller's identity before cash, or before any payment; the purchase register | Implemented and tested |
| Trade-ins and the buylist kept by Doctrine DBAL, or in memory | Implemented and tested |
| The items taken into stock as used items, by the application through `TradedInStock` | Implemented and tested |
| Forms, pages and the administration of the buylist | The application's |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and the tables to migrate. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | The buylist, quotes, inspections, payments and the purchase register. |
| [Extension points](doc/extension-points.md) | The services to replace, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, its fuzz target and its mutation bar. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
Phil\CommerceStoredValueBundle\PhilCommerceStoredValueBundle::class => ['all' => true],
Phil\TradeInBundle\PhilTradeInBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_trade_in.yaml
phil_trade_in:
    credit_bonus_percent: '25'
```

```php
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\ValueObject\Inspection;
use Phil\TradeInBundle\Domain\ValueObject\Item;

$buylist->set('CARD-123', Condition::Good, Money::of(400, Currency::of('CAD')));

$tradeIn = $desk->quote('customer-42', Currency::of('CAD'), [Item::of('CARD-123', 'A card', Condition::Good, 3)]);
$desk->inspect($tradeIn->id, [Inspection::of(0, Condition::Good, 3)]);
$desk->payInCredit($tradeIn->id); // 15.00 CAD of store credit: 12.00 and its 25 % bonus
```

## Requirements

PHP 8.5 or later with `ext-json` and `ext-mbstring`, Symfony 8.2 or later, Doctrine DBAL 4.6 and ORM 3.8,
phil/commerce-stored-value-bundle and phil/money.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
