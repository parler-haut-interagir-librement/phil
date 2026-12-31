<!-- phil-dev source-sha256=a0809992d43d72a35e50ead9ebc6ff521a8cef72f0c5447183775c9a84a81dbf -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-consignment-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.1-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.
- Les dépendances de développement prennent `phil/commerce-returns-bundle` 0.7, sa dernière version de sécurité, et
  aucune antérieure.
- Refuse `phil/commerce-returns-bundle` avant la 0.7, sa dernière version de sécurité, quand il est installé.

## 0.5.0-alpha - 2026-12-29

### Sécurité

- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-returns-bundle` avant la 0.6 : sur MySQL et MariaDB, les retours de la commande `A-1`
  comptaient contre la commande `a-1`. Exécutez sa migration sur MySQL et MariaDB.
- Demande `phil/commerce-logistics-bundle` 0.7, et n'accepte plus les versions antérieures, où, sur MySQL et MariaDB,
  les réservations et les envois de la commande `A-1` étaient pris pour ceux de `a-1`. Exécutez sa migration sur MySQL
  et MariaDB.

### Modifié

- **Rupture.** La part d'un déposant, et la marge d'une vente qu'écrit `ShippedOrders`, se calculent sur le prix payé de
  la ligne, options, promotions et rabais compris, avant la taxe ajoutée : elles se calculaient sur le prix unitaire
  d'avant. Les ventes déjà écrites gardent leurs montants. Payez d'abord ce qui est dû si l'ancienne part a été promise.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- Testé avec `phil/invoicing-bundle` 0.3 ; le pont fonctionne toujours avec la 0.2.

## 0.4.0-alpha - 2026-12-26

### Modifié

- **Rupture.** Deux tables s'ajoutent, `phil_commerce_consignment_payout_lock` et `phil_commerce_consignment_receipt` :
  écrivez leur migration, et remplissez la seconde à partir des écritures du grand livre, comme le montre
  [Mise à niveau depuis la 0.3](doc/fr/installation.md#mise-à-niveau-depuis-la-03).
- **Rupture.** Une réception s'écrit une fois à un emplacement : une seconde de la même référence est refusée par
  `ConsignmentRefused`. Une application qui reçoit plusieurs livraisons sous une même référence donne une clé à chacune,
  le nouveau dernier argument de `Receipt::of()`.
- **Rupture.** Le port `LedgerRepository` gagne `hasReceipt()` et `addReceipt()`, et `ConsignorRepository` gagne
  `lockPayouts()`. Une application qui a son propre adaptateur garde unique la clé d'une réception à son emplacement, et
  refuse la seconde validation de deux qui ont pris le verrou du même consignataire et de la même devise.
- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Les dépendances de développement prennent `phil/commerce-returns-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.

### Sécurité

- Deux versements à un même consignataire écrits en même temps ne dépassent plus le solde ensemble : chacun lisait le
  solde avant que l'autre soit écrit, et seule la même clé était refusée. Le second `flush` lève maintenant
  `OptimisticLockException`, ou `UniqueConstraintViolationException` pour le premier versement à ce consignataire ;
  recommencez avec un gestionnaire d'entités neuf.
- Une réception envoyée deux fois n'ouvre plus ses couches de nouveau et n'ajoute plus ses unités au stock une seconde
  fois, même par deux requêtes en même temps.
- Une cellule CSV qui commence par l'un des signes `=`, `+`, `-` et `@` en pleine largeur, que certains tableurs
  lisent comme ceux de l'ASCII, est écrite après une apostrophe elle aussi : elle pouvait s'exécuter comme une
  formule.

## 0.3.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/commerce-returns-bundle` 0.4, la version mineure sortie en même temps,
  et aucune plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.3.0-alpha - 2026-12-18

### Ajouté

- `ConsignorPayouts::correctShare()` (et `Ledger::correctShare()`) : ce qu'une vente doit à son consignataire, corrigé
  après coup par une écriture à part, du nouveau genre `corrected`, sous la référence de la vente. Les versements et
  les relevés déjà émis ne changent jamais ; le relevé suivant porte la différence, et un relevé émis de nouveau pour
  sa période donne les mêmes lignes. Le retour d'une vente corrigée rend la part de la correction de ses unités.
- `SaleInvoiceLines`, pour `phil/invoicing-bundle` 0.2.0-alpha ou plus récent (suggéré, et en conflit en deçà) : une
  ligne de facture par couche d'où une vente a pris des unités, avec pour bénéficiaire le consignataire qui les
  possédait et les conditions de leur couche ; les unités de la boutique n'en ont pas.
- `ConsignmentTerms::describe()` : les conditions en mots, telles qu'une ligne de facture les reprend.

### Modifié

- `SaleLine` tient le prix unitaire de ses unités et les conditions de leur couche (`null` pour celles de la
  boutique) : son constructeur les prend après la marge.

- Exige `phil/ddd-bundle` 0.5 et `phil/ddd` 0.1, le vocabulaire commun des bundles qui ont une couche Domain.
  `ConsignmentRefused` implémente `Phil\Ddd\Exception\DomainError`, et les valeurs que le grand livre refuse lèvent
  `Phil\Ddd\Exception\InvalidValue` au lieu du `Domain\Exception\InvalidValue` propre au bundle, retiré sans alias : une
  application qui l'attrape change son `use`. Ses vérifications d'un identifiant et d'une quantité passent à
  `Domain\Service\LedgerInput`.
- Les dépendances de développement prennent `phil/invoicing-bundle` 0.2 et `phil/tax` 0.1, pour les tests de
  `SaleInvoiceLines`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.
- Exige `phil/commerce-logistics-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/commerce-returns-bundle` 0.3, la version mineure qui sort avec lui, et
  aucune plus ancienne.

## 0.2.0-alpha - 2026-12-16

### Ajouté

- `ReturnsRestocking`, le `Restocking` de `phil/commerce-returns-bundle`, inscrit avec ce bundle sous l'option
  `returns_restocking` (active par défaut, avec un `location` facultatif) : les unités revendables d'un retour reçu
  reviennent aux propriétaires dont le grand livre les a vendues, au prix où elles ont été vendues, puis sur la
  tablette sous le numéro de la commande, là d'où elles sont parties ou à l'aire des retours.
- `ConsignmentStock::takeBack()`, qui reprend ce qu'un client retourne sous une référence : les unités que le grand
  livre a vendues sous celle-ci reviennent à leurs propriétaires, les autres — expédiées avant l'installation du grand
  livre — seulement sur la tablette ; et `Ledger::returnable()`, les unités d'une vente pas encore retournées.
- `SingleRestockingPass`, qui arrête le conteneur quand le `logistics_restocking` du module de retours est actif à côté
  de `returns_restocking` : chaque unité retournée reviendrait deux fois sur la tablette.

### Modifié

- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Exige `phil/commerce-logistics-bundle` 0.5, la version mineure publiée le 2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/commerce-logistics-bundle` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.1.3-alpha - 2026-12-08

### Sécurité

- Exige `phil/commerce-bundle` 0.5.5-alpha, dont le webhook de paiement refuse un corps annoncé trop long avant de le
  lire, et dont les messages ne copient plus l'adresse d'un client ; les versions antérieures ne sont plus acceptées.
- Exige `phil/commerce-logistics-bundle` 0.4.0-alpha, qui ne compte plus deux fois les unités de deux retours, ou de
  deux réceptions, faits en même temps ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-01

### Sécurité

- Exige `phil/commerce-bundle` 0.5.4-alpha, qui borne le corps d'un webhook de paiement qu'il lit avant que la
  passerelle le vérifie, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/commerce-logistics-bundle` 0.3.2-alpha, qui n'expédie une commande qu'une fois payée ou autrement
  autorisée, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions antérieures ne sont
  plus acceptées.

## 0.1.1-alpha - 2026-11-29

### Corrigé

- Accepte `phil/commerce-logistics-bundle` 0.3 à côté de 0.2 : la contrainte `^0.2@dev` refusait sa branche actuelle.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `Owner`, la boutique ou un consignateur ; `ConsignmentTerms`, une part par unité en `Money` ou une commission en
  parties par million ; `ReceiptLine`, achetée à un coût unitaire ou consignée selon des modalités, et `Receipt`,
  jusqu'à 500 lignes à un emplacement, facultativement contre un bon de commande.
- `StockLayer`, des unités d'une UGS à un emplacement d'un propriétaire selon les mêmes modalités, versionnée, avec sa
  réception d'origine ; `LedgerEntry`, chaque mouvement — reçu, adopté, vendu, retourné, transféré, compté —, avec le
  prix unitaire, le revenu et le coût d'une vente ou d'un retour, les instants en UTC.
- `IssueOrder` : la propriété d'abord, la consignation d'abord ou le plus ancien d'abord, la réception la plus ancienne
  d'abord dans chaque groupe.
- `Ledger` : les réceptions, la répartition par propriétaire, les ventes dans l'ordre de sortie, les retours aux couches
  qu'ils ont quittées au prix auquel ils ont été vendus, les transferts qui gardent le propriétaire, les modalités et
  l'instant, les dénombrements de tous les propriétaires ou d'un seul ; chaque opération vérifiée avant qu'une unité
  bouge.
- `Margin` et le port `MarginCalculator`, avec `StandardMargins` : le prix moins le coût pour les unités de la
  boutique, la commission pour les unités consignées, un taux réparti avec `Money::allocate()` ; `Sale`, avec ce qui
  est dû à chaque consignateur.
- `ConsignmentStock`, qui écrit le grand livre puis déplace le stock par le port `StockMovements`, adopte le stock déjà
  en main sans le dépasser, et `ConfiguredIssueOrder` derrière le port `IssueOrderPolicy`.
- `ConsignmentAgreement` et `ConsignorAgreements` : les versions de l'entente de chaque consignateur — durée,
  `UnsoldPolicy` (`ReturnToConsignor`, `Extend` avec ses prolongations, `BuyOut`) et `StatementFrequency` —, la
  première à partir de n'importe quel instant, chaque suivante jamais avant son écriture, pour qu'un changement ne
  réécrive jamais les unités reçues avant lui.
- `ConsignorStatement` et `ConsignorStatements` : les relevés d'un consignateur sur une `StatementPeriod` en UTC,
  semi-ouverte, dans une seule devise, lus dans les écritures du grand livre — unités vendues, retournées par les
  clients, rachetées et rendues, avec le revenu, la part et la commission additionnés et vérifiés, et les unités
  détenues avec leur âge —, numérotés par le port `StatementNumbering` et figés une fois émis ; `StatementLine` et
  `HeldUnits` ; `StatementFrequency::lastClosedPeriod()`.
- `StatementCsv`, un relevé en CSV avec les formules rendues en texte brut, et `StatementView`, ses données pour le
  gabarit `@PhilCommerceConsignment/statement.html.twig`, qu'une application redéfinit.
- `ConsignorPayout` et `ConsignorPayouts` : des versements écrits, jamais effectués, partiels ou complets et au plus
  le solde, refusés en double par une clé d'idempotence de l'appelant et une contrainte d'unicité, annulés une seule
  fois par une contrepassation ; `ConsignorBalance` avec son `PayoutState` : dû, payé en partie, payé.
- `UnsoldStock` : les unités échues selon l'entente en vigueur à leur réception (`DueUnits`) ; des bordereaux de retour
  qui rendent des unités, la réception la plus ancienne d'abord, hors du grand livre et hors des tablettes, refusés en
  entier avant qu'une unité bouge ; des rachats au coût convenu ou à la part du consignateur, qui changent le
  propriétaire des unités sans les déplacer (`ReturnSlip`, `SlipLine`) ; les sortes d'écritures `given_back`,
  `bought_out` et `bought_in` ; `StockMovements::giveBack()`.
- `ShippedOrders`, qui écrit au grand livre ce qu'une commande de `phil/commerce-bundle` a expédié, une seule fois, au
  prix de ses lignes, par le port `ShippedUnits` ; `UnitsShippedListener`, qui les écrit quand le module de logistique
  annonce `UnitsShipped`, dans la transaction de l'expédition ; `RecordShipment` et son *handler* pour un *worker*.
- Les adaptateurs de `phil/commerce-logistics-bundle` 0.1.1 : `LogisticsStockMovements` sur `Stock` et `Purchasing` —
  les écarts de dénombrement et les unités rendues comme ajustements, jamais sous zéro, les retours de commandes
  expédiées comme retours de clients, les réceptions refusées quand une ligne contredit le propriétaire ou le coût
  unitaire de sa ligne de bon de commande —, et `LogisticsShippedUnits` sur ses réservations.
- `DoctrineLedgerRepository` sur deux tables, qui lit ce qui n'est pas encore vidé, avec les écritures d'un
  consignateur, les unités détenues et ce qui lui est dû ; `DoctrineConsignorRepository` sur les tables des ententes,
  des relevés et des versements, et `DoctrineStatementNumbering` ; `BinaryKeysListener` pour les clés sur MySQL et
  MariaDB ; `InMemoryLedgerRepository`, `InMemoryConsignorRepository` et `InMemoryStatementNumbering`.
- `PhilCommerceConsignmentBundle` et sa configuration `phil_commerce_consignment` : `issue_order`,
  `issue_order_by_sku`, `statement_number_prefix` et `record_shipments` ; le mappage Doctrine ; la recette Flex.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
