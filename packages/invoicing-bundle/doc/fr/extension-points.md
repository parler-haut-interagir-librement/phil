<!-- phil-dev source-sha256=2e21657b0eae53dc0e624af7cc0ad4676c01b5a0684d8111c76a32c187723eb3 -->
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

## `InvoiceRepository`

Quatre de ses méthodes tiennent ce que promet `InvoiceDesk` :

- `findForChange()` verrouille la facture en écriture jusqu'à la fin de la transaction, `SELECT … FOR UPDATE` en SQL :
  sans ce verrou, un de deux paiements reçus en même temps est perdu.
- `overdue()` donne les factures qui suivent celle qu'on lui donne, par échéance puis par identifiant, pour qu'une
  exécution des relances les lise toutes, une page après l'autre.
- `ofCustomer()` compare la référence octet par octet.
- `remove()` supprime un brouillon, pour une demande d'effacement ; sans facture de cet identifiant, elle ne fait rien.

L'`InvoiceTransactions` de votre stockage peut relancer un changement que le stockage abandonne : le changement relit la
facture et n'envoie rien.
