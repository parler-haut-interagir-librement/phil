# phil/accounting-export-bundle

**The store's sales and payments as accounting entries: one balanced entry per processor payout, written as CSV, Beancount or Ledger.**

phil/accounting-export-bundle is a Symfony bundle.

The bank statement shows what the payment processor deposited, not what was sold: sales, refunds, taxes and the fees
the processor kept are netted into one deposit. The bundle writes each payout as one entry that explains its deposit,
the way A2X does: the deposit debited to the bank, the sales credited before their taxes and the refunds debited, each
tax credited by its rate code net of its refunds, the fees debited, the gift cards sold credited to their liability.
The bank reconciliation then matches one line of the statement to one entry.

Whatever the deposit and its activity disagree on is posted to a difference account, so that the entry balances and the
gap stays in sight. A tax without its account stops the export rather than land elsewhere. The accounts are named by
configuration; the entries are written as CSV, as Beancount or as Ledger, or in a format of the application.

The payouts come from the application, which reads them from its processor; a receipt or a credit note of
phil/commerce-bundle becomes a sale or a refund of a payout through `ReceiptActivity`.

## Status

| Part | State |
|---|---|
| `Payout` and its `Activity`: sales, refunds, fees, gift cards sold | Implemented and tested |
| `PayoutJournal`: one balanced entry per payout, the difference in sight | Implemented and tested |
| `ChartOfAccounts`, `Account`, `JournalEntry` and `Posting` | Implemented and tested |
| `AccountingExporter` and `phil:accounting:export` | Implemented and tested |
| The formats `csv`, `beancount` and `ledger` | Implemented and tested |
| `ReceiptActivity`: a receipt or a credit note of phil/commerce-bundle as a sale or a refund | Implemented and tested |
| The payouts of Stripe and of Square, read from their reports | Planned |
| The API of an accounting program, QuickBooks Online or Xero | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | Payouts, their entry, the formats and the command. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The bundle's tests, its fuzz target and its mutation bar. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```php
// config/bundles.php
Phil\AccountingExportBundle\PhilAccountingExportBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_accounting_export.yaml
phil_accounting_export:
    source: App\Accounting\ProcessorPayouts
    accounts:
        taxes: { GST: 'Liabilities:Taxes:GST', QST: 'Liabilities:Taxes:QST' }
```

```sh
bin/console phil:accounting:export 2026-12-01 2026-12-31 --format=beancount >> books/2026.beancount
```

## Requirements

PHP 8.5 or later, Symfony 8.2 or later and phil/commerce-bundle.

The bundle also requires `phil/ddd-bundle` 0.5, 0.6 or 0.7, the shared vocabulary of the bundles with a Domain layer,
which brings `phil/ddd`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
