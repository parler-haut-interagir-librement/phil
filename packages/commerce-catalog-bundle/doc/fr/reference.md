<!-- phil-dev source-sha256=f1cbf7c9e37fb1cbdb8cb51682a76a18dc89a1f20ad9702507931badd6f5918e -->
# Référence

Chaque type public du module.

| Type | Nature | Rôle |
|---|---|---|
| `PhilCommerceCatalogBundle` | `final class`, `AbstractBundle` | Alias `phil_commerce_catalog`, avec `translations.locales`, `struck_prices`, `product_feeds`, `quick_order`, `redirects` et `product_types` ; refuse de se charger sans `PhilCommerceBundle` |
| `Domain\Model\Product` | `final class`, entité Doctrine, `Translatable` | Un produit : *SKU*, nature, nom, prix de base, catégorie de taxe, attributs, offre ; une famille et ses axes à un niveau ou à deux, une sous-famille, une variante et ses valeurs, les champs qu'elle hérite ou garde à elle, ses propriétés et son type, un produit composé et ses parties ; les numéros de série ; ses règles de prix ; son prix de détail suggéré ; depuis quand son prix de base est demandé et son prix de référence ; l'audience à laquelle sa vente est réservée ; son successeur une fois retiré pour de bon |
| `Domain\ValueObject\ReferencePrice` | `final readonly class` | Un prix que la boutique a vraiment demandé, d'un moment jusqu'à un autre ; `baseUntil()`, un prix de base jusqu'au début d'une réduction |
| `Domain\ValueObject\Audience` | `final readonly class` | Les groupes de clients et les clients auxquels une vente est réservée, annoncée aux autres ou non ; `admits()`, `restrict()` |
| `Domain\ValueObject\Shopper` | `final readonly class` | Celui qui regarde : un client ou un invité, et ses groupes de clients ; `joining()` les groupes qu'une invitation a ouverts |
| `Domain\ValueObject\ProductCode` | `final readonly class` | Un EAN, un UPC ou un ISBN, vérifié par `phil/barcode` : sa sorte, son texte et son GTIN |
| `Domain\Product\ProductCodeKind` | `enum` | `Ean`, `Upc`, `Isbn` |
| `Domain\ValueObject\SafetyInformation` | `final readonly class` | Le fabricant, la personne responsable et les avertissements par locale que le RSGP demande à un produit de montrer ; `warningsIn()` |
| `Domain\ValueObject\EconomicOperator` | `final readonly class` | Un fabricant ou une personne responsable : nom, adresse postale, adresse électronique |
| `Domain\ValueObject\Successor` | `final readonly class` | Vers où renvoie la page d'un produit retiré pour de bon : un produit, un chemin, ou aucun pour `410 Gone` |
| `Domain\Model\ProductTranslation` | `final class`, entité Doctrine, `Translation` | Le nom d'un produit dans une locale |
| `Domain\ValueObject\ProductComponent` | `final readonly class` | Une partie d'un produit composé : un *SKU* et ses unités |
| `Domain\Product\ProductKind` | énumération adossée à une chaîne | Physique, numérique, service |
| `Domain\Product\InheritedField` | énumération adossée à une chaîne | Les champs qu'une variante ou une sous-famille hérite : nom, prix, catégorie de taxe, canaux, numéros de série |
| `Domain\Model\PriceBook` | `final class`, entité Doctrine | Les prix unitaires par groupe, canal, période et quantité ; les grilles après lesquelles elle est essayée |
| `Domain\Model\CommunityCopyFunding` | `final class`, entité Doctrine | Ce qu'une commande a donné pour les copies communautaires d'un produit |
| `Domain\Model\CommunityCopyClaim` | `final class`, entité Doctrine | Une copie communautaire réclamée par une personne |
| `Domain\ValueObject\PriceTier` | `final readonly class` | Le prix unitaire d'un *SKU* à partir d'une quantité |
| `Domain\Exception\CatalogRefused` | `final class`, `DomainError` | Un prix dans une autre devise, un *SKU* pris, des valeurs de variante prises, une sous-famille qui manque, un type de produit inconnu, une partie inconnue ou imbriquée, une catégorie inconnue, une copie communautaire non offerte, épuisée ou déjà réclamée |
| `Domain\Repository\ProductRepository` | interface | Trouve et stocke les produits |
| `Application\Contract\ProductFamilies` | interface | Liste les variantes et les sous-familles d'une famille |
| `Domain\Repository\PriceBookRepository` | interface | Trouve et stocke les grilles de prix ; les grilles actives par code |
| `Application\Contract\CommunityCopyLedger` | interface | Tient le financement et les réclamations des copies communautaires, et verrouille un produit pour une réclamation |
| `Application\ProductSellables` | `final readonly class`, le `SellableResolver` du noyau | Les produits vendus sous le type `product`, décrits dans la locale de l'acheteur ; les familles et les sous-familles jamais |
| `Application\ProductVariants` | `final readonly class` | Les sous-familles et les variantes d'une famille : créées, trouvées par leurs valeurs, les choix qu'elles offrent, leurs attributs et leurs propriétés avec ceux du dessus, les champs transmis, leur fourchette de prix, les combinaisons qui manquent encore |
| `Application\Contract\ProductTypes` | interface | Les types de produit, et ce que chacun refuse dans les attributs d'un produit |
| `Application\ProductTypeChecks` | `final readonly class` | Le type d'un produit, celui de sa famille pour une variante, et ce qu'il refuse dans les attributs que montre le produit |
| `Application\PriceRuleSellables` | `final readonly class`, le `SellableResolver` et le `SellableOptions` du noyau | Un prix choisi par l'acheteur, sous `pay_what_you_want`, comme option de montant `price`, et une copie communautaire, sous `community_copy` |
| `Application\CommunityCopies` | `final readonly class`, un écouteur de `OrderPurchased` du noyau | Les copies communautaires financées par les commandes payées, comptées et réclamées |
| `Application\CompositeProducts` | `final readonly class` | Les produits composés : leurs parties vérifiées, et lues dans une ligne de commande |
| `Application\CompositeCosts` | `final readonly class`, `ProductCosts` | Le coût d'un produit, celui d'un produit composé étant la somme de celui de ses parties |
| `Application\ProductTexts` | `final readonly class` | Les noms des produits dans une locale, à partir des traductions stockées ; écrit une traduction |
| `Application\ProductTextSet` | `final readonly class` | Les noms lus pour une liste de produits |
| `Application\Contract\ProductClassification` | interface | Les produits classés dans des catégories et des étiquettes |
| `Application\ProductAvailability` | `final readonly class`, la `SellableAvailability` du noyau | Les sélections des canaux et les offres des produits, celle d'une variante rendue plus stricte par celle de sa famille et de sa sous-famille ; `of()` |
| `Application\Contract\ProductListing` | interface | Les produits qu'un canal montre, page par page |
| `Application\Contract\ShopperListing` | interface | Les produits qu'un canal montre à un acheteur, page par page |
| `Application\ProductAccess` | `final readonly class` | Ce qui est offert d'un produit à un acheteur, ses audiences, celles de sa famille et de sa sous-famille comprises ; `offerTo()`, `admits()`, `isReserved()` |
| `Application\ReservedSales` | `final readonly class`, le `SellableStock` du noyau | Une ligne réservée qui n'est plus vendue, à la revue du panier, à une commande dont l'audience n'admet ni le client ni le groupe |
| `Application\Contract\ProductCosts` | interface | Ce que coûte à la boutique une unité d'un produit |
| `Application\Contract\UnitCosts` | interface | Ce que coûte une unité d'un *SKU*, d'après les valeurs que donne le stock |
| `Application\ListedProduct` | `final readonly class` | Un produit comme le montre une liste, lu sans son entité, avec ce que lit un prix barré (`pricedSince`, `referencePrice`) et si sa vente est réservée (`reserved`) ; `isFamily()`, `value()`, `named()`, `basePriceUntil()` |
| `Application\ProductPage` | `final readonly class` | Une page de produits et le curseur de la suivante |
| `Application\PriceBookPrices` | `final class`, le `UnitPriceResolver` du noyau, étiqueté `kernel.reset` | Les prix des grilles, les grilles actives lues et classées une seule fois jusqu'à `reset()` |
| `Application\PriceRulePreview` | `final readonly class` | Les prix unitaires de lignes avant et après le changement d'une grille, sans rien écrire ; `compare()` |
| `Application\Rules\SaleFacts` | `final class` | Les faits d'une vente que lit une règle, par constante ; `of()`, `ofPricing()` |
| `Application\Rules\SaleConditions` | `final class` | Lit et écrit les conditions enregistrées avec les types permis ; `read()`, `canonical()`, `write()`, `reset()` |
| `Application\Rules\RuledChoices` | `final class` | Les modes de paiement ou de livraison qu'une vente peut choisir ; `eligible()`, `allows()`, `why()` |
| `Application\PriceBookOrder` | `final class` | L'ordre dans lequel les grilles de prix sont essayées, à partir de leurs listes `after` |
| `Application\ProductSchema` | `final class` | Un produit comme un `Product` de schema.org avec son `Offer`, une variante avec sa famille, les attributs donnés, le prix barré |
| `Application\StruckPrices` | `final readonly class` | Le prix qu'une page barre à côté du prix qu'elle montre : un prix de référence demandé assez longtemps et assez récemment, ou aucun |
| `Infrastructure\Taxonomy\TaxonomyProductClassification` | `final readonly class` | `ProductClassification` sur `phil/taxonomy-bundle`, un produit étant la ressource `phil_commerce_product` |
| `Infrastructure\Doctrine\BinaryKeysListener` | `final readonly class` | Les demandeurs d'exemplaires communautaires et les commandes qui les financent en `utf8mb4_bin` sur MySQL et MariaDB, au `loadClassMetadata` de l'ORM |
| `Infrastructure\Doctrine\DoctrineProductRepository` | `final readonly class` | Les produits et les variantes d'une famille par le gestionnaire d'entités |
| `Infrastructure\Doctrine\DoctrinePriceBookRepository` | `final readonly class` | Les grilles de prix par le gestionnaire d'entités |
| `Infrastructure\Doctrine\DoctrineCommunityCopyLedger` | `final readonly class` | Les copies communautaires par le gestionnaire d'entités, additionnées et comptées en SQL |
| `Infrastructure\Doctrine\PriceBookOrderMigration` | `final class` | Fait passer une table de grilles classées par `priority` aux listes `after`, depuis une migration de l'application |
| `Infrastructure\Doctrine\DbalProductListing` | `final readonly class` | `ProductListing` et `ShopperListing` sur DBAL, par un curseur sur le *SKU* ; les sous-familles laissées de côté |
| `Infrastructure\Redirects\WithdrawnProductRedirects` | `final readonly class`, `RedirectProvider` de `phil/redirects-bundle` | Un `301` de la page d'un produit retiré pour de bon vers celle de son successeur, ou un `410 Gone` |
| `Infrastructure\Redirects\WithdrawalListener` | `final readonly class`, un écouteur Doctrine | Jette la table des redirections quand un retrait change |
| `Infrastructure\CustomFields\CustomFieldsProductTypes` | `final readonly class`, `ProductTypes` | Les types de produit comme trousses d'un schéma de `phil/custom-fields-bundle`, vérifiés par son validateur |
| `Infrastructure\Logistics\LogisticsLineShipping` | `final readonly class`, `LineShipping` de `phil/commerce-logistics-bundle` | Seul un produit physique s'expédie ; une ligne d'un autre module, ou d'un produit retiré du catalogue, s'expédie |
| `Infrastructure\Logistics\LogisticsUnitCosts` | `final readonly class`, `UnitCosts` | Les coûts unitaires du calcul des coûts de `phil/commerce-logistics-bundle` |
| `Infrastructure\QuickOrder\DbalGtinIndex` | `final readonly class`, `GtinIndex` de `phil/commerce-quick-order-bundle` | Les produits par les GTIN de leurs attributs, dans `phil_commerce_catalog_gtin` ; `index()`, `forget()`, `rebuild()` |
| `Infrastructure\QuickOrder\GtinIndexListener` | `final readonly class`, un écouteur Doctrine | Tient l'index à jour des produits que l'ORM écrit, et ajoute sa table au schéma |
| `Infrastructure\QuickOrder\RebuildGtinIndexCommand` | `final readonly class`, une commande invocable | `phil:commerce-catalog:rebuild-gtin-index` |
| `Infrastructure\ProductFeeds\FeedDefinition` | `final readonly class` | Un flux de la configuration ; `address()` remplit un gabarit |
| `Infrastructure\ProductFeeds\CatalogProductSource` | `final readonly class`, le `ProductSource` de `phil/product-feeds` | Les produits qu'un canal liste avec leur prix, comme les articles d'un flux |
| `Infrastructure\ProductFeeds\ProductFeeds` | `final readonly class` | Publie les flux de la configuration par nom ; `names()`, `definition()`, `publish()` |
| `Infrastructure\ProductFeeds\PublishProductFeed` | `final readonly class` | Le message qui demande un flux, par son nom |
| `Infrastructure\ProductFeeds\PublishProductFeedHandler` | `final readonly class` | Publie le flux qu'un message nomme |
| `Infrastructure\ProductFeeds\PublishProductFeedCommand` | `final readonly class`, une commande invocable | `phil:commerce-catalog:publish-feeds [feed…]` |
| `Infrastructure\Http\ProductFeedController` | `final readonly class`, un contrôleur | Sert le fichier d'un flux à `/product-feeds/{feed}`, avec ses en-têtes de cache |

Voyez [scope.md](scope.md) pour ce qui n'est pas commencé.
