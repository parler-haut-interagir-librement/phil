<!-- phil-dev source-sha256=1d758f1f41bce65c5d6d37c2998eb35aca8fd39245ab7b7fb00c465593b87620 -->
# Utilisation

## Les versements

L'application lit ses versements chez son processeur et donne chacun avec son activité, chaque montant positif :

```php
use Phil\AccountingExportBundle\Domain\ValueObject\Activity;
use Phil\AccountingExportBundle\Domain\ValueObject\Payout;
use Phil\Money\Currency;
use Phil\Money\Money;

$cad = Currency::of('CAD');
$payout = Payout::of('po_1QX', new DateTimeImmutable('2026-12-02'), Money::of(13_630, $cad), [
    Activity::sale('R-00000001', Money::of(10_000, $cad), ['GST' => Money::of(500, $cad), 'QST' => Money::of(998, $cad)]),
    Activity::refund('CN-00000001', Money::of(1_000, $cad), ['GST' => Money::of(50, $cad), 'QST' => Money::of(100, $cad)]),
    Activity::fee('fee_1QX', Money::of(368, $cad)),
    Activity::giftCardSold('GC-7', Money::of(2_500, $cad)),
]);
```

Un reçu de phil/commerce-bundle est une vente, une note de crédit un remboursement :

```php
use Phil\AccountingExportBundle\Infrastructure\Commerce\ReceiptActivity;

$activity = ReceiptActivity::of($receipt);
```

Son montant avant taxes est ce qui reste de son total — lignes, livraison, remises — une fois chaque taxe retirée,
celles que les prix comprenaient aussi.

Le jour d'un versement est écrit tel qu'il se lit dans le fuseau de sa date ; rien n'est converti. Donnez le jour du
relevé bancaire.

## L'écriture d'un versement

```php
$entry = $exporter->entryFor($payout);
```

| Compte | Montant |
|---|---|
| `Assets:Bank:Processor` | 136,30, le dépôt |
| `Income:Sales` | −90,00, les ventes moins les remboursements |
| `Liabilities:Taxes:GST` | −4,50 |
| `Liabilities:Taxes:QST` | −8,98 |
| `Expenses:PaymentFees` | 3,68 |
| `Liabilities:GiftCards` | −25,00 |
| `Assets:Suspense` | −11,50, ce sur quoi le dépôt et son activité ne s'accordent pas |

- **Un débit est positif, un crédit négatif**, comme les écrivent Beancount et Ledger ; les lignes totalisent zéro.
- **Une ligne par compte**, dans l'ordre du tableau, aucune à zéro : sans écart, aucune ligne vers `Assets:Suspense`.
- **Les remboursements compensent les ventes** à moins que `accounts.refunds` ne leur nomme un compte à eux ; chaque
  taxe est créditée nette de ses remboursements.

## Exporter une période

```php
$text = $exporter->export(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-31'), 'beancount');
```

```sh
bin/console phil:accounting:export 2026-12-01 2026-12-31 --format=csv > december.csv
```

La commande écrit les écritures seules sur sa sortie et ses erreurs sur la sortie d'erreur ; elle rend 1 quand une
écriture est refusée, 2 quand un jour n'est pas écrit `YYYY-MM-DD`. Elle donne à la source
ses deux jours à minuit UTC.

Une référence est unique dans un export : un versement donné deux fois est refusé. Deux exports dont les périodes se
chevauchent ne sont pas comparés.

### Les formats

| Nom | Ce qu'il écrit |
|---|---|
| `csv` | Une rangée par ligne d'écriture : `date,entry,account,debit,credit,currency,narration` ; une cellule qui commence comme une formule est écrite derrière un `'` |
| `beancount` | Une transaction par écriture, à ajouter à un grand livre dont les comptes sont ouverts ; sa métadonnée `entry` porte la référence du versement |
| `ledger` | Une transaction par écriture, pour Ledger et hledger ; son étiquette `entry` porte la référence du versement |
