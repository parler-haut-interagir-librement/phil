# Reference

## Domain

| Class | Role |
|---|---|
| `Domain\Model\Invoice` | An invoice from its draft to its last payment: lines, issue, payments, discount, void, reminders, balance |
| `Domain\InvoiceStatus` | `Draft`, `Open`, `Paid`, `Void` |
| `Domain\ValueObject\InvoiceLine` | A description, a quantity, a unit price before taxes, its rates and, when sold for someone else, its beneficiary |
| `Domain\ValueObject\Beneficiary` | Who a line is sold for and the rule agreed with them for that line |
| `Domain\ValueObject\Customer` | Who an invoice is addressed to, copied onto it |
| `Domain\ValueObject\Payment` | A payment received: reference, amount, day, method |
| `Domain\ValueObject\PaymentTerms` | Net days, and an early payment discount with its period |
| `Domain\ValueObject\ReminderPolicy` | The days past due of each reminder |
| `Domain\Repository\InvoiceRepository` | Where invoices are kept |
| `Domain\Exception\InvoicingExceptionInterface` | Every exception of the bundle |
| `Domain\Exception\InvalidInvoice` | A value refused, or a change the state of an invoice does not allow |
| `Domain\Exception\InvoiceNotFound` | No invoice has the identifier |
| `Domain\Exception\InvoiceBusy` | The database gave a change up for others, each time: nothing was changed |
| `Domain\Exception\InvoiceNotSent` | A sender could not send, or none is configured |

## Application

| Class | Role |
|---|---|
| `Application\InvoiceDesk` | Drafts, issues, sends, records payments, voids, reminds and forgets a customer; service, public |
| `Application\ReminderRun` | The invoices a run reminded of, and those that failed |
| `Application\Port\InvoiceNumbers` | The next number of the series, inside the transaction |
| `Application\Port\InvoiceSender` | Sends invoices and reminders; the application's |
| `Application\Port\InvoiceTransactions` | Runs a change in one transaction of the store, again when the store gives it up |

## Infrastructure

| Class | Role |
|---|---|
| `Infrastructure\Commerce\InvoiceDocumentTypes` | Declares the series `invoice` to the document register |
| `Infrastructure\Commerce\RegisterInvoiceNumbers` | The numbers from the document register |
| `Infrastructure\Doctrine\DbalInvoiceRepository` | The invoices in `phil_invoicing_invoices` |
| `Infrastructure\Doctrine\DbalTransactions` | A transaction of the DBAL connection |
| `Infrastructure\Doctrine\InvoicingTables` | The table, added to a schema |
| `Infrastructure\Doctrine\InvoicingSchemaListener` | Adds the table to the schema the ORM generates |
| `Infrastructure\Memory\InMemoryInvoiceRepository` | The invoices in memory |
| `Infrastructure\Memory\SequentialInvoiceNumbers` | Numbers counted in memory |
| `Infrastructure\Memory\ImmediateTransactions` | Runs each change at once |
| `Infrastructure\Storage\InvoiceDocument` | An invoice as one JSON document, read strictly |
| `Infrastructure\Privacy\InvoicingPrivacy` | The invoices in the access and erasure requests of phil/privacy-bundle |
| `Infrastructure\Console\RemindCommand` | `phil:invoicing:remind` |
| `PhilInvoicingBundle` | The bundle and its configuration `phil_invoicing` |
