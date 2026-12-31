<!-- phil-dev source-sha256=dbfa5d6916498c3262cb8616c6846e435e1a580e10a9fccf2e604577baa1bec1 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/accounting-export-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.5-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

## 0.1.4-alpha - 2026-12-29

### Sécurité

- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- `JournalEntry::of()` refuse une référence vide ou qui contient un caractère de contrôle : un saut de ligne aurait
  cassé les journaux Ledger et Beancount.

### Corrigé

- Un versement donné deux fois par sa source est refusé, avec sa référence : il était écrit deux fois.
- Les journaux Ledger et Beancount écrivent la référence de chaque écriture, en métadonnée `entry`. Le texte exporté
  change : un import qui le compare voit une ligne de plus par écriture.

## 0.1.3-alpha - 2026-12-26

### Sécurité

- Une cellule CSV qui commence par un saut de ligne, ou par l'un des signes `=`, `+`, `-` et `@` en pleine largeur,
  que certains tableurs lisent comme ceux de l'ASCII, est écrite après une apostrophe elle aussi : elle pouvait
  s'exécuter comme une formule.

### Modifié

- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.

## 0.1.2-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd-bundle` 0.5 et `phil/ddd` 0.1, le vocabulaire commun des bundles qui ont une couche Domain.
  `InvalidEntry` implémente `Phil\Ddd\Exception\DomainError` : une application l'attrape avec les autres erreurs du
  domaine d'un seul `catch`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.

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
