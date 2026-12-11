# Configuration

The bundle's configuration lives under `phil_invoicing`:

```yaml
# config/packages/phil_invoicing.yaml
phil_invoicing:
    store: doctrine
    connection: default
    number_prefix: 'INV-'
    number_digits: 8
    terms:
        net_days: 30
        discount_percent: '2'
        discount_days: 10
    reminder_days: [1, 7, 30]
    sender: App\Invoicing\MailedInvoices
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where invoices are kept and numbered: `doctrine`, or `memory` for tests, numbered from 1 in memory. |
| `connection` | `default` | The Doctrine DBAL connection of the table: the one of the entity manager of phil/commerce-bundle, so that an invoice and its number are saved in one transaction. |
| `number_prefix` | `INV-` | Printed before each number; up to 16 visible ASCII characters, distinct from the prefixes of the other document types. |
| `number_digits` | `8` | The sequence is padded with zeros to this many digits, 1 to 18: `INV-00000001`. |
| `terms.net_days` | `30` | The days from the issue to the due date, 0 to 365. |
| `terms.discount_percent` | `null` | The early payment discount as a decimal percentage, `'2'` for 2 %; none when null. |
| `terms.discount_days` | `0` | The days from the issue during which the discount is earned, fewer than `net_days`. |
| `reminder_days` | `[1, 7, 30]` | The days past the due date of each reminder, each above the one before, 1 to 365; `[]` sends none. |
| `sender` | `null` | The service, an `InvoiceSender`, that sends invoices and reminders; `send()` and the reminders throw `InvoiceNotSent` until it is named. |

Terms, reminder days or a prefix the bundle refuses stop the build of the container, never the first invoice.
