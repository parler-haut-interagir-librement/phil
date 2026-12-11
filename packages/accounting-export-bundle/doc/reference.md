# Reference

## Domain

| Type | Role |
|---|---|
| `Domain\ValueObject\Payout` | A deposit of the processor, with the activity it settles |
| `Domain\ValueObject\Activity` | A sale, a refund, a fee or a gift card sold, its amounts positive |
| `Domain\ActivityKind` | `Sale`, `Refund`, `Fee`, `GiftCardSold` |
| `Domain\ValueObject\ChartOfAccounts` | Where each part of a payout is posted |
| `Domain\ValueObject\Account` | An account of the ledger |
| `Domain\ValueObject\JournalEntry` | A day, a reference, a narration and postings that balance |
| `Domain\ValueObject\Posting` | An account and an amount, a debit when positive |
| `Domain\Service\PayoutJournal` | Writes a payout as one balanced entry |
| `Domain\Exception\AccountingExportExceptionInterface` | Every exception of the bundle |
| `Domain\Exception\InvalidEntry` | A value refused: an account, a payout, a tax without account, an entry off balance |

## Application

| Type | Role |
|---|---|
| `Application\AccountingExporter` | The entries of a period, in a format; service, public once a source is named |
| `Application\Port\PayoutSource` | The payouts of a period; the application's |
| `Application\Contract\JournalFormat` | A way to write entries |

## Infrastructure

| Type | Role |
|---|---|
| `Infrastructure\Format\CsvJournalFormat` | `csv` |
| `Infrastructure\Format\BeancountJournalFormat` | `beancount` |
| `Infrastructure\Format\LedgerJournalFormat` | `ledger` |
| `Infrastructure\Commerce\ReceiptActivity` | A receipt or a credit note of phil/commerce-bundle as an activity |
| `Infrastructure\Console\ExportCommand` | `phil:accounting:export` |
| `PhilAccountingExportBundle` | The bundle and its configuration `phil_accounting_export` |
