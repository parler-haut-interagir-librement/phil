<!-- phil-dev source-sha256=068e028bb5f5744e680c8eac3bd6a6efde5f52397be3c2d16f99a6487749e38d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-logistics-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.7.1-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

### Corrigé

- Le nom d'un emplacement et l'étiquette d'un mode de livraison sont refusés au-delà de 255 caractères : ils
  atteignaient la colonne, que la base refusait par une erreur, ou que MySQL coupait sans rien dire hors de son mode
  strict.

## 0.7.0-alpha - 2026-12-29

### Sécurité

- **Migration.** Sur MySQL et MariaDB, les réservations, envois, annulations, documents, numéros de série,
  impressions, vague et coûts de la commande `A-1` ne sont plus trouvés pour `a-1`, et les marges n'additionnent plus
  deux commandes en une : `BinaryKeysListener` donne à `order_number`, et à la `reference` du stock et des coûts, la
  collation `utf8mb4_bin`. Les propriétaires des unités et les personnes qui forcent un envoi la prennent dans la même
  migration. Voir [Mise à niveau vers la 0.7](doc/fr/installation.md#mise-à-niveau-vers-la-07).
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

### Ajouté

- `OrderReservations` réserve le stock d'une commande au moment où elle est passée, pour un module qui vend à plusieurs
  acheteurs à la fois : `lock()` fait attendre les autres commandes des mêmes produits et relit leurs niveaux,
  `reserve()` est celle de `Stock`. À partir de la 0.4, `phil/commerce-storefront-bundle` l'appelle sans réglage.
- Le contrat `StockLocks`, que l'adaptateur Doctrine réalise. Une application qui enregistre le stock par ses propres
  adaptateurs, sans DoctrineBundle, en déclare un.

### Modifié

- Demande `doctrine/dbal` 4.6 par son nom, qui venait jusqu'ici avec l'ORM.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- Une commande annulée, expirée sans paiement ou forcée à `cancelled` rend les unités qu'elle tient encore :
  `CancelledOrderStock` écoute l'événement `OrderCancelled` du noyau. Une application qui appelait déjà
  `Stock::release()` peut cesser ; l'appeler aussi ne change rien.

### Corrigé

- `Stock::reserve()` appelée deux fois avant un même flush ne réserve plus la commande deux fois.

## 0.6.2-alpha - 2026-12-26

### Modifié

- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Une commande n'est plus passée avec un mode de livraison qui a cessé de la desservir : retiré depuis le choix, d'une
  autre zone, ou écarté par une ligne. Elle perdait ses frais de livraison et gardait le mode. `ShippingProcessor`
  laisse maintenant sur la commande le problème `DeliveryMethodWithdrawn` du noyau, jusqu'à ce que le mode la desserve
  de nouveau ou qu'un autre soit choisi. Le noyau refuse de même une soumission et la modification d'une commande
  passée : `OrderChanges::confirm()` lève alors `OrderLocked` après avoir rouvert la commande, donc l'application
  n'enregistre rien. Un code que la boutique ne connaît pas reste à l'application.
- `DeliveryOptions::withdrawn()` rend le mode de la boutique que la commande a choisi et qui ne la dessert plus, ou `null`.

## 0.6.1-alpha - 2026-12-22

### Corrigé

- Le jeton d'accès de Postes Canada est gardé pendant le temps prévu autour d'un changement d'heure, quand l'horloge est
  dans un fuseau qui en a un : l'écart était d'une heure.

## 0.6.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.5.1-alpha - 2026-12-16

### Modifié

- Exige `phil/ddd-bundle` 0.4, `phil/money` 0.2 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et
  aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.5.0-alpha - 2026-12-11

Une hausse mineure, puisque le total d'une commande change une fois sa
livraison taxée.

### Ajouté

- `Box` et `BoxFit` : une boîte du poste d'emballage et les grammes qu'elle porte au plus, ou une limite inconnue (VA04
  du tri des veilles du 2026-12-01). `RateRequest` et `LabelRequest::of()` prennent la boîte où le colis est emballé ;
  `ShippingLabels::rates()` et `label()` refusent un colis plus lourd que sa boîte par `CarrierRefused::overweight()`
  avant d'interroger un transporteur. La limite exacte passe, un gramme de plus non ; une boîte sans limite laisse
  passer tout colis, son ajustement `Unknown`.
- `ShippingTaxProcessor`, étiqueté après le `TaxOrderProcessor` du noyau : la TPS et la TVQ sur la livraison facturée,
  comme sur les biens qu'elle transporte. Les frais sont partagés entre les catégories de taxe des lignes expédiées, au
  prorata de leurs bases, les cents restants aux plus grands restes ; chaque part est taxée aux taux de sa catégorie,
  en ajustements `Tax` sans ligne, d'origine `shipping`. Requiert `phil/tax`.
- `Stock` implémente le `SellableStock` du noyau et est étiqueté `phil_commerce.sellable_stock` : la revue du panier
  lui demande si les emplacements ouverts détiennent encore les unités d'un produit que porte le panier, comme
  `reserve()` les prendrait, et un panier qu'il ne couvre plus n'est pas passé. Un SKU suivi à aucun emplacement
  ouvert, un SKU qui accepte les commandes en attente et tout vendable autre qu'un produit sont toujours couverts ; ce
  que la commande retient déjà — une commande rouverte — compte. Requiert `phil/commerce-bundle` 0.5.6.

- `ShippingTaxProcessor` retire les taux que lève l'exonération de taxe de la commande tant qu'elle tient, à
  l'instant de son horloge, donnée comme quatrième argument, `$clock`. La livraison à un acheteur exonéré sur pièce
  est exonérée comme les biens.
- La documentation des taxes de livraison cite ses sources : la lettre d'interprétation 00-0112425 de Revenu Québec
  (2001-02-19) et l'interprétation TPS/TVH 52333 de l'ARC (2004-08-03), qui font suivre à la livraison le statut
  fiscal des biens et acceptent une répartition selon leur valeur appliquée de façon constante.

### Modifié

- Des frais de livraison sont désormais taxés : une commande avec une zone de taxe et une livraison facturée gagne des
  ajustements `Tax`, et son total change. Une application qui taxait la livraison elle-même retire son processeur.
- Exige `phil/commerce-bundle` 0.5.6 dans sa contrainte aussi, qui disait encore 0.5.5.
- La description du `composer.json` nomme les limites de poids des boîtes et la livraison taxée comme les biens
  qu'elle transporte.
- Un test prouve que `CanadaPostCarrier` annule une réponse trop grande dès qu'il en a lu plus que la limite, par un
  client de test qui garde les réponses qu'il rend.

## 0.4.0-alpha - 2026-12-08

Un changement de schéma en alpha, une hausse mineure : les tables des réservations et des bons de commande gagnent
chacune une colonne `version`, 1 pour les lignes déjà là ; les réservations gagnent une colonne `released`, 0 pour les
lignes déjà là, les expéditions un `tracked_at` nullable et un `tracking_corrections` nullable, et le reste annulé des
lignes de commande une table à lui. La migration sur MySQL, qu'écrit
`doctrine:migrations:diff` :

```sql
ALTER TABLE phil_commerce_logistics_reservation ADD version INT DEFAULT 1 NOT NULL;
ALTER TABLE phil_commerce_logistics_purchase_order ADD version INT DEFAULT 1 NOT NULL;
ALTER TABLE phil_commerce_logistics_reservation ADD released INT DEFAULT 0 NOT NULL;
ALTER TABLE phil_commerce_logistics_shipment ADD tracked_at DATETIME DEFAULT NULL;
ALTER TABLE phil_commerce_logistics_shipment ADD tracking_corrections JSON DEFAULT NULL;
CREATE TABLE phil_commerce_logistics_line_cancellation (id CHAR(36) NOT NULL, order_number VARCHAR(64) NOT NULL, line VARCHAR(255) NOT NULL, quantity INT NOT NULL, cancelled_at DATETIME NOT NULL, INDEX IDX_F7036E1C551F0F81 (order_number), PRIMARY KEY (id));
```

Une expédition suivie avant cette version garde un `tracked_at` vide ; une réservation libérée avant elle garde 0 dans
`released`, que seule une réservation retenue lit.

### Ajouté

- Les jours d'un congrès sont documentés comme des jours civils, relus des colonnes `date` dans le fuseau horaire par
  défaut de PHP ; les tests donnent leurs instants en UTC.
- `Application\Contract\LineShipping`, étiqueté `phil_commerce_logistics.line_shipping` par autoconfiguration, dit si
  une ligne de commande part dans un colis ; `EveryLineShipping` expédie une ligne à moins que l'un d'eux dise non, et
  chaque ligne est expédiée sans aucun. `FulfilmentState::NotRequired` est l'état d'une commande dont aucune ligne ne
  s'expédie. `StockRefused::notShipping()` refuse d'expédier une telle ligne.
- `Shipments::cancelLeft()` annule le reste d'une ligne de commande — chaque unité restante, ou quelques-unes — après
  un premier colis ou avant tout colis (VA02) : une `Domain\Model\LineCancellation` garde les unités, la commande et le
  moment, enregistrée par le nouveau port `Domain\Contract\LineCancellationRepository`, qu'implémente
  `DoctrineLogisticsRepository` ; les réservations de la ligne rendent les unités, la plus récente d'abord, par
  `Stock::releasePart()` et `Reservation::releasePart()`, chacune dans un mouvement `released`.
  `Shipments::progress()` donne chaque ligne qui s'expédie comme un `Domain\Delivery\LineProgress` — commandées,
  expédiées, annulées, restantes —, et `left()` et `state()` comptent les unités annulées : une commande dont chaque
  unité est partie ou a été annulée est expédiée, ou `NotRequired` quand rien d'elle n'est parti.
  `StockRefused::overCancelled()` et `cancellationsNotKept()` disent pourquoi une annulation est refusée.
- `Shipments::track()` et `Shipment::track()` saisissent, une fois, le numéro de suivi d'un colis parti sans numéro —
  déposé au comptoir du bureau de poste (VA03) —, gardent le moment dans `Shipment::$trackedAt`, et lèvent le nouvel
  événement `Domain\Event\ShipmentTracked` ; `Shipment::isTracked()` dit si le client a déjà un lien de suivi.
- `Shipments::correctTracking()` et `Shipment::correctTracking()` remplacent un numéro de suivi erroné — un chiffre
  mal recopié du reçu du comptoir —, jamais en silence : l'expédition garde chaque correction, la plus ancienne
  d'abord, comme une `Domain\Delivery\TrackingCorrection` — le numéro remplacé, le bon, quand, qui et pourquoi —, que
  donne `Shipment::trackingCorrections()`, et le nouvel événement `Domain\Event\ShipmentTrackingCorrected` envoie au
  client le bon lien. Un numéro pas encore saisi, ou le même, est refusé.
- `Application\Contract\DeliveryEligibility`, étiqueté `phil_commerce_logistics.delivery_eligibility` par
  autoconfiguration, dit si une ligne de commande exclut un mode de livraison (VA05). `DeliveryOptions::for()` n'offre
  un mode que si aucune ligne qui s'expédie ne l'exclut, par `AnyDeliveryEligibility`, et
  `DeliveryOptions::exclusions()` liste les modes retirés, chacun une `Domain\Delivery\DeliveryExclusion` avec les
  lignes qui l'excluent, pour que le panier nomme l'article ; le mode revient une fois que l'article quitte la
  commande.

### Modifié

- `Shipment::$tracking` n'est plus `readonly`, seulement fixé en privé : `track()` le remplit une fois,
  `correctTracking()` le remplace. `DeliveryOptions` reçoit une
  `DeliveryEligibility` et un `LineShipping`, et `Shipments` un `LineCancellationRepository`, chacun facultatif.
- `FulfilmentState` gagne le cas `NotRequired` : un `match` sur ses cas sans branche par défaut en demande un de plus.
- `Reservation` et `PurchaseOrder` portent une colonne de version Doctrine, comme `StockLevel` : un vidage qui en
  change une sur une copie qu'une autre requête a changée depuis sa lecture lève l'`OptimisticLockException` de
  Doctrine, et l'appelant réessaie cette unité de travail dans un nouveau gestionnaire d'entités.
- Exige `phil/url` 0.1.6-alpha, publiée à côté de cette version ; les versions antérieures ne sont plus acceptées.

### Corrigé

- L'état d'une commande ne compte plus les lignes qui ne s'expédient pas : une commande de deux jeux, d'un atelier et
  de la livraison restait partielle une fois les deux jeux partis, jamais expédiée, et un atelier seul restait non
  expédié. `Shipments::state()`, `left()` et
  `ship()` ne lisent que les lignes que chaque `LineShipping` dit expédiées ; celui du catalogue dit non pour un
  produit numérique ou un service.

### Sécurité

- Deux retours d'une commande repris en même temps, chacun vers son propre emplacement, ne comptent plus tous deux les
  mêmes unités : les niveaux diffèrent, si bien que leurs versions laissaient passer les deux, et les unités revenaient
  deux fois, du stock qui n'avait jamais été là. La version de la réservation refuse le second.
- Deux réceptions d'un bon de commande en même temps, chacune de son propre SKU, ne s'écrasent plus l'une l'autre : la
  seconde écrivait les unités reçues par-dessus celles de la première, qui étaient alors attendues et reçues de
  nouveau. La version du bon refuse la seconde.
- `Stock::shipPart()` refuse une quantité sous un avec `StockRefused::quantity()`, avant toute recherche, comme le
  fait `returnFromCustomer()` ; il répondait à une partie de zéro ou moins comme si autant d'unités étaient parties.
- Exige `phil/commerce-bundle` 0.5.5-alpha, dont le webhook de paiement refuse un corps annoncé trop long avant de le
  lire, et dont les messages ne copient plus l'adresse d'un client ; les versions antérieures ne sont plus acceptées.

## 0.3.2-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.4-alpha, qui borne le corps d'un webhook de paiement qu'il lit avant que la
  passerelle le vérifie, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  passent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.3.1-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.3.0-alpha - 2026-11-25

Un changement de comportement en alpha, une hausse mineure — une commande s'expédie une fois que ses paiements couvrent
ce qu'elle doit, ou une fois qu'une autorisation de l'application le dit, et la table des expéditions gagne deux
colonnes, `forced_by` et `force_reason`, nulles pour les expéditions déjà là.

### Ajouté

- Les expéditions autorisées : le port `ShipmentAuthorization`, étiqueté
  `phil_commerce_logistics.shipment_authorization` par autoconfiguration, que `Shipments::ship()` interroge par
  `AnyShipmentAuthorization`, une commande partant quand l'une dit oui ; `PaidShipmentAuthorization`, celle du bundle,
  dit oui une fois que les paiements de `Payments::summary()` du cœur couvrent ce que la commande doit ;
  `Shipments::isAuthorized()` ; `StockRefused::notAuthorized()`.
- Les expéditions forcées : `Shipments::force()`, pour quiconque le port `ShipmentForcing` permet —
  `DenyShipmentForcing`, l'alias par défaut, refuse tout le monde —, avec une raison de 1 à 255 caractères sur une
  ligne ; `Shipment::forced()`, `wasForced()`, `forcedBy` et `forceReason`, les colonnes `forced_by` et `force_reason`
  de la table des expéditions, nulles pour une expédition qu'une autorisation a laissée partir ; l'événement
  `ShipmentForced`, l'expédition, la commande et qui l'a forcée, levé par le service `event_dispatcher` quand il y en a
  un ; `StockRefused::forcingRefused()`.

### Modifié

- `Shipments` reçoit une `ShipmentAuthorization` comme troisième argument, puis un `ShipmentForcing` et un répartiteur
  d'événements, tous deux facultatifs ; le bundle les câble. Une commande dont les paiements ne couvrent pas ce qu'elle
  doit — impayée, un acompte seulement, un paiement en attente — ne s'expédie plus ; une application qui expédiait de
  telles commandes ajoute sa propre autorisation, ou les force.

### Sécurité

- Une commande ne s'expédie qu'une fois payée ou autrement autorisée : avant, `Shipments::ship()` laissait partir
  n'importe quelle commande passée, un acompte ou rien de payé du tout ; la forcer demande une permission, et
  l'expédition garde qui l'a forcée et pourquoi.

## 0.2.0-alpha - 2026-11-24

### Ajouté

- `UnitsShipped` et `ShippedLine` : `Stock::ship()` et `Stock::shipPart()` lèvent, par sa classe, une fois par appel
  qui a déplacé des unités, le numéro de la commande et, par SKU et emplacement, les unités parties, au moment de
  l'appel en UTC ; aucune donnée personnelle. Il est levé après que les mouvements sont écrits dans l'unité de travail
  et avant que l'application la vide, par le service `event_dispatcher` quand il y en a un ; le bundle exige
  `symfony/event-dispatcher-contracts`.
- Les retours des clients : `Stock::returnFromCustomer()` remet sur une tablette, sous le numéro de la commande, des
  unités qu'un client a renvoyées, jamais plus d'un SKU que ce qui est parti avec la commande et n'est pas encore
  revenu, refusé sinon avec `StockRefused::overReturned()` ; le genre de mouvement `returned` ;
  `Reservation::shipped()`, `returned()`, `returnable()` et `returnPart()`, et la colonne `returned` de la réservation,
  0 par défaut.
- Les ajustements par une différence : `Stock::adjust()` et `StockLevel::adjust()` changent ce qui est en main d'une
  différence, jamais sous zéro, refusé sinon avec `StockRefused::belowZero()`, sous la version du niveau ; le genre de
  mouvement `adjusted`.
- Le coût unitaire et le propriétaire des lignes de bon de commande : `PurchaseLine`, que `Purchasing::order()` et
  `PurchaseOrder::of()` reçoivent à la place des unités d'un SKU, avec un coût unitaire `Money` facultatif et un
  propriétaire facultatif, l'identifiant propre à l'appelant ; `PurchaseOrder::line()`, que relit une réception ; la
  colonne `line_terms` du bon de commande, nulle quand aucune ligne ne les donne. Une base de données de 0.1.0-alpha
  gagne les deux colonnes et rien d'autre ne change.
- Le calcul des coûts, désactivé par défaut : la configuration `costing.enabled`, `costing.method` —
  `weighted_average` ou `fifo` — et `costing.currency` ; `Costing`, que `Stock` et `Purchasing` appellent avec chaque
  mouvement, `CostLayer` et `CostEntry`, tables `phil_commerce_logistics_cost_layer` et `_cost_entry`,
  `CostingMethod`, `CostEntryKind`, `CostShare` et `CostRefused` ; `CostRepository`, implémenté par
  `DoctrineLogisticsRepository`, qui trouve les couches et les écritures qu'on lui a données et pas encore vidées. Les
  unités entrent au coût unitaire de leur ligne de bon de commande, ou à celui donné à `Stock::receive()`, et sortent à
  la moyenne du lot ou de la plus ancienne couche, en entiers par `Money::allocate()` ; les unités sans coût connu sont
  comptées à part, comme non évaluées.
- Les coûts d'acquisition : `Purchasing::receive()` reçoit le transport, les droits et le courtage d'une réception et
  les répartit sur ses lignes des unités de la boutique ayant un coût unitaire, en proportion de leur valeur, à l'unité
  mineure près.
- Les écarts par raison : `VarianceReason`, `Stock::adjustFor()` et la raison de `Stock::count()`, gardée dans la
  colonne `reason` du journal de stock, nulle par défaut, et, avec le calcul des coûts, dans le journal des coûts à côté
  de la valeur des unités au coût.
- Les retours des clients à leur coût : avec le calcul des coûts, `Stock::returnFromCustomer()` remet les unités à leur
  part de ce qu'ont coûté les sorties de la commande, selon l'une ou l'autre méthode.
- Les unités en consignation : les unités reçues avec un propriétaire n'ont aucune valeur et n'entrent jamais dans les
  couches de la boutique ; `StockOwnership`, dont une application fait pointer l'alias vers son propre service, dit à
  qui sont les unités qui quittent un niveau que partagent la boutique et des propriétaires, et `ShopUnitsFirst` laisse
  partir d'abord celles de la boutique.
- `InventoryValuation`, un alias public d'`InventoryValue` : le coût unitaire d'un SKU, le stock évalué à un moment
  (`ValuedStock`), le coût des ventes d'une période (`SaleCost`) et le journal des coûts, une page à la fois.

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `symfony/event-dispatcher-contracts`
  3.8, `symfony/http-client-contracts` 3.8, `symfony/polyfill-php86` 1.43, …) et de chaque dépendance de
  développement (`doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).
- Il exige `phil/commerce-bundle` 0.5, la version mineure publiée le même soir.

### Corrigé

- Il exige `phil/commerce-bundle` 0.4, la version publiée le 2026-11-20, à côté de laquelle son exigence de 0.2 ou
  0.3 l'empêchait de s'installer.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Location`, `StockLevel`, `StockMovement`, `Reservation`, `MovementKind`, `ReservationState`, `StockRefused` ; le
  service `Stock`, dont `reserve()` réserve une commande une fois, laissant telle quelle une commande qui a déjà des
  réservations, refuse une commande qui n'est pas passée (`StockRefused::notReservable()`), et cherche le stock une
  fois par commande, pour ses lignes de produit seulement, les lignes configurées d'un même SKU réservées ensemble à
  partir du même stock ; une expédition qui demande à un niveau plus d'unités qu'il n'en a en main est refusée avant
  que rien ne bouge (`StockRefused::notOnHand()`).
- Les commandes en souffrance : `StockPolicy` et `StockPolicyRepository`, table
  `phil_commerce_logistics_stock_policy`, un indicateur par SKU sans seuil ni plafond ; `Stock::allowBackorders()`,
  `forbidBackorders()`, `allowsBackorders()` et `backordered()`, `StockLevel::backorder()` et `backordered()`,
  `Reservation::backorder()`, le genre de mouvement `backordered` : le manque d'un SKU qui permet les commandes en
  souffrance est réservé à son premier emplacement ouvert.
- `DeferredStock`, les `StockCommitments` du cœur, étiqueté `phil_commerce.stock_commitments` : le stock d'une vente
  payée plus tard est réservé quand sa politique l'engage et libéré quand la vente est annulée, au moment de l'horloge
  PSR-20.
- Les congrès : `Convention`, `ConventionQuantity`, `PrintJob` et `ConventionRepository`, tables
  `phil_commerce_logistics_convention`, `_convention_quantity` et `_print_job` ; `ConventionStock`, dont `toPrint()`
  envoie à l'impression les articles de congrès d'une commande passée en ligne tant qu'un congrès tombe dans
  `window_days` (30 par défaut), ou quand leur stock manque, et dont `shortfall()` donne ce qui reste à imprimer pour
  un congrès ; `Stock::reserve()` laisse ces articles à imprimer et réserve le reste ; le port `PrintOnDemand`,
  étiqueté `phil_commerce_logistics.print_on_demand` par autoconfiguration, appelé une fois par commande et par SKU ;
  la configuration `conventions.window_days` et `conventions.online_channels`.
- Les achats : `PurchaseOrder`, `PurchaseState`, `PurchaseRefused` et `PurchaseOrderRepository`, table
  `phil_commerce_logistics_purchase_order` ; `Purchasing`, qui ouvre des bons de commande de 1 à 500 SKU, reçoit contre
  eux dans le journal sous leur numéro, les ferme et donne ce qui est en commande.
- Les numéros de série : `SerialNumber`, `SerialState` et `SerialNumberRepository`, table
  `phil_commerce_logistics_serial_number` ; `SerialNumbers`, qui enregistre des unités à un emplacement, jamais plus
  qu'il n'en a en main, les déplace, les expédie et les remet, de 1 à 1 000 par appel.
- Les documents : `LogisticsDocumentTypes`, les `DocumentTypes` du cœur, étiqueté `phil_commerce.document_types`, avec
  les séries `delivery_note` et `picking_slip` et la configuration `documents` ; `ShippingDocument`,
  `ShippingDocumentKind` et `ShippingDocumentRepository`, table `phil_commerce_logistics_document` ;
  `ShippingDocuments`, qui numérote un bon de livraison une fois par expédition et une liste de prélèvement une fois
  par commande, et donne `DeliveryNote`, `DeliveryNoteLine`, `PickingSlip` et `PickingLine`, avec l'emballage cadeau,
  le message et les prix cachés de la commande.
- Les vagues d'expédition : `ShippingWave`, `WaveAssignment` et `ShippingWaveRepository`, tables
  `phil_commerce_logistics_wave` et `_wave_order` ; `ShippingWaves`, qui les planifie, les assigne, les replanifie et
  les libère.
- Les expéditions : `Shipment`, ses unités par ligne dans la colonne `line_items`, `FulfilmentState`,
  `ShipmentRepository`, `Shipments` ; `Stock::shipPart()`,
  `Reservation::shipPart()` et `remaining()`, et la colonne `shipped` de la réservation.
- `DeliveryMethod` et `DeliveryKind` : `serves()` compare des codes de devise, et `costFor()` et `freeFrom()` lisent
  le prix une fois ; `DeliveryOptions` ; `ShippingProcessor`, l'`OrderProcessor` du cœur, après les promotions du
  catalogue et avant les taxes.
- Les transporteurs : le port `CarrierGateway`, étiqueté `phil_commerce_logistics.carrier` par autoconfiguration ;
  `Parcel`, `ShippingAddress`, `RateRequest`, `LabelRequest`, `RateQuote`, `Label`, `ShippingMargin` et
  `CarrierRefused` ; `ShippingCost`, un par expédition, et `ShippingCostRepository` ; `ShippingLabels`, qui demande les
  tarifs des transporteurs, le moins cher d'abord, achète leurs étiquettes, enregistre ce qu'a coûté chaque expédition
  et lit la marge d'une commande par rapport à ses frais de livraison, sans jamais changer la commande.
- `CanadaPostCarrier`, `CanadaPostCredentials` et `CanadaPostPayloads` : l'API REST de Postes Canada en JSON sur le
  client HTTP de Symfony, son jeton OAuth 2.0 gardé jusque peu avant son expiration et remis à zéro entre les requêtes
  d'un processus, les liens suivis seulement vers le schéma, l'hôte et le port propres à l'API, chacun lu par
  `phil/url` et envoyé tel qu'il a été lu, les réponses lues morceau par morceau dans une limite et vérifiées champ par
  champ ;
  le bundle exige `ext-mbstring`, `psr/clock`, `symfony/clock`, `symfony/http-client-contracts` et
  `symfony/service-contracts` ; les noms des champs ne sont pas encore comparés avec le document OpenAPI de Postes
  Canada.
- `LocationRepository`, `StockRepository` avec `levelsOfSkus()`, les niveaux de plusieurs SKU en une recherche,
  `DeliveryMethodRepository` et `DoctrineLogisticsRepository`, qui enregistre aussi les coûts des expéditions et
  implémente chaque dépôt du module, ses requêtes triées par le `\SortDirection` de PHP par `symfony/polyfill-php86`.
- `PhilCommerceLogisticsBundle`, alias d'extension `phil_commerce_logistics`, qui refuse de se charger sans
  `PhilCommerceBundle` ; sa configuration `carriers.canada_post` enregistre l'adaptateur de Postes Canada, ses
  identifiants lus dans l'environnement.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, ses valeurs par défaut ne demandant aucun fichier de
  configuration.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
