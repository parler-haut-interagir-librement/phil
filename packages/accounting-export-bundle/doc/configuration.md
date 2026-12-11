# Configuration

The bundle's configuration lives under `phil_accounting_export`:

```yaml
# config/packages/phil_accounting_export.yaml
phil_accounting_export:
    source: App\Accounting\ProcessorPayouts
    accounts:
        bank: 'Assets:Bank:Processor'
        sales: 'Income:Sales'
        refunds: ~
        fees: 'Expenses:PaymentFees'
        gift_cards: 'Liabilities:GiftCards'
        difference: 'Assets:Suspense'
        taxes:
            GST: 'Liabilities:Taxes:GST'
            QST: 'Liabilities:Taxes:QST'
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `source` | `null` | The service, a `PayoutSource`, that reads the payouts; `AccountingExporter` and the command are registered once it is named. |
| `accounts.bank` | `Assets:Bank:Processor` | Where the processor deposits. |
| `accounts.sales` | `Income:Sales` | The sales, before taxes. |
| `accounts.refunds` | `null` | The refunds, before taxes; the sales account, netted with the sales, when null. |
| `accounts.fees` | `Expenses:PaymentFees` | The fees the processor kept. |
| `accounts.gift_cards` | `Liabilities:GiftCards` | The gift cards sold, owed until they are spent. |
| `accounts.difference` | `Assets:Suspense` | What the deposit and its activity disagree on, to look into. |
| `accounts.taxes` | `{}` | The account of each tax collected, by rate code; a tax without one stops the export. |

An account is made of segments separated by `:`, each a capital letter or a digit followed by letters, digits or `-`:
`4000` and `Income:Sales` are accounts. Beancount takes only the names under `Assets`, `Liabilities`, `Equity`, `Income`
and `Expenses`. An account the bundle refuses stops the build of the container.
