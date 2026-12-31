<!-- phil-dev source-sha256=7312405a5c8d611ebd90cc109472f5f99438f80bbd4eac56d4733e4648e8616e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-wholesale-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Modifié

- Exige `phil/commerce-bundle` 0.8.1, dont il implémente les ports `SmallestQuantity` et `AllowedQuantities` : une
  commande rapide dit le minimum, le maximum et l'incrément d'une règle dans son aperçu.
- `QuantityRefused` implémente `QuantityRefusal` du noyau, à quoi les autres modules la reconnaissent.
- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.

### Corrigé

- La page d'un produit qui a une quantité minimale répondait par une erreur dans `phil/commerce-storefront-bundle`, qui
  demandait le prix d'une seule unité : `SmallestAllowedQuantity` dit aux pages la plus petite quantité permise. Mettez
  aussi la boutique à jour, en 0.4.1.
- Une commande rapide de `phil/commerce-quick-order-bundle` s'arrêtait sur une quantité qu'une règle refuse : mettez-le
  aussi à jour, en 0.2.1.
- Le nom d'un groupe de clients de plus de 255 caractères est refusé : il atteignait la colonne, que la base refusait
  par une erreur, ou que MySQL coupait sans rien dire hors de son mode strict.
- Le nom d'un acheteur dans un groupe est compté en caractères, comme la colonne le compte : 200 lettres accentuées
  étaient refusées.

## 0.3.0-alpha - 2026-12-29

### Sécurité

- **Migration.** Sur MySQL et MariaDB, `ann` n'achète plus sur le crédit de `Ann`, ni aux prix de son groupe, et ne
  voit plus ses créances : `BinaryKeysListener` donne à `buyer` et à `order_number` la collation `utf8mb4_bin`, et le
  dépôt distingue deux acheteurs qui ne diffèrent que par une espace finale. Voir [Mise à niveau vers la
  0.3](doc/fr/installation.md#mise-à-niveau-vers-la-03).
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-logistics-bundle` avant la 0.7 : sur MySQL et MariaDB, les réservations et les envois de la
  commande `A-1` étaient pris pour ceux de `a-1`. Exécutez sa migration sur MySQL et MariaDB.

### Modifié

- Demande `doctrine/dbal` 4.6 par son nom, qui venait jusqu'ici avec l'ORM.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.2.1-alpha - 2026-12-26

### Modifié

- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.2.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/commerce-logistics-bundle` 0.6, la version mineure qui sort avec lui,
  et aucune plus ancienne.

## 0.1.6-alpha - 2026-12-16

### Modifié

- Exige `phil/ddd-bundle` 0.4 et `phil/money` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus
  ancienne.
- Les dépendances de développement prennent `phil/commerce-logistics-bundle` 0.5, la version mineure publiée le
  2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `symfony/validator` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/validator` `CVE-2026-151738` (élevé).
- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.5-alpha - 2026-12-08

### Sécurité

- Exige `phil/commerce-bundle` 0.5.5-alpha, dont le webhook de paiement refuse un corps annoncé trop long avant de le
  lire, et dont les messages ne copient plus l'adresse d'un client ; les versions antérieures ne sont plus acceptées.

## 0.1.4-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.4-alpha, qui borne le corps d'un webhook de paiement qu'il lit avant que la
  passerelle ne le vérifie, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour s'installer à côté des identifiants
  typés dans les contrôleurs et le Serializer.

## 0.1.2-alpha - 2026-11-25

### Ajouté

- `CreditShipmentAuthorization` : avec `phil/commerce-logistics-bundle`, une commande dont l'acheteur — son client — a
  un compte de crédit actif dans sa devise, dont le crédit disponible couvre ce qui reste à payer, peut partir avant
  d'être payée ; enregistrée comme une autorisation de la logistique, et seulement une réponse : l'achat est dû une fois
  que `CreditSales::charge()` le porte au compte.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Exige la dernière mineure de chaque dépendance (`doctrine/orm` 3.8), et de chaque dépendance de développement
  (`doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

### Corrigé

- Il exige `phil/commerce-bundle` 0.4, la version publiée le 2026-11-20, à côté de laquelle son exigence de 0.2 ou 0.3
  l'empêchait de s'installer.

### Modifié

- Il exige `phil/commerce-bundle` 0.5, la mineure publiée le soir même.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `CustomerGroup` et `Membership`, `WholesaleRefused` ; `CustomerGroups` ; `GroupPrices`, le `UnitPriceResolver` du
  noyau, interrogé après les listes de prix du catalogue.
- Les règles de quantité : `QuantityRule`, un minimum, un maximum et un incrément par UGS pour tous les groupes ou pour
  un seul, `QuantityBreach`, `QuantityRuleRepository` et `QuantityRules` ; la contrainte `AllowedQuantity` du
  Validator sur un `RequestedQuantity`, avec `AllowedQuantityValidator` et ses messages en anglais et en français dans
  `translations/` ; `QuantityGuard`, le `UnitPriceResolver` du noyau interrogé avant chaque prix, qui refuse avec
  `QuantityRefused` une ligne que sa règle ne permet pas ; le bundle exige `symfony/validator`.
- Les ventes à crédit : `CreditAccount`, `Receivable`, `CreditRepository`, `CreditSales`, et `AccountGateway`, la
  `PaymentGateway` du noyau pour `on_account`, dont `refund()` garde sur la créance ce que l'acheteur a déjà payé d'un
  montant remboursé ; le bundle exige `symfony/uid`. Un remboursement d'un achat au compte au-delà de ce qui est dû est
  à rendre à l'acheteur : `Receivable::refundDue()`, `refund()` et `settleRefund()`, et sa colonne `refund_due` ;
  `CreditSales::refundsDue()` l'énumère et `CreditSales::settleRefund()` l'inscrit comme rendu.
- `CustomerGroupRepository` et `DoctrineWholesaleRepository`, qui stocke aussi les règles de quantité.
- `PhilCommerceWholesaleBundle`, alias d'extension `phil_commerce_wholesale`, qui refuse de se charger sans
  `PhilCommerceBundle`.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, ses valeurs par défaut n'exigeant aucun fichier de
  configuration.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README ; le guide d'installation énumère
  `ext-mbstring` parmi les prérequis.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
- Les remboursements sous une clé d'idempotence, celle de `PaymentGateway::refund()` du noyau : `AccountGateway`
  inscrit le remboursement sur le paiement sous sa clé avant de créditer la créance, pour qu'un remboursement demandé de
  nouveau ne crédite rien de plus.
