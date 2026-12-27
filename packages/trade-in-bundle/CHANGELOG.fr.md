<!-- phil-dev source-sha256=a71286d161269f8740c677a94afcbeb5cc5d1ea77ff9775ae0831efd21734750 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/trade-in-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Sécurité

- Demande `phil/commerce-stored-value-bundle` 0.4, et n'accepte plus les versions antérieures, où, sur MySQL et
  MariaDB, `ann` dépensait le crédit en magasin de `Ann`. Exécutez sa migration sur MySQL et MariaDB.

## 0.1.3-alpha - 2026-12-26

### Sécurité

- Exige `phil/commerce-stored-value-bundle` 0.3.1-alpha, sa dernière version de sécurité ; les versions antérieures, qui
  émettaient les cartes-cadeaux d'une commande dont l'argent n'était pas encaissé, ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-22

### Modifié

- Exige `phil/commerce-stored-value-bundle` 0.3, la version mineure publiée le 2026-12-18, et aucune plus ancienne.

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-stored-value-bundle` 0.2.5-alpha, sa dernière version de sécurité ; les versions antérieures ne
  sont plus acceptées.
- Exige `phil/commerce-stored-value-bundle` 0.2.6-alpha, sa dernière version de sécurité ; les versions antérieures ne
  sont plus acceptées.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `TradeIn` : offerte pour un vendeur dans une devise, de 1 à 200 lignes, valide jusqu'à un moment ; inspectée ligne
  par ligne, de nouveau tant qu'elle n'est ni payée ni refusée ; son offre en argent et en crédit ; payée en crédit, ou
  en argent à un vendeur dont l'identité a été vérifiée ; refusée avec une raison. Une reprise dont rien n'est accepté
  est refusée, jamais payée.
- `TradeInLine`, `Item` et `Inspection` ; `Condition`, de `New` à `Poor` ; `TradeInStatus`, `PayoutMethod` et
  `IdentityPolicy`.
- `BuylistPrice`, un prix en argent au-dessus de zéro par article et par état avec une limite d'unités facultative ;
  `CreditBonus`, de 0 à 100 % au centième, arrondie vers le bas ; `Offer` ; `SellerIdentity`.
- `Buylist` : fixer, lire et retirer les prix, et l'offre d'une unité.
- `TradeInDesk` : des offres d'après la liste de rachat, des inspections qui gardent le prix offert tant que l'offre
  est valide et ne paient jamais plus que l'offre pour un autre état, des paiements en crédit ou en argent, des refus,
  chaque changement dans une transaction.
- `PurchaseRegister` : les reprises payées d'une période dont l'identité du vendeur a été vérifiée.
- `CreditPayout`, avec `StoreCreditPayout` sur phil/commerce-stored-value-bundle sous la clé `trade-in:<id>` ;
  `TradedInStock`, que l'application implémente ; `TradeInTransactions`, avec `DbalTransactions` et
  `ImmediateTransactions`.
- `TradeInRepository` et `BuylistRepository`, avec `DbalTradeInRepository` et `DbalBuylistRepository` sur les tables
  `phil_trade_in_trade_ins` et `phil_trade_in_buylist`, ajoutées au schéma que l'ORM génère par
  `TradeInSchemaListener`, et leurs jumeaux en mémoire ; `TradeInDocument`, le JSON d'une reprise stockée, lu
  strictement.
- `TradeInExceptionInterface`, `InvalidTradeIn` et `TradeInNotFound`.
- La configuration `store`, `connection`, `credit_bonus_percent`, `quote_validity_days`, `identity_required` et
  `stock`.
- La cible de fuzz `trade-in-document`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
