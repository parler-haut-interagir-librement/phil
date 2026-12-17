# phil/expense-split

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/expense-split/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/expense-split)

**A group's shared expenses: splits to the cent, frozen exchange rates, disputes and a settlement plan.**

phil/expense-split is a plain PHP library.

A team on a weekend of play, friends on a trip, roommates: one pays the groceries, another the gas, a third the
rental, and at the end everyone wants to know who owes whom. The library keeps the group's members, the expenses each
paid and for whom, and the reimbursements they recorded, and tells where each member stands.

An expense is shared equally, by whole shares, by percentages to the hundredth or by exact amounts. Amounts are
integers of `phil/money`: the shares always add up to the expense, to the cent, the cents left over going to the
shares rounded down the most. An expense paid in another currency keeps its amount as paid and the rate of the day,
given by the application, so a later rate never changes what the group owes.

Each member's statement tells apart what they paid, what they owe, what they reimbursed and were reimbursed, and what
a dispute holds back: a member the expense involves may dispute it, and until it is resolved it counts in no balance.
The settlement plan proposes few reimbursements, the largest debt paying the largest credit first; the members pay
each other as they choose and record it. Receipts and participants are shown only to the members an expense
involves, and a group may open to whoever holds a secret link, without an account.

Paying inside the application and reading receipts by OCR or an outside AI are not part of it, by design.

## Status

| Part | State |
|---|---|
| `Group`: members, expenses and settlements, always valid; statements and the expenses a member sees | Implemented |
| `Split`: equally, by shares, by percentages or by amounts, to the unit | Implemented |
| `Expense` and `ExchangeRate`: an expense in another currency at the rate of its day | Implemented |
| `Dispute`: an expense held out of the balances until it is resolved | Implemented |
| `Settlement` and `SettlementPlan`: reimbursements recorded, and the ones that would even every balance | Implemented |
| `SecretLink`: a group opened by a link, without an account, only its digest stored | Implemented |
| `GroupJson`: the stored form of a group, strict, each error with its place | Implemented |
| A Symfony bundle: storage, pages, notifications | Not planned in this package |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Groups, splits, currencies, disputes, statements, the settlement plan, links and storage. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/expense-split
```

```php
use Phil\ExpenseSplit\{Expense, Group, Member, Split};
use Phil\Money\{Currency, Money};

$cad = Currency::of('CAD');
$weekend = Group::of('weekend', 'Weekend of play', $cad, [Member::of('ana', 'Ana'), Member::of('ben', 'Ben')])
    ->withExpense(Expense::of('groceries', 'Groceries', 'ana', Money::ofDecimal('100.00', $cad),
        Split::equally('ana', 'ben'), new DateTimeImmutable('2026-12-11')));

$weekend->settlementPlan(); // Ben pays Ana 50.00
```

## Requirements

PHP 8.5 or later, with the mbstring and sodium extensions.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
