<!-- phil-dev source-sha256=de0762e204e6c045cbe7dc0319d1bd913ccea84f7b573bf5834f295655315a54 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-catalog-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.1-alpha.

### Modifié

- Accepte `phil/doctrine-behaviours` 0.5, la version mineure qu'ouvre sa branche principale, en plus de 0.4.
- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.
- Les dépendances de développement acceptent `phil/commerce-quick-order-bundle` 0.3, la version mineure qu'ouvre sa
  branche principale, ainsi que 0.2.

### Corrigé

- Le nom d'une liste de prix de plus de 255 caractères est refusé à sa création, comme un groupe de clients ou un canal
  de plus de 64 : ils atteignaient la colonne, que la base refusait par une erreur, ou que MySQL coupait sans rien dire
  hors de son mode strict.

## 0.4.0-alpha - 2026-12-29

### Sécurité

- **Migration.** Sur MySQL et MariaDB, `ann` demande un exemplaire communautaire même si `Ann` a déjà le sien, et la
  commande `a-1` finance des exemplaires à côté de `A-1` : `BinaryKeysListener` donne à `claimant` et à `order_number`
  la collation `utf8mb4_bin`. Voir [Mise à niveau vers la 0.4](doc/fr/installation.md#mise-à-niveau-vers-la-04).
- Une vente réservée sur une sous-famille réserve maintenant ses variantes : seules l'audience du produit et celle de sa
  famille étaient lues, si bien que les variantes d'une sous-famille réservée étaient listées, publiées dans les flux de
  produits et vendues à tout le monde. `ProductAccess`, `ReservedSales`, les deux listes et les flux lisent les trois.
  Rien à changer dans l'application.
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-logistics-bundle` avant la 0.7 : sur MySQL et MariaDB, les réservations et les envois de la
  commande `A-1` étaient pris pour ceux de `a-1`. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-quick-order-bundle` avant la 0.2 : son collage et sa lecture trouvaient les produits réservés à
  d'autres et les mettaient au panier.
- Refuse `phil/commerce-promotions-bundle` avant la 0.4 : sur MySQL et MariaDB, les utilisations d'une promotion par
  `Ann` comptaient contre `ann`. Exécutez sa migration sur MySQL et MariaDB.

### Modifié

- Les dépendances de développement prennent `phil/custom-fields` 0.2 et `phil/custom-fields-bundle` 0.2, les versions
  mineures qu'ouvrent leurs branches principales.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- Exige `phil/barcode` 0.2 ; la 0.1 n'est plus acceptée.

### Corrigé

- Sous MySQL, une variante est acceptée dans sa sous-famille quel que soit l'ordre dans lequel le serveur garde les
  options : elle était refusée quand deux options du premier niveau revenaient dans un autre ordre.
- Les données schema.org d'un produit qu'on ne peut pas commander disent `OutOfStock`, comme le flux marchand : elles
  disaient `InStock`. `ProductSchema::of()` prend l'offre du canal dans `offer` ; sans elle, celle du produit est lue.
- Deux flux de même taille publiés dans la même seconde ont des `ETag` différents : un lecteur gardait le premier.

## 0.3.2-alpha - 2026-12-26

### Sécurité

- Refuse `phil/redirects-bundle` avant la 0.2.4-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

### Modifié

- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.3.1-alpha - 2026-12-22

### Modifié

- Les entités `CommunityCopyClaim` et `CommunityCopyFunding`, qui ne changent jamais une fois écrites, sont en lecture
  seule pour l'ORM : il ne les compare plus à chaque enregistrement.
- Un test tient une page de la liste des produits à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour
  chaque ligne. Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

## 0.3.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 au lieu de `phil/ddd-bundle` : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`. Le bundle exige toujours `phil/ddd-bundle` 0.5,
  le vocabulaire commun des bundles qui ont une couche Domain, qui exige `phil/ddd`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/commerce-logistics-bundle` 0.6, la version mineure qui sort avec lui,
  et aucune plus ancienne.
- Les dépendances de développement acceptent `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.2.

### Sécurité

- Refuse `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` avant la 8.2.2 quand ils sont installés :
  le paquet s'en sert à l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/doctrine-behaviours` 0.4.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.2.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.0-alpha - 2026-12-15

### Ajouté

- Règles de vente sur `phil/rules` : `PriceBook::restrictTo()` enregistre une condition que la vente remplit en plus du
  groupe, du canal et de la période, dans la nouvelle colonne nullable `sale_rule` (une migration de l'application
  l'ajoute) ; une grille dont la règle échoue est sautée. `SaleFacts` nomme les faits d'une vente — moment, groupe de
  clients, canal, client, groupes, quantité, sous-total avec sa devise, pays — les mêmes pour les grilles, les
  promotions, les modes de paiement et de livraison, en omettant ce que la vente ne connaît pas. `SaleConditions` les
  lit une fois, les écrit sous forme canonique et vérifie une condition soumise. `rules.payment_methods` et
  `rules.delivery_methods` donnent une condition à un mode de paiement ou de livraison, à laquelle répondent les
  services `RuledChoices` `phil_commerce_catalog.payment_choices` et `.delivery_choices`, avec la trace du pourquoi.
- `PriceRulePreview` montre les prix unitaires de lignes avant et après l'ajout, la modification, la restriction ou le
  retrait d'une grille, par `PriceBookPrices::withBook()`, pour que l'aperçu ne diffère jamais de ce que facture le
  panier.
- Les ventes réservées : `Product::reserveFor()` réserve la vente d'un produit à une `Audience` de groupes de clients et
  de clients nommés un à un, jamais vide, 50 groupes et 500 clients au plus ; une variante répond aussi à l'audience de
  sa famille. Aux autres, il n'est pas offert — sa page répond 404 et les listes l'omettent —, ou, quand l'audience est
  annoncée (`announced`), il est montré sans pouvoir être commandé. `ProductAccess` répond ce qui est offert à un
  `Shopper` (`offerTo()`, `admits()`) et si la page varie selon l'acheteur (`isReserved()`), pour qu'un cache partagé ne
  la garde jamais. `ReservedSales`, un `SellableStock` du noyau, garde un problème `Unavailable` sur une ligne
  réservée, à la revue du panier et avant sa passation, pour une commande dont l'audience n'admet ni le client ni le
  groupe de clients. Une audience gardée qu'on ne sait plus lire n'admet personne.
- Un groupe de clients ouvert par un lien d'invitation : les groupes de l'octroi de `phil/invitations` rejoignent
  l'acheteur (`Shopper::joining()`), et `OrderModifier::changeAudience()` donne le groupe à la commande, à son prix.
- `ShopperListing::pageFor()`, implémentée par `DbalProductListing` : les produits qu'un canal liste à un acheteur. Un
  `ListedProduct` porte `reserved` ; `ProductListing::page()` liste ce que voit un invité sans groupe, et les flux de
  produits omettent les produits réservés.
- Les produits retirés pour de bon : `Product::withdraw()` prend un `Successor` — le produit qui le remplace, un chemin
  du site, ou aucun — et `restore()` l'oublie. Avec `phil/redirects-bundle` enregistré et `redirects.product_path`
  donné, `WithdrawnProductRedirects` donne à sa table un `301` de l'ancienne page vers celle du successeur, en suivant
  un successeur retiré à son tour dix fois au plus, ou un `410 Gone` ; `WithdrawalListener` jette la table quand un
  retrait change.
- La cible de fuzzing `successor`, sur le successeur d'un produit retiré tel qu'une rangée le garde.
- Deux colonnes de `phil_commerce_catalog_product`, nulles pour les rangées existantes : `audience` et `successor` ;
  générez la migration avec `doctrine:migrations:diff`.
- Les familles à deux niveaux : `Product::defineAxes()` prend les premiers axes qu'une famille donne à ses
  sous-familles — la couleur, qui porte la maquette —, les autres allant à leurs variantes — la taille, qui porte le
  *SKU* et l'EAN. `ProductVariants::createSubFamily()`, `subFamiliesOf()` et `subFamily()` ; `create()` place une
  variante sous la sous-famille de ses premières valeurs, refusée par `CatalogRefused::noSubFamily()` tant qu'elle
  n'existe pas. Une sous-famille n'est jamais vendue, ni chiffrée, ni partie d'un produit composé, ni listée, et rend
  plus stricte l'offre de ses variantes.
- L'héritage champ par champ : une variante ou une sous-famille hérite son nom, son prix — avec son moment et son prix
  de référence —, sa catégorie de taxe, ses canaux et ses numéros de série du produit au-dessus d'elle, jusqu'à ce
  qu'elle garde les siens (`InheritedField`, `Product::keepOwn()`, `inherit()`, `ownFields()`, `inherits()`,
  `takeFrom()`) ; ses attributs se lisent à chaque niveau par `attributesOf()`.
- Les options séparées des propriétés : `Product::defineProperties()` nomme les attributs que les variantes d'une
  famille partagent et par lesquels un acheteur filtre, jamais un axe ; `ProductVariants::propertiesOf()` les lit à
  chaque niveau.
- Les types de produit : `Product::assignType()`, le port `ProductTypes` et `ProductTypeChecks`, qui vérifie les
  attributs que montre un produit selon son type. Avec `phil/custom-fields-bundle` enregistré, `CustomFieldsProductTypes`
  lit chaque type comme une trousse du schéma `product_types.schema`, `product` par défaut, et vérifie les attributs
  avec son validateur.
- Six colonnes de `phil_commerce_catalog_product`, nulles ou à `false` pour les rangées existantes : `first_level`,
  `sub_family`, `parent_sku`, `own_fields`, `properties` et `product_type` ; générez la migration avec
  `doctrine:migrations:diff`.

- Codes commerciaux : `Product::identifyBy()` donne à un produit un EAN, un UPC et un ISBN au plus, chacun un
  `ProductCode` lu et vérifié par `phil/barcode` et comparé par son GTIN ; `codes()` et `code()` les lisent, et l'index
  GTIN de la commande rapide les indexe à côté des attributs. Nouvelle colonne nullable `codes`.
- Informations de sécurité pour l'Union européenne (RSGP, UE 2023/988, art. 19) : `Product::informOnSafety()` garde des
  `SafetyInformation` — le fabricant et la personne responsable dans l'Union, chacun un `EconomicOperator` avec un nom,
  une adresse postale et une adresse électronique, et les avertissements par locale, `warningsIn()` se rabattant sur la
  langue —, saisies à la main. Nouvelle colonne nullable `safety`.

### Modifié

- `phil/barcode` est requis, plus seulement suggéré par la commande rapide : les codes des produits se lisent avec lui.
- Accepte `phil/redirects-bundle` 0.2, la version mineure qu'ouvre sa branche principale, en plus de la 0.1.
- Une variante créée sans nom ni prix les hérite désormais : `ProductVariants::cascade()` lui transmet le nouveau nom et
  le nouveau prix d'une famille, comme il transmettait déjà la catégorie de taxe, les canaux et les numéros de série, et
  retourne aussi les sous-familles changées. Une variante stockée avant garde son nom et son prix.
- `Product::describe()` refuse un attribut qui porte le nom d'un axe de la famille ou d'une option de la variante ; en
  retirer un reste accepté.
- `DbalProductListing` laisse les sous-familles de côté, et liste une variante à deux niveaux selon l'offre la plus
  stricte de la variante, de sa sous-famille et de sa famille.
- `DbalProductListing` donne les options d'une variante dans l'ordre des axes de sa famille ; MySQL plaçait
  d'abord l'axe le plus court.
- Accepte `phil/ddd-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Accepte `phil/barcode` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.
- Accepte `phil/money` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.7-alpha, publiée en même temps que cette version, qui exige la version de sécurité de
  `phil/safe-http` ; les versions antérieures ne sont plus acceptées.

## 0.1.5-alpha - 2026-12-11

### Ajouté

- L'index des GTIN de `phil/commerce-quick-order-bundle`, quand l'application l'enregistre : `DbalGtinIndex` garde les
  GTIN, UPC, EAN et ISBN des attributs des produits par leurs quatorze chiffres dans la table
  `phil_commerce_catalog_gtin`, de sorte qu'un code imprimé de l'une ou l'autre façon trouve les mêmes produits en une
  lecture indexée, et il est le service `GtinIndex` de la commande rapide. `GtinIndexListener` le tient à jour des
  produits que l'ORM persiste, modifie et retire, et ajoute la table au schéma de l'ORM : générez la migration avec
  `doctrine:migrations:diff`. La commande `phil:commerce-catalog:rebuild-gtin-index` le remplit à partir des produits
  déjà enregistrés. L'option `quick_order.gtin_attributes` nomme les attributs lus, `gtin` par défaut ; une valeur qui
  n'est ni un GTIN ni un ISBN est laissée de côté. L'index est testé sur SQLite, MySQL 8 et PostgreSQL 17, des SKU qui ne
  diffèrent que par la casse distingués sur chacun.
- Les prix barrés dans les listes : `ListedProduct` porte `pricedSince` et `referencePrice`, que `DbalProductListing`
  lit dans la même rangée, et `basePriceUntil()` ; `StruckPrices::of()` prend un `ListedProduct` comme un `Product`, et
  barre à côté de lui le prix qu'il barrerait à côté du produit, sans charger l'entité. `ReferencePrice::baseUntil()`
  est la règle que les deux partagent.
- `ProductVariants::missingCombinations()` : les combinaisons de valeurs qu'aucune variante d'une famille n'a encore,
  retirées comprises, pour un formulaire qui ne crée que les variantes manquantes. Elle croise les valeurs données pour
  chaque axe, ou celles des variantes encore vendues pour un axe omis, et liste au plus 1 000 combinaisons
  (`MAX_COMBINATIONS`).

### Modifié

- Exige `phil/doctrine-behaviours` 0.4.0-alpha, publiée en même temps que cette version ; les versions antérieures ne
  sont plus acceptées.

## 0.1.4-alpha - 2026-12-08

### Sécurité

- Exige `phil/commerce-bundle` 0.5.5-alpha, dont le webhook de paiement refuse un corps annoncé trop long avant de le
  lire, et dont les messages ne copient plus l'adresse d'un client ; les versions antérieures ne sont plus acceptées.
- Exige `phil/doctrine-behaviours` 0.3.2-alpha, dont `Tree::children()` et `Tree::descendants()` échappent les jokers du
  chemin sous lequel ils lisent ; les versions antérieures ne sont plus acceptées.

### Ajouté

- Des prix barrés qui tiennent à la Loi sur la protection du consommateur et à la Loi sur la concurrence :
  `StruckPrices` ne barre un prix à côté de celui qu'une page montre que si la boutique l'a vraiment demandé — plus
  haut, dans la même devise, demandé jusqu'à maintenant, et pendant `struck_prices.minimum_days` au moins (180) dans les
  `struck_prices.window_days` qui précèdent (365), le critère de temps des lignes directrices du Bureau de la
  concurrence sur les prix de vente ordinaires : six mois dans les douze qui précèdent —, jamais un prix de détail
  suggéré. `ReferencePrice` est un tel prix avec la période où il a été demandé.
- `Product::reprice()` prend le moment du nouveau prix : daté, il garde le prix qu'il remplace comme prix de référence
  du produit, depuis `pricedSince()` jusqu'à ce moment. `Product::create()` prend depuis quand le prix est demandé ;
  `referencePrice()`, `recordReferencePrice()` et `basePriceUntil()` lisent et gardent la référence.
- `ProductSchema::of()` prend le prix barré et l'écrit comme un `StrikethroughPrice` de l'`Offer`.
- Quatre colonnes nullables de `phil_commerce_catalog_product` : `priced_since`, `reference_price`,
  `reference_charged_from` et `reference_charged_until` ; générez la migration avec `doctrine:migrations:diff`.
- `Infrastructure\Logistics\LogisticsLineShipping`, le `LineShipping` de `phil/commerce-logistics-bundle` 0.4,
  enregistré quand son bundle l'est : un produit numérique ou un service n'est plus expédié, ni compté dans l'état des
  expéditions d'une commande, si bien qu'une commande de deux jeux et d'un atelier est expédiée une fois les jeux
  partis. Une ligne d'un autre module, ou d'un produit qui n'est plus au catalogue, est expédiée.

### Modifié

- Les dépendances de développement exigent `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les
  versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.
- `ProductFeeds` sans horloge établit le prix d'un flux au moment de l'horloge globale de `symfony/clock`,
  `Clock::get()`, que `ClockSensitiveTrait::mockTime()` fige dans un test. Exige `symfony/clock` 8.2.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.4-alpha, qui borne le corps d'un webhook de paiement qu'il lit avant que la
  passerelle le vérifie, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.1.1-alpha - 2026-11-24

### Ajouté

- Le prix de détail suggéré d'un produit : `Product::suggestRetailPrice()` et `suggestedRetailPrice()`, plus grand que
  zéro et dans la devise du produit, gardé à côté du prix de base et ne fixant jamais le prix d'une ligne ; la colonne
  `suggested_retail_price`, nulle par défaut. Une table de 0.1.0-alpha gagne cette colonne et rien d'autre ne change.
- Le coût d'un produit : `ProductCosts`, un alias public de `CompositeCosts`, qui donne à un produit composé la somme
  des coûts unitaires de ses parties multipliés par leurs unités, et à tout autre produit le coût unitaire de
  `UnitCosts` ; `LogisticsUnitCosts`, le `UnitCosts` de `phil/commerce-logistics-bundle` 0.2 ou plus récent,
  enregistré quand son bundle l'est, que le paquet suggère et avec lequel il entre en conflit sous 0.1.1.

### Corrigé

- Il exige `phil/commerce-bundle` 0.4, la version publiée le 2026-11-20, à côté de laquelle son exigence de 0.2 ou 0.3
  l'empêchait de s'installer.

### Modifié

- Il exige `phil/commerce-bundle` 0.5, la version mineure publiée le soir même.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `phil/doctrine-behaviours` 0.3, `symfony/polyfill-php86` 1.43, …) et de chaque dépendance de développement
  (`doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2, `symfony/event-dispatcher-contracts` 3.8).

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Product` et `ProductKind`, avec des attributs et des numéros de série sur les produits physiques ;
  `ProductSellables`, le `SellableResolver` du cœur pour le type `product`, qui décrit une ligne dans la locale de
  l'acheteur et ne vend jamais une famille ; `ProductSchema` : un produit comme `Product` de schema.org avec son
  `Offer`, une variante avec sa famille et ses options.
- Les familles et les variantes : `Product::defineAxes()` et `Product::variant()` ; `ProductVariants`, qui crée les
  variantes d'une famille, en trouve une par ses valeurs, liste les choix de celles encore vendues, montre les attributs
  d'une variante par-dessus ceux de sa famille, transmet à ses variantes la catégorie de taxe, les canaux et les
  numéros de série d'une famille (`cascade()`), et donne l'étendue de leurs prix (`priceRange()`) ; `ProductFamilies`,
  qui liste les variantes d'une famille. `ProductSchema` reçoit les attributs à montrer.
- Les produits composés, vendus en une ligne et taxés en entier : `ProductComponent`, `Product::composeOf()` ;
  `CompositeProducts`, qui vérifie les parties selon le catalogue, sur un niveau, et les lit à partir d'une ligne de
  commande.
- `ProductTranslation`, le nom dans une locale, sur les traductions de `phil/doctrine-behaviours` ; `ProductTexts` et
  `ProductTextSet`, qui lisent une liste de noms en une requête le long d'une chaîne de repli, et la configuration
  `phil_commerce_catalog.translations.locales`.
- `ProductClassification`, les produits classés dans des catégories et des étiquettes, et
  `TaxonomyProductClassification`, son adaptateur sur `phil/taxonomy-bundle`, enregistré quand sa taxonomie l'est.
- Les canaux qui vendent un produit, et son offre dans ceux-ci — `Product::offer()`, `changeOffer()`,
  `offerThrough()`, les colonnes `visibility`, `orderable` et `price_shown`, une variante commençant à celle de sa
  famille — ; `ProductAvailability`, la `SellableAvailability` du cœur, qui répond la plus stricte des `Offer` d'un
  produit et de sa famille dans le canal, pour un produit à son prix, à un prix choisi et comme exemplaire
  communautaire, et `of()` pour un produit que contient une page.
- `ProductListing`, `ListedProduct` et `ProductPage` : les produits qu'un canal liste, jamais un produit laissé à son
  lien direct, page par page par un curseur sur l'UGS, croissant ou décroissant, avec leurs noms dans une locale ;
  `DbalProductListing`, son adaptateur sur DBAL, qui lit dix lots par page au plus, testé sur SQLite, MySQL et
  PostgreSQL.
- Les flux de produits par `phil/product-feeds`, suggéré : la configuration `phil_commerce_catalog.product_feeds` ;
  `FeedDefinition` ; `CatalogProductSource`, qui lit les produits qu'un canal liste, laisse de côté celui dont le prix
  est caché, écrit en rupture de stock celui qu'aucune commande ne peut contenir, et donne le prix le plus bas des
  carnets de prix comme prix soldé, un article que le flux ne peut porter étant laissé de côté et journalisé ;
  `ProductFeeds`, qui publie un flux par son nom ; la commande `phil:commerce-catalog:publish-feeds` ; le message
  `PublishProductFeed` et son *handler* pour Symfony Messenger, qu'envoie un horaire de Symfony Scheduler ;
  `ProductFeedController` et la route `/product-feeds/{feed}` de `config/routes.php`, qui servent le fichier d'un flux
  avec son type de média, `Last-Modified`, une étiquette d'entité de son moment et de sa taille, `304 Not Modified`, et
  le `max_age` du flux.
- `PriceBook` et `PriceTier`, par groupe de clients, canal, période et quantité ; `PriceBook::setPrice()` trouve la
  place du palier par recherche binaire dans les paliers, triés par UGS dans l'ordre des octets, puis par quantité. Un
  carnet est essayé après les carnets que nomme sa liste `after` (`after()`, `placeAfter()`, la colonne
  `after_books`) ; `PriceBookOrder` les trie avec le `BeforeAfterSorter` de Symfony, par code sinon.
  `PriceBookPrices`, le `UnitPriceResolver` du cœur, qui lit et ordonne les carnets actifs une fois, avec leurs paliers
  indexés par UGS, jusqu'à `reset()` ; l'étiquette `kernel.reset` sur le service. `PriceBookOrderMigration`, qui fait
  passer une table de carnets ordonnés par une `priority` numérique à des listes `after`, en gardant leur ordre, testée
  sur SQLite, MySQL et PostgreSQL. `starts_at` et `ends_at` ont le type DBAL `datetime_utc_immutable` : une période
  donnée dans n'importe quel fuseau horaire est écrite et relue en UTC ; le SQL est celui d'un `DATETIME`, si bien
  qu'une table créée auparavant n'a besoin d'aucune migration, mais les périodes écrites dans un autre fuseau qu'UTC
  sont converties une fois en UTC.
- Les règles de prix : `Product::payWhatYouWant()`, `fixPrice()`, `chosenPrices()`, et `PriceRuleSellables`, le
  `SellableResolver` du cœur pour `pay_what_you_want:<sku>` et `community_copy:<sku>`, et ses `SellableOptions` pour
  `pay_what_you_want` : une option de montant obligatoire, `price`, du prix de base jusqu'au maximum du produit ou au
  `pay_what_you_want.default_maximum` de la configuration, la ligne au prix de zéro et le prix choisi facturé comme
  supplément de l'option ; `reference()`, `configuration()` et `chosenPriceOf()` ; un produit sans maximum, ou dont
  l'acheteur ne choisit plus le prix, refusé avec `CatalogRefused` ; la cible de fuzz `chosen-price`, sur la valeur de
  l'option ; les exemplaires communautaires
  (`Product::offerCommunityCopies()`, `CommunityCopies`, `CommunityCopyFunding`, `CommunityCopyClaim`,
  `CommunityCopyLedger` et `DoctrineCommunityCopyLedger`), financés une fois par commande par l'`OrderPurchased` du
  cœur et réclamés un par personne sous le verrou du produit ; les traductions du domaine `phil_commerce_catalog` en
  anglais et en français. `funded_at` et `claimed_at` ont le type DBAL `datetime_utc_immutable`, écrits et relus en
  UTC.
- `CatalogRefused`.
- `ProductRepository`, `PriceBookRepository` et leurs adaptateurs Doctrine, triés par `\SortDirection` ;
  `DoctrineProductRepository` implémente aussi `ProductFamilies`.
- `PhilCommerceCatalogBundle`, alias d'extension `phil_commerce_catalog`, qui refuse de se charger sans
  `PhilCommerceBundle`.
- La recette Flex dans `recipe/0.1` : le bundle enregistré et `config/routes/phil_commerce_catalog.yaml`, les routes
  des flux de produits.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
