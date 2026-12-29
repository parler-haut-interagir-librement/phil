<!-- phil-dev source-sha256=e3c4145828160815806b85c06f5a737b77f628c677dedfc6f8ee12cbe46460a0 -->
# Produits

Un produit est nommé par son *SKU* (unité de gestion de stock, ou *UGS*) et vendu au noyau sous le type de référence
`product` : `product:DICE-D20` est une unité à son prix de base — ou à celui d'une grille de prix — dans sa catégorie
de taxe.

```php
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\Money\Currency;
use Phil\Money\Money;

$dice = Product::create('DICE-D20', ProductKind::Physical, 'Dé à 20 faces', Money::of(499, Currency::of('CAD')), 'goods');
$dice->describe('colour', 'rouge');
$products->add($dice); // ProductRepository; the application commits its unit of work
```

| Membre | Règle |
|---|---|
| `sku` | Jusqu'à 64 lettres, chiffres, `.`, `_` ou `-`, commençant par une lettre ou un chiffre |
| `kind` | `Physical` (expédié ; le module de logistique compte son stock), `Digital`, `Service` (ni expédiés ni comptés dans l'état des expéditions d'une commande) |
| `name()`, `rename()` | De 1 à 255 caractères, pas vide : la description de la ligne de commande |
| `price`, `reprice()` | Zéro ou plus, dans la devise du produit : le prix de base ; un changement de prix daté garde le prix qu'il remplace comme prix de référence — voyez [Prix barrés](struck-prices.md) |
| `pricedSince()`, `referencePrice()`, `recordReferencePrice()`, `basePriceUntil()` | Depuis quand le prix de base est demandé, et le dernier prix que la boutique a vraiment demandé avant lui — voyez [Prix barrés](struck-prices.md) |
| `taxCategory()`, `classify()` | De 1 à 64 caractères : la catégorie que lisent les taux de taxe du noyau |
| `attributes()`, `attribute()`, `describe()` | Des noms d'au plus 64 lettres minuscules, chiffres ou `_` ; des valeurs de 1 à 255 caractères ; `null` en retire une |
| `channels()`, `sellThrough(list)`, `isSoldThrough(channel)` | Les canaux qui le vendent ; tous les canaux quand la liste est vide ; une commande sans canal n'obtient que ce que vendent tous les canaux |
| `offer()`, `changeOffer(Offer)`, `offerThrough(channel)` | Ce qu'offrent d'un produit les canaux qui le vendent : listé, commandable et avec prix par défaut ; caché là où il est retiré ou hors de la sélection ; une variante commence avec l'offre de sa famille |
| `withdraw()`, `restore()` | Un produit retiré n'est pas vendu : le noyau ne trouve rien pour sa référence |
| `defineAxes()`, `axes()`, `isFamily()` | Une famille, choisie par ses variantes et jamais vendue elle-même — voyez [Variantes et produits composés](variants-and-composites.md) |
| `family()`, `options()` | La famille d'une variante, et sa valeur sur chaque axe |
| `composeOf()`, `components()`, `isComposite()` | Un produit composé et ses parties |
| `trackSerialNumbers(bool)`, `tracksSerialNumbers()` | Chaque unité vendue porte un numéro de série ; produits physiques seulement ; une variante prend celui de sa famille |
| `payWhatYouWant()`, `fixPrice()`, `offerCommunityCopies()` | Les règles de prix — voyez [Règles de prix](price-rules.md) |
| `suggestRetailPrice(?Money)`, `suggestedRetailPrice()` | Le prix de détail que suggère son fabricant ou son distributeur, plus que zéro, dans la devise du produit ; `null` l'oublie. Il ne fixe jamais le prix d'une ligne |

**Le prix de détail suggéré** est celui que suggère un fabricant ou un distributeur ; il est gardé à côté du prix de
base et relu, et ni le noyau ni les grilles de prix ne s'en servent pour fixer le prix d'une ligne. Il n'est jamais
barré comme un prix que la boutique a demandé : un prix barré se compare à un prix de référence
([Prix barrés](struck-prices.md)). Une variante a le sien, jamais celui de sa famille.

**Les numéros de série** sont tenus avec le stock du module de logistique, qui enregistre le numéro de chaque unité ;
le catalogue dit quels produits en portent un, pour que l'application le demande à une vente ou à une réception.

## Les offres

Un produit est offert par l'`Offer` du noyau : une `Visibility`, puis si le panier le prend et si son prix est montré.

| Offre | Sa page | Les listes et la recherche | Son prix | Le panier |
|---|---|---|---|---|
| `Offer::full()`, la valeur par défaut | Montrée | Listé | Montré | Le prend |
| `Offer::of(Visibility::Unlisted)` | Montrée par son lien direct : une édition de congrès, une prévente | Absent | Montré | Le prend |
| `Offer::of(Visibility::Listed, orderable: false)` | Montrée : épuisé pour de bon | Listé | Montré | Le refuse |
| `Offer::of(Visibility::Listed, orderable: false, priceShown: false)` | Montrée : une annonce | Listé | Caché | Le refuse |
| `Offer::hidden()` | Absente | Absent | Caché | Le refuse |

```php
use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;

$dice->changeOffer(Offer::of(Visibility::Listed, orderable: false)); // its page stays, without a button to buy it
$preview->changeOffer(Offer::of(Visibility::Unlisted));             // sold to whoever has the link
```

Dans un canal, l'offre est celle du produit, sauf si le produit est retiré ou hors de la sélection du canal — il y est
alors caché. Une variante est offerte au plus strict de sa propre offre et de celle de sa famille : une famille cachée
cache ses variantes, une famille laissée à son lien direct les y laisse, une famille non commandable les rend non
commandables. Une nouvelle variante commence avec l'offre de sa famille.

`ProductAvailability` répond à `SellableAvailability` du noyau avec cette offre, pour le produit, son prix choisi
— `pay_what_you_want:<sku>` — et ses copies communautaires. Les pages la lisent par
`SellableOffers::of($reference, $channel)` du noyau — ou par `ProductAvailability::of($product, $channel)` pour un
produit qu'elles tiennent déjà — : elles listent un produit
`isListed()`, montrent la page de celui qui est `isReachable()`, son prix quand `priceShown`, le bouton qui l'achète
quand `orderable`, et répondent qu'un produit caché est introuvable. Le panier refuse ce qui n'est pas `orderable` par
`NotSoldThere`, au travers d'`OrderModifier`.

La vente d'un produit peut être réservée à une audience, et son offre dépend alors de qui regarde :
`ProductAccess::offerTo()` la donne pour un acheteur — voyez [Ventes réservées et produits retirés](reserved-sales.md).

## Les listes de produits

`ProductListing` liste les produits qu'un canal liste — jamais un produit laissé à son lien direct —, page par page,
pour une page de catalogue ou un flux de n'importe quelle longueur. `DbalProductListing` les lit sur DBAL, sans entités,
par *SKU* : le curseur d'une page nomme l'endroit où la suivante commence.

```php
$page = $listing->page('web', after: null, limit: 50, locale: 'fr');

foreach ($page->products as $product) { // ListedProduct
    // $product->sku, ->name, ->price, ->offer, ->value('colour')
    $struck = $struckPrices->of($product, $product->price, $clock->now()); // a price actually charged, or null
}

$next = $listing->page('web', after: $page->next, limit: 50, locale: 'fr'); // none once $page->next is null
```

| Argument | Règle |
|---|---|
| `channel` | Le canal dont la sélection est listée ; `null` liste ce que vendent tous les canaux |
| `after` | Le curseur de la page précédente, `ProductPage::$next` |
| `limit` | De 1 à 500 produits |
| `locale` | Les noms dans cette locale, le long de la chaîne de `translations.locales` ; le nom propre de chaque produit sinon |
| `families` | Si les familles sont listées à côté de leurs variantes ; `true` par défaut |
| `direction` | `\SortDirection::Ascending` par *SKU* par défaut, ou `Descending` |

Un produit est listé quand il est actif, dans la sélection du canal, et que ni lui ni sa famille n'est caché ; il vient
avec le plus strict des deux niveaux. Les produits actifs qui ne sont pas cachés sont lus par lots de la taille de la
page, et la sélection, gardée en JSON, est vérifiée sur chaque rangée ; une page lit dix lots au plus, si bien qu'un
canal qui vend peu de produits parmi beaucoup peut obtenir une page courte, dont le curseur se lit quand même. Les noms
d'une page arrivent en une seule requête. Chaque produit porte, depuis sa rangée, depuis quand son prix de base est
demandé et son prix de référence : `StruckPrices` barre à côté de lui le prix qu'il barrerait à côté de l'entité
([struck-prices.md](struck-prices.md)).

Un produit est retiré plutôt que supprimé, pour que les commandes et les reçus qui le nomment gardent leur sens ; retiré
pour de bon, il nomme vers où renvoie son ancienne page — voyez [Ventes réservées et produits retirés](reserved-sales.md#un-produit-retiré-pour-de-bon).

Un produit réservé est listé comme le voit un invité — seulement quand son audience est annoncée, alors non
commandable —, et porte `reserved` ; `ShopperListing::pageFor()` liste ce que voit un acheteur.

## Stockage

Avec DoctrineBundle, un produit est une rangée de `phil_commerce_catalog_product`.

| Colonne | Type | Contient |
|---|---|---|
| `sku` | `VARCHAR(64)`, clé primaire | Le *SKU* |
| `kind` | `VARCHAR(16)` | `physical`, `digital` ou `service` |
| `name` | `VARCHAR(255)` | Le nom |
| `price`, `currency` | `BIGINT`, `CHAR(3)` | Le prix de base, en unités mineures |
| `tax_category` | `VARCHAR(64)` | La catégorie de taxe |
| `attributes` | JSON | Attribut → valeur |
| `channels` | JSON | Les canaux qui le vendent |
| `visibility` | `VARCHAR(16)`, `listed` par défaut | `listed`, `unlisted` ou `hidden` |
| `orderable`, `price_shown` | `BOOLEAN`, `true` par défaut | Si le panier le prend, si son prix est montré |
| `active` | `BOOLEAN`, indexé | `false` une fois retiré |
| `family` | `VARCHAR(64)`, nullable, indexé | Le *SKU* de la famille d'une variante |
| `axes` | JSON | Les axes d'une famille, dans l'ordre |
| `options` | JSON | Axe → valeur d'une variante |
| `first_level` | JSON, nullable | Les axes qu'une famille à deux niveaux donne à ses sous-familles |
| `sub_family` | `BOOLEAN`, `false` par défaut | S'il s'agit d'une sous-famille |
| `parent_sku` | `VARCHAR(64)`, nullable | Le *SKU* de la sous-famille d'une variante |
| `own_fields` | JSON, nullable | Les champs hérités qu'une variante ou une sous-famille garde à elle ; aucun pour une variante stockée avant la 0.2.0-alpha, qui garde son nom et son prix |
| `properties` | JSON, nullable | Les attributs qui sont ses propriétés |
| `product_type` | `VARCHAR(64)`, nullable | Son type, une trousse de champs personnalisés |
| `components` | JSON | Les parties d'un produit composé : *SKU* et unités |
| `serial_numbers` | `BOOLEAN` | Si chaque unité porte un numéro de série |
| `pay_what_you_want` | `BOOLEAN` | Si l'acheteur choisit le prix |
| `suggested_price`, `maximum_price` | `BIGINT`, nullable | Le prix montré d'abord et le plus haut, en unités mineures ; sans maximum, le `pay_what_you_want.default_maximum` de la configuration borne le prix |
| `community_copy_price` | `BIGINT`, nullable | Le prix d'une copie communautaire, en unités mineures |
| `suggested_retail_price` | `BIGINT`, nullable | Le prix de détail suggéré, en unités mineures, dans la devise du produit |
| `priced_since` | `DATETIME`, nullable | Depuis quand le prix de base est demandé, en UTC |
| `reference_price` | `BIGINT`, nullable | Le dernier prix demandé avant le prix de base, en unités mineures |
| `reference_charged_from`, `reference_charged_until` | `DATETIME`, nullable | La période où il a été demandé, en UTC |
| `audience` | JSON, nullable | L'audience à laquelle sa vente est réservée ; `null` pour une vente ouverte à tous |
| `successor` | `VARCHAR(300)`, nullable | Vers où renvoie son ancienne page une fois retiré pour de bon |
| `codes` | JSON, nullable | Son EAN, son UPC et son ISBN, par sorte |
| `safety` | JSON, nullable | Ses informations de sécurité pour l'Union européenne |

Une table créée pour 0.1.0-alpha gagne la colonne `suggested_retail_price`, et une table créée avant la 0.1.4-alpha les
colonnes `priced_since`, `reference_price`, `reference_charged_from` et `reference_charged_until`, et une table créée
avant la 0.2.0-alpha les colonnes `audience`, `successor`, `first_level`, `sub_family`, `parent_sku`, `own_fields`,
`properties`, `product_type`, `codes` et `safety`, nulles ou à `false` pour les rangées existantes. Rien d'autre ne change : générez la
migration avec `doctrine:migrations:diff` de Doctrine, ou lisez-la d'abord avec `doctrine:schema:update --dump-sql`.

Le nom d'un produit dans les autres locales est une rangée de `phil_commerce_catalog_product_translation` par locale :
voyez [Noms et classement](names-and-classification.md).

## Trouver un produit par son code-barres

Quand `phil/commerce-quick-order-bundle` est enregistré, un acheteur colle ou lit le GTIN, l'UPC, l'EAN ou l'ISBN
imprimé sur un produit. `DbalGtinIndex` garde ceux des attributs que nomme `quick_order.gtin_attributes` — `gtin` par
défaut — dans `phil_commerce_catalog_gtin`, une rangée par code et par produit :

| Colonne | Type | Contient |
|---|---|---|
| `gtin` | `CHAR(14)`, clé primaire avec `sku` | Le code en quatorze chiffres, de sorte qu'un EAN-13, son UPC-A et l'ISBN imprimé comme lui soient un seul code |
| `sku` | `VARCHAR(64)`, indexé, `utf8mb4_bin` sur MySQL | Le SKU du produit |

Ses codes sont indexés aussi, quels que soient les attributs. `GtinIndexListener` réécrit les rangées d'un produit dans le *flush* qui le persiste ou le modifie, et les retire avec le
produit ; une valeur qui n'est ni un GTIN ni un ISBN est laissée de côté, et un code peut nommer plusieurs produits,
parmi lesquels l'acheteur choisit alors. L'écouteur ajoute la table au schéma de l'ORM : générez la migration avec
`doctrine:migrations:diff`, puis remplissez-la une fois à partir des produits déjà enregistrés, et de nouveau après
avoir changé les attributs :

```bash
php bin/console phil:commerce-catalog:rebuild-gtin-index
```

Un produit écrit dans la table sans l'ORM — une importation en SQL — est indexé par la même commande.

## Codes commerciaux

Outre son SKU, un produit est connu par un EAN, un UPC et un ISBN au plus, chacun un `ProductCode` lu et vérifié par
`phil/barcode` 0.2.0-alpha ou plus récent. Le catalogue garde la forme que les gens voient — les 13 ou 8 chiffres d'un
EAN, l'UPC-A d'un UPC-E, l'ISBN-13 d'un ISBN-10 — et compare par les quatorze chiffres du GTIN, de sorte que l'EAN-13 et
l'UPC-A d'un même article soient un seul code. Une variante a ses propres codes, jamais ceux de sa famille.

```php
use Phil\CommerceCatalogBundle\Domain\Product\ProductCodeKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ProductCode;

$product->identifyBy(ProductCode::isbn('0-306-40615-2'), ProductCode::upc('0 36000 29145 2'));

$product->code(ProductCodeKind::Isbn)?->text;   // "9780306406157"
$product->codes();                              // the UPC, then the ISBN
$product->identifyBy();                         // none any more
```

Un chiffre de contrôle faux, un code de mauvaise longueur ou deux codes d'une même sorte lèvent `InvalidValue`. L'index
GTIN de la commande rapide lit les codes à côté des attributs.

## Informations de sécurité (RSGP)

Un produit vendu à distance dans l'Union européenne montre ce que demande le règlement relatif à la sécurité générale
des produits (UE 2023/988, art. 19) : son fabricant, la personne responsable de lui dans l'Union quand le fabricant est
établi hors de celle-ci, et ses avertissements ou informations de sécurité dans les langues des pays où il est vendu.
Chaque personne est un `EconomicOperator` — un nom ou une marque, une adresse postale, et une adresse courriel ou une
page `https://` — ; tout se saisit à la main, aucun registre public ne répondant à ces questions.

```php
use Phil\CommerceCatalogBundle\Domain\ValueObject\EconomicOperator;
use Phil\CommerceCatalogBundle\Domain\ValueObject\SafetyInformation;

$product->informOnSafety(new SafetyInformation(
    manufacturer: new EconomicOperator('Dés inc.', "1 rue des Dés\nMontréal QC H2X 1Y1\nCanada", 'info@example.ca'),
    responsiblePerson: new EconomicOperator('Représentant UE SARL', "2 rue de l'Europe\n75001 Paris\nFrance", 'https://example.eu/contact'),
    warnings: ['fr' => 'Petites pièces : ne convient pas aux enfants de moins de 3 ans.', 'en' => 'Small parts: not for children under 3.'],
));

$product->safetyInformation()?->warningsIn('fr-BE');   // the French warnings, fr-BE falling back on fr
```

Une variante n'hérite pas des informations de sa famille : la page lit celles de la famille quand la variante n'en a
pas. Des informations enregistrées devenues illisibles se lisent comme aucune.

## schema.org

```php
$data = ProductSchema::of($product, $productUrl, $priceForTheVisitor, $nameInThePagesLocale, $variants->attributesOf($product), $struck, $access->offerTo($product, $channel, $shopper));
// all optional but the product
```

Un `Product` — nom, *SKU*, page, chaque attribut donné (les siens par défaut) et chaque option d'une variante comme une
`PropertyValue`, la famille d'une variante comme `inProductGroupWithID` — avec son `Offer` : le prix donné (d'une grille
de prix ou après une promotion), sinon le prix de base, comme `price` et `priceCurrency` de `phil/money`, et
`availability` à `InStock`, à `OutOfStock` quand on ne peut pas le commander, ou à `Discontinued` une fois le produit
retiré, et le prix barré, venu de `StruckPrices`, comme un `StrikethroughPrice`
([Prix barrés](struck-prices.md#schemaorg)). Passez l'offre du canal dans `offer` ; sans elle, celle du produit est lue.
L'application l'imprime en JSON-LD avec `JSON_HEX_TAG`.
