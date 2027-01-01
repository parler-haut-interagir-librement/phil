<!-- phil-dev source-sha256=291ffcefced9b264c689a5e2767c5db8e687cee54d0ff78e7265e7967963fb87 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-reports-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.6-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.
- Accepte `phil/commerce-pos-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.

## 0.2.5-alpha - 2026-12-29

### Sécurité

- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-pos-bundle` avant la 0.6 : sur MySQL et MariaDB, le NIP de `Ann` ouvrait la caisse à `ann`.
  Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-logistics-bundle` avant la 0.7 : sur MySQL et MariaDB, les réservations et les envois de la
  commande `A-1` étaient pris pour ceux de `a-1`. Exécutez sa migration sur MySQL et MariaDB.

### Modifié

- Les dépendances de développement prennent `phil/commerce-pos-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.2.4-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/commerce-pos-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.
- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.

### Sécurité

- Exige `phil/reporting-bundle` 0.4.5-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.3-alpha - 2026-12-22

### Sécurité

- Exige `phil/reporting-bundle` 0.4.4-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.2-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd-bundle` 0.5 et `phil/ddd` 0.1, le vocabulaire commun des bundles qui ont une couche Domain.
  `InvalidFigure` implémente `Phil\Ddd\Exception\DomainError` : une application l'attrape avec les autres erreurs du
  domaine d'un seul `catch`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/commerce-logistics-bundle` 0.6, la version mineure qui sort avec lui,
  et aucune plus ancienne.
- Les dépendances de développement prennent `phil/commerce-pos-bundle` 0.4, la version mineure qui sort avec lui, et
  aucune plus ancienne.

### Sécurité

- Exige `phil/reporting-bundle` 0.4.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/commerce-pos-bundle` 0.3, la version mineure publiée le 2026-12-15, et
  aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/reporting-bundle` 0.4.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.0-alpha - 2026-12-15

### Ajouté

- Le rapport `commerce_products_added` : les UGS dont la fiche du catalogue a été créée pendant la période, son premier
  et son dernier jour compris, à part du stock en main à sa clôture.
- Le port `AddedProducts`, son objet-valeur `AddedProduct` et son adaptateur en mémoire `InMemoryAddedProducts`, la
  valeur par défaut tant que l'application ne date pas les produits qu'elle ajoute.

### Modifié

- Accepte `phil/money` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.7-alpha et `phil/reporting-bundle` 0.4.1-alpha, leurs versions de sécurité ; les
  versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/commerce-bundle` 0.5.5-alpha, dont le webhook de paiement refuse un corps annoncé trop long avant de le
  lire, et dont les messages ne copient plus l'adresse d'un client ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/reporting-bundle` 0.3, la mineure publiée le 2026-12-01 : la 0.2.0-alpha et les précédentes, qui
  acceptaient un EasyAdmin exposé à GHSA-f7rw-7wx5-3c54 et un `symfony/ux-live-component` vulnérable jusqu'à la
  0.2.1-alpha, ne sont plus acceptées.
- Exige `phil/commerce-bundle` 0.5.4-alpha, qui borne le corps d'un webhook de paiement lu avant que la passerelle le
  vérifie, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- Les ports `SoldLines`, `ReturnedLines`, `StockFigures` et `StockedSkus`, et les objets-valeurs `SoldLine`,
  `ReturnedLine`, `StockFigure` et `StockedSku`, chacun borné, avec `InvalidFigure`.
- `SellThrough::ppm()` : les unités vendues × 1 000 000 / (stock de départ + unités reçues), une moitié arrondie vers le
  haut, nul sans rien à vendre ; `Dormancy` : le stock dormant après un nombre de jours sans vente, 90 par défaut,
  compté d'après l'horloge.
- `SalesLedger` et `SalesTotals` : les lignes vendues et retournées dans une période, totalisées par produit, catégorie,
  canal, emplacement ou caissier et par devise avec `phil/money`, 50 000 totaux au plus.
- Les rapports `commerce_sales`, `commerce_sell_through` et `commerce_dead_stock`, étiquetés parmi les rapports de
  `phil/reporting-bundle`, avec les paramètres `by` et `days`.
- `PosSoldLines`, les lignes vendues au point de vente, lues des sessions de caisse fermées dans la période et des
  commandes du noyau du commerce ; `LogisticsStockFigures`, les chiffres de stock lus du journal de stock du module de
  logistique.
- Les adaptateurs en mémoire des quatre ports, et `PortsPass`, qui donne un alias à chaque port que l'application laisse
  tel quel.
- L'option `dead_stock_days`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- La recette Flex, dans `recipe/0.1`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
