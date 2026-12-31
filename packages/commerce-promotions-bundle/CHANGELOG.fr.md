<!-- phil-dev source-sha256=fd52afaded9cfc6f546ad982ef8dc28b050932d3867f41d7964c8b6f67c1d5c5 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-promotions-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.1-alpha.

### Modifié

- Accepte `phil/doctrine-behaviours` 0.5, la version mineure qu'ouvre sa branche principale, en plus de 0.4.
- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

## 0.4.0-alpha - 2026-12-29

### Sécurité

- **Migration.** Sur MySQL et MariaDB, les utilisations d'une promotion par `Ann` ne comptent plus contre `ann`, et la
  commande `a-1` utilise une promotion que `A-1` a utilisée : `BinaryKeysListener` donne à `customer` et à
  `order_number` la collation `utf8mb4_bin` dans les deux tables. Voir [Mise à niveau vers la
  0.4](doc/fr/installation.md#mise-à-niveau-vers-la-04).
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-logistics-bundle` avant la 0.7 : sur MySQL et MariaDB, les réservations et les envois de la
  commande `A-1` étaient pris pour ceux de `a-1`. Exécutez sa migration sur MySQL et MariaDB.
- Demande `phil/commerce-catalog-bundle` 0.4, et n'accepte plus les versions antérieures, où, sur MySQL et MariaDB,
  l'exemplaire communautaire de `Ann` était pris pour celui de `ann`. Exécutez sa migration sur MySQL et MariaDB.

### Modifié

- Demande `doctrine/dbal` 4.6 par son nom, qui venait jusqu'ici avec l'ORM.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.3.1-alpha - 2026-12-26

### Modifié

- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.
- Exige au moins `phil/commerce-catalog-bundle` 0.3.2-alpha, sa dernière version de sécurité ; les versions antérieures,
  qui acceptent un `phil/redirects-bundle` dont l'export CSV pouvait exécuter une cellule comme une formule, ne sont
  plus acceptées.

## 0.3.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 au lieu de `phil/ddd-bundle` : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`. Le bundle exige toujours `phil/ddd-bundle` 0.5,
  le vocabulaire commun des bundles qui ont une couche Domain, qui exige `phil/ddd`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-catalog-bundle` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.
- Exige `phil/doctrine-behaviours` 0.4.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.2.0-alpha - 2026-12-16

### Ajouté

- Achetez X, obtenez Y à deux listes : `Promotion::buyXGetY()` donne Y unités de sa seconde liste pour chaque X unités
  achetées de la première, à une part retranchée (offertes par défaut), les moins chères d'abord, jusqu'à
  `maximumGifts` par commande. Aucun produit n'est sur les deux listes.
- Lignes offertes plafonnées par le stock : `PromotionGifts::offers()` dit, pour chaque produit de la seconde liste,
  les unités encore dues à un panier au-delà de celles qu'il contient, et celles que couvre chaque `SellableStock` du
  noyau. Une offre à court sert à avertir l'acheteur ; la commande n'est jamais retenue.
  `PromotionEvaluator::owedGifts()` donne les unités dues, pesées dans l'ordre et avec les exclusions d'`evaluate()`.
- Un prix unitaire fixe : `Promotion::fixedUnitPrice()` vend chaque unité admissible à ce prix ; une ligne déjà moins
  chère garde le sien.
- Une part retranchée plafonnée : `Promotion::percentOff()` prend un maximum en `Money`, réparti sur les lignes au
  prorata de ce qu'il en reste quand les parts le dépassent.
- Les produits en solde exclus : `when(excludesOnSale: true)` ne remise ni ne compte un produit vendu sous son prix de
  base au catalogue, ni un produit que le catalogue ne sait pas chiffrer.

### Modifié

- `PromotionEvaluator` prend le `ProductRepository` du catalogue, en dernier argument et facultatif ; sans lui, une
  promotion qui exclut les produits en solde n'en remise aucun.
- La table `phil_commerce_promotion` gagne les colonnes `excludes_on_sale`, `maximum_discount` et `maximum_gifts` :
  la migration Doctrine de l'application les ajoute (`doctrine:migrations:diff`) ; les promotions enregistrées gardent
  leur comportement.
- Exige `phil/commerce-catalog-bundle` 0.2, `phil/ddd-bundle` 0.4 et `phil/money` 0.2, les versions mineures publiées le
  2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/commerce-catalog-bundle` 0.2.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.1.5-alpha - 2026-12-11

### Ajouté

- Un plancher de marge (LS-08) : `margin_floor`, désactivé par défaut, fixe la marge la plus basse qu'une ligne garde
  une fois ses promotions cumulées, sur le prix remisé et d'après les `ProductCosts` du catalogue. `refuse` ramène les
  rabais au plancher, la dernière promotion d'abord ; `warn` les garde, et `MarginFloor::breaches()` nomme les lignes
  sous le plancher, avec ce que chacune vaut, son plancher et son coût, pour que la caisse ou l'administration
  avertisse. Une ligne dont le coût est inconnu, ou dans une autre devise, n'a pas de plancher.

### Modifié

- `PromotionProcessor` prend un `MarginFloor` facultatif, en dernier argument.

- Exige `phil/doctrine-behaviours` 0.4.0-alpha, publiée en même temps que cette version ; les versions antérieures ne
  sont plus acceptées.

## 0.1.4-alpha - 2026-12-08

### Sécurité

- Exige `phil/commerce-bundle` 0.5.5-alpha, dont le webhook de paiement refuse un corps annoncé trop long avant de le
  lire, et dont les messages ne copient plus l'adresse d'un client ; les versions antérieures ne sont plus acceptées.
- Exige `phil/doctrine-behaviours` 0.3.2-alpha, dont `Tree::children()` et `Tree::descendants()` échappent les jokers du
  chemin sous lequel ils lisent ; les versions antérieures ne sont plus acceptées.
- Exige `phil/commerce-catalog-bundle` 0.1.4-alpha, qui n'accepte plus les versions de `phil/commerce-bundle`
  antérieures à son correctif de sécurité ; les versions antérieures ne sont plus acceptées.

### Corrigé

- Une promotion exclusive qui donne quelque chose est maintenant la seule que reçoit la commande : elle arrêtait les
  promotions après elle, mais gardait celles essayées avant elle, et était pesée sur ce qu'elles laissaient. Un rabais
  de membre de 10 % essayé avant une remise exclusive de 15,00 à partir de 100,00 donnait à une commande de 110,00 ses
  seuls 11,00, la promotion exclusive tombant sous son minimum ; la commande reçoit maintenant les 15,00 seuls. La
  promotion exclusive est pesée sur les lignes avant toute promotion, et aucune promotion écartée n'entre en conflit
  avec elle.

## 0.1.3-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-catalog-bundle` 0.1.3-alpha, qui n'accepte plus les versions vulnérables de ses propres
  dépendances ; les versions antérieures ne sont plus acceptées.
- Exige `phil/commerce-bundle` 0.5.4-alpha, qui borne le corps d'un webhook de paiement qu'il lit avant que la
  passerelle le vérifie, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `phil/doctrine-behaviours` 0.3,
  `symfony/translation-contracts` 3.8) et de chaque dépendance de développement (`doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

### Corrigé

- Il exige `phil/commerce-bundle` 0.4, la version publiée le 2026-11-20, à côté de laquelle son exigence de 0.2 ou 0.3
  l'empêchait de s'installer.

### Modifié

- Il exige `phil/commerce-bundle` 0.5, la version mineure publiée le même soir.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Promotion`, `PromotionAction` et `PromotionCode` : une part en moins, un montant en moins, N pour X, un prix pour
  chaque lot complet de `BundleGroup`s, la livraison gratuite ; des conditions de produits et de produits exclus, de
  canaux, de groupes de clients, de modes de livraison, de produits possédés, de code, de période, d'utilisations en
  tout et par client, de minimum, `after` et `incompatibleWith` ; `claim()`, qui ne compte que sous la limite, et
  `Promotion::release()` ; `relabel()`. La période, `starts_at` et `ends_at`, a le type DBAL
  `datetime_utc_immutable` : donnée dans n'importe quel fuseau horaire, écrite et relue en UTC ; le SQL est celui d'un
  `DATETIME`, donc une table créée avant n'a besoin d'aucune migration, mais les périodes écrites dans un autre fuseau
  horaire que l'UTC sont converties une fois en UTC.
- `PromotionTranslation`, le libellé dans une langue, sur les traductions de `phil/doctrine-behaviours` ;
  `PromotionTexts` et `PromotionTextSet`, qui lisent une liste de libellés en une requête le long d'une chaîne de
  repli, et la configuration `phil_commerce_promotions.translations.locales`.
- `PromotionRedemption`, avec le client, et `PromotionCustomerUse` ; `PromotionRefused`.
- `PromotionOrder`, qui trie les promotions par code puis par leurs listes `after` avec le `BeforeAfterSorter` de
  Symfony, et écarte une boucle.
- `PromotionEvaluator`, qui lit les lignes, le canal, le groupe de clients, le client, le mode de livraison et la devise
  de la commande une fois par évaluation, reconnaît les codes promotionnels quelle que soit la casse saisie par
  l'acheteur, chacun cherché une seule fois, garde le rabais de chaque lot sur la ligne propre à chaque produit, et
  libelle les rabais dans la langue de l'acheteur ; `PromotionEvaluator::originOf()` et l'origine de chaque rabais,
  `promotion:<code>[:<promotion code>]`.
- `CustomerOwnership`, le port qu'une application implémente pour les promotions des propriétaires d'un produit.
- `PromotionProcessor`, l'`OrderProcessor` du noyau, avant son `TaxOrderProcessor`, son `ManualDiscountProcessor` et le
  `ShippingProcessor` du module de logistique ; `FreeShippingProcessor`, après celui-ci, qui renonce aux frais de
  livraison sous le libellé et l'origine de la promotion.
- `Promotions`, pour les lots de codes et le compte des utilisations : `redeem()` compte ce que la commande passée a
  reçu, d'après les origines de ses rabais, une fois par commande, un appel répété compris, même pour une promotion
  retirée depuis la commande, pour le client aussi, et retourne les utilisations qu'il a ajoutées.
- `PromotionRepository`, avec `claimUse()`, `customerUses()`, `claimCustomerUse()`, `findRedemption()` et
  `addRedemption()`, et son adaptateur Doctrine. Les utilisations des promotions, des codes et des clients sont
  réclamées par un `UPDATE` atomique contre leurs limites, à l'intérieur de la transaction de la commande.
- `PhilCommercePromotionsBundle`, alias d'extension `phil_commerce_promotions`, qui refuse de se charger sans
  `PhilCommerceBundle` et `PhilCommerceCatalogBundle`.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, ses valeurs par défaut n'exigeant aucun fichier de
  configuration.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
