# Usage

## Payouts

The application reads its payouts from its processor and gives each with its activity, every amount positive:

```php
use Phil\AccountingExportBundle\Domain\ValueObject\Activity;
use Phil\AccountingExportBundle\Domain\ValueObject\Payout;
use Phil\Money\Currency;
use Phil\Money\Money;

$cad = Currency::of('CAD');
$payout = Payout::of('po_1QX', new DateTimeImmutable('2026-12-02'), Money::of(13_630, $cad), [
    Activity::sale('R-00000001', Money::of(10_000, $cad), ['GST' => Money::of(500, $cad), 'QST' => Money::of(998, $cad)]),
    Activity::refund('CN-00000001', Money::of(1_000, $cad), ['GST' => Money::of(50, $cad), 'QST' => Money::of(100, $cad)]),
    Activity::fee('fee_1QX', Money::of(368, $cad)),
    Activity::giftCardSold('GC-7', Money::of(2_500, $cad)),
]);
```

A receipt of phil/commerce-bundle is a sale, a credit note a refund:

```php
use Phil\AccountingExportBundle\Infrastructure\Commerce\ReceiptActivity;

$activity = ReceiptActivity::of($receipt);
```

Its amount before taxes is what is left of its total — lines, delivery, discounts — once each tax is taken out, those
the prices included too.

The day of a payout is written as it reads in the date's own timezone; nothing is converted. Give the day of the bank
statement.

## The entry of a payout

```php
$entry = $exporter->entryFor($payout);
```

| Account | Amount |
|---|---|
| `Assets:Bank:Processor` | 136.30, the deposit |
| `Income:Sales` | −90.00, the sales less the refunds |
| `Liabilities:Taxes:GST` | −4.50 |
| `Liabilities:Taxes:QST` | −8.98 |
| `Expenses:PaymentFees` | 3.68 |
| `Liabilities:GiftCards` | −25.00 |
| `Assets:Suspense` | −11.50, what the deposit and its activity disagree on |

- **A debit is positive, a credit negative**, as Beancount and Ledger write them; the postings add up to zero.
- **One posting per account**, in the order of the table, none at zero: with no difference, no posting to
  `Assets:Suspense`.
- **The refunds net the sales** unless `accounts.refunds` names an account of their own; each tax is credited net of
  its refunds.

## Exporting a period

```php
$text = $exporter->export(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-31'), 'beancount');
```

```sh
bin/console phil:accounting:export 2026-12-01 2026-12-31 --format=csv > december.csv
```

The command writes the entries alone to its output and its errors to the error output; it returns 1 when an entry is
refused, 2 when a day is not written `YYYY-MM-DD`. It gives the source its two days at midnight UTC.

A reference is unique within an export: a payout given twice is refused. Two exports whose periods overlap are not
compared.

### The formats

| Name | What it writes |
|---|---|
| `csv` | One row per posting: `date,entry,account,debit,credit,currency,narration`; a cell that starts like a formula is written behind a `'` |
| `beancount` | One transaction per entry, to append to a ledger whose accounts are opened; its `entry` metadata holds the payout's reference |
| `ledger` | One transaction per entry, for Ledger and hledger; its `entry` tag holds the payout's reference |
