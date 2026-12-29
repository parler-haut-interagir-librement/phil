<!-- phil-dev source-sha256=dd3a81abd1df0e893375c10dd9c0a5f3f30271121d2fd1effb58a2fde8abb483 -->
# Référence

## Domaine

| Classe | Rôle |
|---|---|
| `Domain\Model\Invoice` | Une facture de son brouillon à son dernier paiement : lignes, émission, paiements, escompte, annulation, relances, solde |
| `Domain\InvoiceStatus` | `Draft`, `Open`, `Paid`, `Void` |
| `Domain\ValueObject\InvoiceLine` | Une description, une quantité, un prix unitaire avant taxes, ses taux et, quand elle est vendue pour un autre, son bénéficiaire |
| `Domain\ValueObject\Beneficiary` | Pour qui une ligne est vendue et la règle convenue avec lui pour cette ligne |
| `Domain\ValueObject\Customer` | À qui une facture est adressée, copié sur elle |
| `Domain\ValueObject\Payment` | Un paiement reçu : référence, montant, jour, moyen |
| `Domain\ValueObject\PaymentTerms` | Les jours nets, et un escompte de règlement avec sa période |
| `Domain\ValueObject\ReminderPolicy` | Les jours de retard de chaque relance |
| `Domain\Repository\InvoiceRepository` | Où les factures sont gardées |
| `Domain\Exception\InvoicingExceptionInterface` | Chaque exception du bundle |
| `Domain\Exception\InvalidInvoice` | Une valeur refusée, ou un changement que l'état d'une facture ne permet pas |
| `Domain\Exception\InvoiceNotFound` | Aucune facture n'a cet identifiant |
| `Domain\Exception\InvoiceBusy` | La base a abandonné un changement au profit d'autres, chaque fois : rien n'a changé |
| `Domain\Exception\InvoiceNotSent` | Un expéditeur n'a pas pu envoyer, ou aucun n'est configuré |

## Application

| Classe | Rôle |
|---|---|
| `Application\InvoiceDesk` | Rédige, émet, envoie, note les paiements, annule, relance et oublie un client ; service public |
| `Application\ReminderRun` | Les factures qu'une exécution a relancées, et celles qui ont échoué |
| `Application\Port\InvoiceNumbers` | Le numéro suivant de la série, dans la transaction |
| `Application\Port\InvoiceSender` | Envoie factures et relances ; celui de l'application |
| `Application\Port\InvoiceTransactions` | Exécute un changement dans une transaction du stockage, de nouveau quand le stockage l'abandonne |

## Infrastructure

| Classe | Rôle |
|---|---|
| `Infrastructure\Commerce\InvoiceDocumentTypes` | Déclare la série `invoice` au registre des documents |
| `Infrastructure\Commerce\RegisterInvoiceNumbers` | Les numéros du registre des documents |
| `Infrastructure\Doctrine\DbalInvoiceRepository` | Les factures dans `phil_invoicing_invoices` |
| `Infrastructure\Doctrine\DbalTransactions` | Une transaction de la connexion DBAL |
| `Infrastructure\Doctrine\InvoicingTables` | La table, ajoutée à un schéma |
| `Infrastructure\Doctrine\InvoicingSchemaListener` | Ajoute la table au schéma que génère l'ORM |
| `Infrastructure\Memory\InMemoryInvoiceRepository` | Les factures en mémoire |
| `Infrastructure\Memory\SequentialInvoiceNumbers` | Des numéros comptés en mémoire |
| `Infrastructure\Memory\ImmediateTransactions` | Exécute chaque changement tout de suite |
| `Infrastructure\Storage\InvoiceDocument` | Une facture en un document JSON, lu strictement |
| `Infrastructure\Privacy\InvoicingPrivacy` | Les factures dans les demandes d'accès et d'effacement de phil/privacy-bundle |
| `Infrastructure\Console\RemindCommand` | `phil:invoicing:remind` |
| `PhilInvoicingBundle` | Le bundle et sa configuration `phil_invoicing` |
