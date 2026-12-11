# Usage

## A group

A `Group` holds its members, its expenses and its settlements, in one currency. It is always valid: every expense is
paid and shared by members, costs the group in its currency, and has an id of its own; every settlement is between
members, in the currency of the group. Every change returns a new group.

```php
use Phil\ExpenseSplit\{Group, Member};
use Phil\Money\Currency;

$group = Group::of('weekend', 'Weekend of play', Currency::of('CAD'), [
    Member::of('ana', 'Ana'),
    Member::of('ben', 'Ben'),
]);

$group = $group->withMember(Member::of('cleo', 'Cleo'))->renamed('Weekend at the lake');
```

Ids are the application's: 1 to 64 ASCII letters, digits, `-` or `_`, starting with a letter or a digit. A group holds
200 members, 10 000 expenses and 10 000 settlements at most. A member leaves with `withoutMember()` only before an
expense or a settlement involves them: once they paid, shared or settled, the history needs them.

## Splitting an expense

An `Expense` is paid by one member and shared by one or more, on a given day:

```php
use Phil\ExpenseSplit\{Expense, Split};
use Phil\Money\Money;

$cad = Currency::of('CAD');

Split::equally('ana', 'ben', 'cleo');                              // 33.34, 33.33, 33.33 of 100.00
Split::byShares(['ana' => 2, 'ben' => 1]);                         // 66.67 and 33.33
Split::byPercentages(['ana' => '70', 'ben' => '30']);              // add up to exactly 100
Split::byAmounts(['ana' => Money::of(1000, $cad), 'ben' => Money::of(2000, $cad)]); // add up to the expense

$group = $group->withExpense(Expense::of('groceries', 'Groceries', 'ana', Money::ofDecimal('100.00', $cad),
    Split::equally('ana', 'ben', 'cleo'), new DateTimeImmutable('2026-12-11'), receipt: 'receipts/groceries.pdf'));
```

Every method comes down to whole weights given to `Money::allocate()`: the shares add up to the expense, to the unit,
and the units left over go to the shares rounded down the most, the earliest participant first on a tie. A share
counts 1 to 1 000 000; a percentage has two decimals at most and is above zero; amounts are in the currency of the
expense. An expense is above zero and at most ten billion units of its currency.

An expense entered by mistake goes with `withoutExpense()`; to correct one, remove it and add the right one under a
new id.

## Another currency

An expense paid in another currency keeps its amount as paid, with the rate of the day it was paid. The library holds
no rates: the application gives the one it trusts, such as the Bank of Canada's or the one on the card statement.

```php
use Phil\ExpenseSplit\ExchangeRate;

$usd = Currency::of('USD');
$gas = Expense::of('gas', 'Gas', 'ben', Money::ofDecimal('50.00', $usd), Split::equally('ana', 'cleo'),
    new DateTimeImmutable('2026-12-11'), ExchangeRate::of($usd, $cad, '1.3725'));

$gas->cost;   // 68.63 CAD, what the group owes
$gas->amount; // 50.00 USD, as paid
```

The conversion rounds to the unit of the group's currency half away from zero; the shares are then allocated from
that cost, so they add up to it. A split by amounts gives its amounts in the currency paid, and they become the
weights of the cost. A rate is above zero, with six digits before the point and eight after at most.

## Disputes

A member an expense involves, its payer or a participant, may dispute it. Until it is resolved, the expense counts
in no balance and no settlement plan; the statements show what it holds back.

```php
use Phil\ExpenseSplit\Dispute;

$group = $group->withDispute('rental', Dispute::of('ben', 'We never rented it', new DateTimeImmutable()));
$group->disputedExpenses(); // [rental]
$group = $group->withDisputeResolved('rental');
```

An expense is disputed once at a time; to settle the dispute the other way, remove the expense.

## Statements

`statement()` and `statements()` tell where each member stands, in the currency of the group:

| Part | What it is |
|---|---|
| `paid` | The expenses they paid. |
| `owed` | Their shares of the expenses. |
| `sent` | The settlements they made. |
| `received` | The settlements they received. |
| `disputed` | What the disputed expenses would add to their balance once resolved, either sign. |
| `balance()` | `paid − owed + sent − received`: above zero, the group owes them; below zero, they owe the group. |

The balances of a group add up to zero, to the unit.

## Settling up

A `Settlement` records a reimbursement one member says they made to another. The library never moves money.

```php
use Phil\ExpenseSplit\Settlement;

$group->settlementPlan(); // [Transfer cleo → ana 17.34, Transfer cleo → ben 15.30]

$group = $group->withSettlement(Settlement::of('s1', 'cleo', 'ana', Money::ofDecimal('17.34', $cad),
    new DateTimeImmutable(), 'Interac e-Transfer'));
```

`SettlementPlan` proposes few reimbursements: the member who owes the most pays the member owed the most, as much as
one of them needs, until no one owes anything; a tie goes to the earliest member. Each step evens at least one member,
so a group of n members needs n − 1 reimbursements at most. The plan is short, not always the shortest: finding the
fewest reimbursements is NP-hard. `isSettled()` tells when every balance is zero.

## Who sees what

An expense's receipt and participants concern the members it involves. `expensesInvolving()` lists the expenses a
member paid or shares, and `Expense::receiptFor()` gives the receipt to them alone. The library holds no user: the
application decides who is which member.

## A link without an account

A group may open to whoever holds a link, as Spliit does:

```php
use Phil\ExpenseSplit\SecretLink;

$link = SecretLink::issue();
$link->token;    // 43 characters of base64url, for the address, shown once
$link->digest(); // its SHA-256, stored beside the group

SecretLink::fromToken($tokenFromTheAddress)->matches($storedDigest); // compared in constant time
```

`fromToken()` refuses a token that `issue()` could not have given. A leaked database holds only digests, which open no
group.

## Storage

`GroupJson` writes a group as JSON, for a JSON column or an export its members download, and reads it back strictly:
an unknown key, a wrong type or a broken rule is refused with its place, such as `expenses[2].split.weights[1]`.

```php
use Phil\ExpenseSplit\Format\GroupJson;

$json = GroupJson::encode($group);
$group = GroupJson::decode($json);
```

Amounts are decimals in their currency, days are written `YYYY-MM-DD` and moments in UTC to the second. A stored
group larger than 8 MiB or nested deeper than its form is refused before it is read.
