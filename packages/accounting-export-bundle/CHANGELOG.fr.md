<!-- phil-dev source-sha256=3243efbe9f6b4bbebdb1b3f2e0a5a6f52ee4926abbd30d323ae2fe6dc39333ce -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/accounting-export-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- Le paquet se nomme `phil/accounting-export-bundle`, sous l'espace de noms `Phil\AccountingExportBundle\` : il dépend
  de phil/commerce-bundle et c'est un bundle Symfony. Son squelette se nommait `phil/accounting-export`, jamais publié.
- `Payout` : un dépôt du processeur de paiement, son jour et son montant, avec l'`Activity` qu'il règle — ventes et
  remboursements avant leurs taxes, avec chaque taxe par code de taux, frais, cartes-cadeaux vendues — ; `expected()`,
  ce que l'activité totalise.
- `PayoutJournal` : une écriture équilibrée par versement — le dépôt, les ventes, les remboursements, chaque taxe nette
  de ses remboursements, les frais, les cartes-cadeaux, et l'écart entre le dépôt et son activité —, une ligne par
  compte, aucune à zéro.
- `ChartOfAccounts`, `Account`, `JournalEntry`, qui ne tient jamais une écriture déséquilibrée, et `Posting`.
- `AccountingExporter` : les écritures des versements d'une période, dans un format par son nom ; `PayoutSource`, que
  l'application implémente ; `JournalFormat`, avec `CsvJournalFormat`, désamorcé contre les formules,
  `BeancountJournalFormat` et `LedgerJournalFormat`.
- `ReceiptActivity` : un reçu de phil/commerce-bundle en vente, une note de crédit en remboursement.
- La commande `phil:accounting:export`.
- `AccountingExportExceptionInterface` et `InvalidEntry`.
- La configuration `source` et `accounts`.
- La cible de fuzz `accounting-csv`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
