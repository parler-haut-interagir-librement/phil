<!-- phil-dev source-sha256=83ead826ed4eac74fa680d11f17a8d8340c4296564a54d53b7a8135ac296f4fd -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Envoyer les factures et les relances | Implémentez `Phil\InvoicingBundle\Application\Port\InvoiceSender` et nommez-le dans `sender` |
| Numéroter autrement les factures | Créez un alias de `Phil\InvoicingBundle\Application\Port\InvoiceNumbers` vers votre propre service |
| Garder les factures ailleurs | Créez un alias de `Phil\InvoicingBundle\Domain\Repository\InvoiceRepository` vers votre propre service, avec un `InvoiceTransactions` de son stockage |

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

L'étape d'une relance, à partir de 1, permet d'en durcir le ton. L'expéditeur reçoit la facture telle quelle ; il écrit
le PDF et le courriel dans les mots et les gabarits de l'application.

## `InvoiceNumbers`

Les numéros du stockage `doctrine` viennent du registre des documents de phil/commerce-bundle, série `invoice`, que
`InvoiceDocumentTypes` déclare avec l'étiquette `phil_commerce.document_types`. Un numéro à vous est pris dans la
transaction qui enregistre la facture, et rendu si elle est annulée.
