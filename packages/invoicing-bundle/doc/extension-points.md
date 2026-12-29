# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Send invoices and reminders | Implement `Phil\InvoicingBundle\Application\Port\InvoiceSender` and name it in `sender` |
| Number invoices another way | Alias `Phil\InvoicingBundle\Application\Port\InvoiceNumbers` to your own service |
| Keep invoices elsewhere | Alias `Phil\InvoicingBundle\Domain\Repository\InvoiceRepository` to your own service, with an `InvoiceTransactions` of its store |

## `InvoiceSender`

```php
use Phil\InvoicingBundle\Application\Port\InvoiceSender;
use Phil\InvoicingBundle\Domain\Exception\InvoiceNotSent;
use Phil\InvoicingBundle\Domain\Model\Invoice;

final class MailedInvoices implements InvoiceSender
{
    public function send(Invoice $invoice): void
    {
        // The invoice's email, with its PDF, to $invoice->customer->email.
    }

    public function remind(Invoice $invoice, int $step): void
    {
        // Throw InvoiceNotSent when the email cannot go: the next run tries again.
    }
}
```

A reminder's step, from 1, lets its wording grow firmer. The sender receives the invoice as it is; it writes the PDF
and the email in the application's own words and templates.

## `InvoiceNumbers`

The numbers of the `doctrine` store come from the document register of phil/commerce-bundle, series `invoice`, which
`InvoiceDocumentTypes` declares with the tag `phil_commerce.document_types`. A number of your own is taken inside the
transaction that saves the invoice, and given back if it rolls back.

## `InvoiceRepository`

Four of its methods hold what `InvoiceDesk` promises:

- `findForChange()` locks the invoice for writing until the transaction ends, `SELECT … FOR UPDATE` in SQL: without the
  lock, one of two payments received at once is lost.
- `overdue()` gives the invoices that follow the one it is given, by due date then identifier, so that a reminder run
  reads them all, a page after the other.
- `ofCustomer()` compares the reference byte by byte.
- `remove()` deletes a draft, for an erasure request; it does nothing without an invoice of that identifier.

An `InvoiceTransactions` of your store may run a change again when the store gives it up: the change reads the invoice
anew and sends nothing.
