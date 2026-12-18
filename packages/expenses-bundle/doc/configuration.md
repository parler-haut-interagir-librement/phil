# Configuration

The bundle's configuration lives under `phil_expenses`:

```yaml
# config/packages/phil_expenses.yaml
phil_expenses:
    currency: CAD
    policy: |
        Claim within 60 days of the expense. Keep every receipt above 25 $.
        Travel by car is reimbursed at 0.70 $ a kilometre.
    receipt_required_above: '25.00'
    second_approval_above: '1000.00'
    mileage:
        rate: '0.70'
        unit: km
    taxes:
        GST: '5'
        QST: '9.975'
    categories:
        meals:
            label: Meals
            account: '5100'
            taxes: [GST, QST]
            limit: '80.00'
        travel:
            label: Travel
            account: '5200'
        office:
            label: Office supplies
            account: '5300'
            taxes: [GST, QST]
    repeat_batch: 500
```

Amounts are decimals of the currency, quoted: YAML reads `25.10` as a float, which the bundle refuses.

| Option | Default | What it does |
|---|---|---|
| `currency` | required | The ISO 4217 code of every claim, in capitals. |
| `policy` | required | The text of the policy, shown to every requester before they submit; a claim keeps its SHA-256. |
| `receipt_required_above` | `'0'` | A line above this amount needs a receipt; `null`: none does. Mileage never does. |
| `second_approval_above` | `null` | A claim above this total needs a second approval, by another person; `null`: never. |
| `mileage.rate` | none | The rate by unit of distance, two decimal places finer than the currency at most; no mileage without it. |
| `mileage.unit` | `km` | `km` or `mi`. |
| `taxes` | `{}` | The recoverable taxes the categories name, by code such as `GST`, each with its rate as a percentage such as `9.975`. |
| `categories` | required | The kinds of expense the policy accepts, by code: 1 to 64 lowercase letters, digits, `.`, `_` or `-`. |
| `repeat_batch` | `500` | How many repeating claims one run of the daily command drafts at most, 1 to 10,000. |

Each category:

| Option | Default | What it does |
|---|---|---|
| `label` | required | Its name, 1 to 255 characters, as a requester reads it. |
| `account` | `null` | The account of the chart of accounts it is booked to: 1 to 32 letters, digits, `.`, `_` or `-`. |
| `taxes` | `[]` | The codes of the taxes its amounts include that the organization recovers. |
| `limit` | `null` | The most one line of it may claim; no limit when `null`. |

A wrong policy — an unknown currency, an amount finer than the currency, a tax without a rate — fails when the
container is built.
