<!-- phil-dev source-sha256=3b76b7328c670c5d5049148b1263188e06f0d5e24b0aaa5a19c9ca4cac639312 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/product-bundles` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Sécurité

- Refuse `phil/commerce-logistics-bundle` avant la 0.7 : sur MySQL et MariaDB, les réservations et les envois de la
  commande `A-1` étaient pris pour ceux de `a-1`. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-catalog-bundle` avant la 0.4 : sur MySQL et MariaDB, l'exemplaire communautaire de `Ann` était
  pris pour celui de `ann`. Exécutez sa migration sur MySQL et MariaDB.

## 0.1.1-alpha - 2026-12-22

### Modifié

- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `ProductBundle` : une UGS propre sur 1 à 50 `BundleComponent`, chaque UGS une seule fois avec ses unités par
  ensemble, jamais l'ensemble lui-même ; `BundleKind::Assembled`, taxé comme un seul produit, ou
  `BundleKind::Collection`, taxé composant par composant ; stocké par `toArray()` et relu par `fromArray()`, qui refuse
  une ligne mal formée.
- `PricePolicy` : un prix fixe supérieur à zéro, ou les prix des composants moins un `Rate` de phil/pricing de 0 à
  99,9999 %, arrondi par un `\RoundingMode` nommé.
- `BundlePricing` et `BundleQuote` : la valeur des composants, le prix, l'économie, et le prix réparti entre les
  composants selon leurs valeurs avec `Money::allocate()`, selon la quantité quand tous sont gratuits ; `PriceUnknown`
  quand un composant n'a pas de prix dans la devise de l'ensemble.
- `BundleAvailability` et `BundleStock` : les ensembles qui peuvent être vendus, fixés par le composant le plus rare,
  jamais sous zéro.
- `ComposedCost`, `BundleCost` et `BundleMargin` : le coût d'un ensemble composé des coûts unitaires de ses composants,
  inconnu quand l'un est inconnu, et la marge avec son taux sur le prix.
- `Bundles` : le prix, le stock, le coût et la marge d'un ensemble par UGS, et `sell()`, qui refuse une vente au-delà du
  stock avec `SaleRefused`, sauf en commande en souffrance.
- `SoldBundle` : la vente figée sur sa ligne de commande — le prix unitaire, la part et le coût unitaire de chaque
  composant, les quantités —, son `StockDraw` par composant, et `refund()` d'ensembles entiers seulement, qui donne le
  montant, ses parts, les unités à remettre en stock et la ligne après ; `ReturnRefused` au-delà de ce qui reste. Stocké
  et relu, en refusant des parts dont la somme n'égale pas le prix unitaire.
- `Cooperative\CooperativeBundle` : un ensemble partagé par 2 à 50 vendeurs avec des poids relatifs, approuvé par
  chacun, verrouillé par la première approbation, avec la part d'un organisme de bienfaisance prise en premier ;
  `shares()` d'un revenu dont la somme lui est égale à l'unité près, une fois que chaque participant a approuvé ; stocké
  et relu.
- Les ports `Contract\BundleRepository`, `ComponentPrices`, `ComponentStock` et `ComponentCosts`, et
  `Memory\InMemoryBundles`.
- La cible de fuzz `product-bundles-stored` sur les trois lignes stockées, et le banc d'essai `BundleBench`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
