<!-- phil-dev source-sha256=3ee63f582350ec02a0f23780b1ad6f0ec9209a12a64d1de8ea1f120fdb31de8e -->
# Référence

## Domaine

| Type | Rôle |
|---|---|
| `Domain\ValueObject\Payout` | Un dépôt du processeur, avec l'activité qu'il règle |
| `Domain\ValueObject\Activity` | Une vente, un remboursement, des frais ou une carte-cadeau vendue, ses montants positifs |
| `Domain\ActivityKind` | `Sale`, `Refund`, `Fee`, `GiftCardSold` |
| `Domain\ValueObject\ChartOfAccounts` | Où chaque partie d'un versement est inscrite |
| `Domain\ValueObject\Account` | Un compte du grand livre |
| `Domain\ValueObject\JournalEntry` | Un jour, une référence, un libellé et des lignes qui s'équilibrent |
| `Domain\ValueObject\Posting` | Un compte et un montant, un débit quand il est positif |
| `Domain\Service\PayoutJournal` | Écrit un versement en une écriture équilibrée |
| `Domain\Exception\AccountingExportExceptionInterface` | Chaque exception du bundle |
| `Domain\Exception\InvalidEntry` | Une valeur refusée : un compte, un versement, une taxe sans compte, une écriture déséquilibrée |

## Application

| Type | Rôle |
|---|---|
| `Application\AccountingExporter` | Les écritures d'une période, dans un format ; service public une fois une source nommée |
| `Application\Port\PayoutSource` | Les versements d'une période ; celui de l'application |
| `Application\Contract\JournalFormat` | Une façon d'écrire les écritures |

## Infrastructure

| Type | Rôle |
|---|---|
| `Infrastructure\Format\CsvJournalFormat` | `csv` |
| `Infrastructure\Format\BeancountJournalFormat` | `beancount` |
| `Infrastructure\Format\LedgerJournalFormat` | `ledger` |
| `Infrastructure\Commerce\ReceiptActivity` | Un reçu ou une note de crédit de phil/commerce-bundle en activité |
| `Infrastructure\Console\ExportCommand` | `phil:accounting:export` |
| `PhilAccountingExportBundle` | Le bundle et sa configuration `phil_accounting_export` |
