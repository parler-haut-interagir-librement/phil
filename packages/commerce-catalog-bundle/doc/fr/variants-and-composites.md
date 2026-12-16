<!-- phil-dev source-sha256=a66ffb325c83e91267dba4bc3d4048174c8a28ec55a49030fcd24a2615b8a8ea -->
# Variantes et produits composés

## Familles et variantes

Une **famille** nomme les axes selon lesquels ses variantes diffèrent — un t-shirt par taille et par couleur —, dans
l'ordre où un acheteur les choisit. On la choisit par ses variantes et elle n'est jamais vendue elle-même : le noyau
ne trouve rien pour sa référence. Une **variante** est un produit à part entière, avec son *SKU*, son prix, ses canaux
et son stock, qui donne à chaque axe de sa famille une valeur.

```php
use Phil\CommerceCatalogBundle\Application\ProductVariants;

$shirt = Product::create('TEE01', ProductKind::Physical, 'T-shirt', Money::of(2_500, Currency::of('CAD')), 'goods');
$shirt->defineAxes(['size', 'colour']);
$products->add($shirt);

$variants->create($shirt, 'TEE01-M-BLACK', ['size' => 'M', 'colour' => 'black']);           // "T-shirt — M / black", 25.00
$variants->create($shirt, 'TEE01-XXL-BLACK', ['size' => 'XXL', 'colour' => 'black'], Money::of(2_800, Currency::of('CAD')));

$variants->find($shirt, ['colour' => 'black', 'size' => 'M']);   // the variant, whatever order the values come in
$variants->choices($shirt);                                      // ['size' => ['M', 'XXL'], 'colour' => ['black']]
```

| Règle | |
|---|---|
| Axes | Jusqu'à 5, chacun d'au plus 64 lettres minuscules, chiffres ou `_`, commençant par une lettre ; une variante ou un produit composé n'en nomme aucun |
| Valeurs | Une par axe, de 1 à 64 caractères, pas vide ; aucune autre option |
| Une variante prend | La nature et l'offre de sa famille ; son nom, son prix, sa catégorie de taxe, ses canaux et ses numéros de série sont hérités, champ par champ — le nom est celui de la famille suivi de ses valeurs : voir plus bas |
| `ProductVariants::create()` | Refuse un *SKU* déjà pris et une seconde variante de la famille avec les mêmes valeurs, retirées comprises |
| `ProductVariants::choices()` | Les valeurs des variantes encore vendues, axe par axe, chacune une fois, dans l'ordre des *SKU* des variantes |
| `ProductVariants::missingCombinations()` | Les combinaisons de valeurs qu'aucune variante n'a encore, retirées comprises : voir plus bas |

### Les combinaisons manquantes

Un formulaire qui crée des variantes en lot n'offre que les combinaisons qui manquent à la famille :

```php
$variants->missingCombinations($shirt, ['size' => ['S', 'M', 'L'], 'colour' => ['black', 'white']]);
// [['size' => 'S', 'colour' => 'black'], ['size' => 'S', 'colour' => 'white'], ...], without M / black, which exists
$variants->missingCombinations($shirt, ['colour' => ['white']]);
// the sizes of the variants still sold, crossed with white
```

- Les valeurs données pour chaque axe sont croisées dans l'ordre des axes de la famille, le dernier axe changeant en
  premier, chaque valeur une fois dans l'ordre donné. Un axe omis prend les valeurs des variantes encore vendues, comme
  les donne `choices()`.
- Une combinaison qu'une variante a déjà est laissée de côté, variantes retirées comprises : chacune de la liste est
  acceptée par `create()`.
- Un axe que la famille ne nomme pas, une valeur vide ou de plus de 64 caractères, et des valeurs qui se croisent en
  plus de `ProductVariants::MAX_COMBINATIONS` (1 000) combinaisons sont refusés par `InvalidValue`. Un produit qui
  n'est pas une famille n'en a aucune qui manque.
- Elle lit les variantes de la famille et n'écrit rien.

### Ce qu'une variante prend de sa famille

| Quoi | Comment |
|---|---|
| Attributs | `ProductVariants::attributesOf($variant)` : ceux de la famille, puis ceux de sa sous-famille, avec ceux de la variante par-dessus ; ce que montrent une page et `ProductSchema` |
| Nom, prix, catégorie de taxe, canaux, numéros de série | Hérités champ par champ du produit au-dessus, jusqu'à ce qu'elle garde les siens : voir [L'héritage champ par champ](#lhéritage-champ-par-champ) |
| Options | Les valeurs de la variante elle-même, une par axe |

`ProductVariants::priceRange($family)` donne le prix de base le plus bas et le plus haut des variantes encore vendues,
ou `null` quand il n'y en a aucune, pour une famille montrée avec une fourchette de prix.

Une variante est stockée comme n'importe quel produit, avec le *SKU* de sa famille dans `family` et ses valeurs dans
`options`. `ProductFamilies::variantsOf()`, que l'adaptateur Doctrine implémente à côté de `ProductRepository`, liste
par *SKU* les produits qui nomment une famille — ses variantes et ses sous-familles — ; `ProductVariants` les départage.
Un catalogue généré à partir de gabarits — le motif d'un t-shirt croisé avec ses tailles et ses couleurs — crée ses
variantes par `ProductVariants`.

## Familles à deux niveaux

Un t-shirt change de maquette et de nom de couleur d'une couleur à l'autre, et de *SKU* et d'EAN d'une taille à
l'autre. Une famille à **deux niveaux** donne ses premiers axes à des **sous-familles** — une par couleur, qui porte ce
que la couleur partage —, et les autres aux variantes de chaque sous-famille :

```php
$shirt->defineAxes(['colour', 'size'], firstLevel: ['colour']);

$black = $variants->createSubFamily($shirt, 'TEE01-BLACK', ['colour' => 'black']);    // "T-shirt — black"
$black->describe('mockup', 'tee01-black.png');
$variants->create($shirt, 'TEE01-BLACK-M', ['colour' => 'black', 'size' => 'M']);     // "T-shirt — black / M"

$variants->subFamiliesOf($shirt);                     // [TEE01-BLACK]
$variants->subFamily($shirt, ['colour' => 'black']); // TEE01-BLACK
```

| Règle | |
|---|---|
| Premier niveau | Les premiers axes de la famille, dans l'ordre, en laissant au moins un axe au second niveau ; aucun pour une famille à un niveau |
| Une sous-famille | Donne une valeur à chaque axe du premier niveau ; on la choisit par ses variantes et elle n'est jamais vendue, jamais partie d'un produit composé, jamais listée — ses variantes le sont |
| `ProductVariants::createSubFamily()` | Refuse un *SKU* déjà pris et une seconde sous-famille avec les mêmes valeurs, retirées comprises |
| `ProductVariants::create()` | À deux niveaux, place la variante sous la sous-famille de ses premières valeurs, refusée par `CatalogRefused::noSubFamily()` tant qu'elle n'existe pas |
| Offres | Une variante est offerte selon la plus stricte de sa propre offre, de celle de sa sous-famille et de celle de sa famille |

`variantsOf()`, `find()`, `choices()`, `missingCombinations()` et `priceRange()` ne lisent que les variantes, avec toutes
leurs valeurs ; les sous-familles se lisent par `subFamiliesOf()`. Une variante garde le *SKU* de sa sous-famille dans
`parent_sku`.

## L'héritage champ par champ

Une variante ou une sous-famille hérite cinq champs du produit au-dessus d'elle — sa sous-famille pour une variante à
deux niveaux, sa famille sinon —, chacun jusqu'à ce qu'elle garde le sien (`Domain\Product\InheritedField`) :

| Champ | Hérité comme |
|---|---|
| `Name` | Le nom au-dessus suivi des valeurs de son propre niveau : « T-shirt — black », puis « T-shirt — black / M » |
| `Price` | Le prix de base au-dessus, avec le moment où il a été fixé et son prix de référence, pour qu'un prix barré se lise comme celui de son parent |
| `TaxCategory`, `Channels`, `SerialNumbers` | La valeur au-dessus |

```php
$variant = $variants->create($shirt, 'TEE01-BLACK-XXL', ['colour' => 'black', 'size' => 'XXL'], Money::of(2_800, Currency::of('CAD')));
$variant->ownFields();                           // [InheritedField::Price]: given at creation, it is its own

$variant->keepOwn(InheritedField::TaxCategory);
$variant->classify('children');                  // a child size, taxed otherwise
$variant->inherit(InheritedField::Price);        // takes the price above again

$variants->cascade($shirt);                      // the sub-families, then the variants, that changed
```

- Un nom ou un prix donné à la création est celui du produit ; tout autre champ est hérité.
- Changer un champ ne rompt pas son héritage : `keepOwn()` le rompt, et `inherit()` le rétablit. Un champ changé sans
  `keepOwn()` reprend la valeur au-dessus au prochain `cascade()`.
- `ProductVariants::cascade($family)` transmet les champs hérités, aux sous-familles d'abord, puis à chaque variante
  depuis sa sous-famille ou sa famille, et retourne par *SKU* les produits changés. `Product::takeFrom($parent)` le
  fait pour un seul produit.
- Un prix n'est hérité que dans sa propre devise, refusé par `CatalogRefused::currency()` sinon ; ni au-dessus du prix
  suggéré ou du maximum d'une variante dont l'acheteur choisit le prix.
- Les attributs ne sont pas des champs : chacun se lit dans la famille, la sous-famille et la variante, le plus bas
  par-dessus les autres, par `attributesOf()`. L'offre non plus : chaque niveau la rend plus stricte, elle n'est jamais
  recopiée.
- Une variante stockée avant la 0.2.0-alpha n'a pas de liste de ses propres champs : elle garde son nom et son prix,
  comme avant.

## Options et propriétés

Les **options** d'une famille sont ses axes : elles donnent à chaque variante son *SKU* — taille, couleur, langue,
édition. Ses **propriétés** sont les faits que ses variantes partagent et par lesquels un acheteur filtre — la
technique d'impression, la coupe —, parmi ses attributs :

```php
$shirt->defineProperties(['print', 'cut']);
$shirt->describe('print', 'screen');

$variants->propertiesOf($variant);   // ['cut' => 'boxy', 'print' => 'screen'], from every level
```

- Un axe n'est jamais une propriété, ni un attribut : `defineAxes()` et `defineProperties()` refusent un nom qui serait
  les deux, et `describe()` refuse un attribut qui porte le nom d'un axe de la famille ou d'une option de la variante.
- Une variante ou une sous-famille prend les propriétés de sa famille et n'en déclare aucune ; un produit à part
  entière déclare les siennes.
- 50 propriétés au plus, chacune nommée comme un attribut.
- Les options d'une ligne qui ne font pas de *SKU* — un texte gravé, des dés choisis — sont les options de ligne du
  noyau, pas celles du catalogue.

## Types de produit

Le **type** d'un produit nomme les attributs de ses produits, typés et vérifiés : un livre ses pages et son format, un
jeu de dés ses faces. Avec `phil/custom-fields-bundle` enregistré, un type est une **trousse** du schéma
`product_types.schema` — `product` par défaut —, et un produit de ce type a les champs propres du schéma et ceux de la
trousse :

```yaml
phil_custom_fields:
    schemas:
        product:
            fields: '%kernel.project_dir%/config/custom_fields/product.json'       # gtin, required
            kits: '%kernel.project_dir%/config/custom_fields/product.kits.json'    # book: pages, format; dice: faces
```

```php
$book->assignType('book');
$checks->problemsOf($book);   // ['gtin' => 'required', 'pages' => 'invalid']: none when its attributes are accepted
```

- `Product::assignType()` prend un nom de trousse — lettres minuscules, chiffres, `_`, `-` et `.`, 64 au plus — ou `null`.
  Une variante ou une sous-famille prend le type de sa famille.
- `ProductTypeChecks::problemsOf()` vérifie les attributs que montre un produit, hérités compris, et donne par attribut
  la raison de chaque refus : `required`, `invalid`, `not_a_choice`, `too_long` et les autres codes de
  `phil/custom-fields`. Les attributs que le type ne nomme pas sont laissés au produit. Un type inconnu est refusé par
  `CatalogRefused::unknownType()`.
- Chaque attribut se lit comme le texte qu'envoie un formulaire ; un choix multiple porte ses choix séparés par des
  virgules. Une formule est calculée, jamais lue dans les attributs.
- Il ne lit ni n'écrit rien d'autre : une application vérifie un produit avant de l'enregistrer, ou liste les produits
  d'un type à qui il manque un champ. Une famille est vérifiée avec ses propres attributs seulement.
- Sans `phil/custom-fields-bundle`, `ProductTypes` est un port qu'une application implémente avec ses propres types.

## Produits composés

Un produit **composé** est fait d'autres produits, chacun avec un nombre d'unités — une boîte de départ faite d'un
livre de règles et de deux jeux de dés. Il est vendu comme un seul produit, sur une seule ligne, à son propre prix et
dans sa propre catégorie de taxe : le tout est taxé ensemble, jamais partie par partie.

```php
use Phil\CommerceCatalogBundle\Application\CompositeProducts;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ProductComponent;

$composites->compose($box, [ProductComponent::of('RULEBOOK'), ProductComponent::of('DICE-SET', 2)]);
$composites->partsOf(SellableReference::of('product', 'BOX'));   // the parts one unit of a line holds
```

| Règle | |
|---|---|
| Parties | Jusqu'à 50, chacune un produit du catalogue nommé une seule fois, jamais le produit composé lui-même, de 1 à 1 000 unités |
| Profondeur | Un seul niveau : une partie n'est ni une famille ni un produit composé |
| Une famille | N'est jamais un produit composé |
| Aucune partie | `compose($product, [])` en refait un produit à part |

Les parties sont ce que le stock distribue et ce qu'un retour reprend en entier : `partsOf()` les lit dans la référence
d'une ligne de commande, et n'en trouve aucune pour un produit à part ou un autre article vendable. Une promotion
entre deux produits vendus séparément — deux lignes, chacune avec sa part du rabais — relève plutôt d'un lot de
`phil/commerce-promotions-bundle`.

### Le coût d'un produit composé

`Application\Contract\ProductCosts` donne ce que coûte à la boutique une unité d'un produit ; un produit composé coûte la
somme de ses parties, le coût unitaire de chaque partie multiplié par ses unités.

```php
$costs->costOf('BOX');   // 1 × RULEBOOK at 12.50 + 2 × DICE-SET at 3.33 = 19.16 CAD
```

- `CompositeCosts`, le `ProductCosts` du module, lit le coût unitaire de chaque partie dans
  `Application\Contract\UnitCosts`. Avec `phil/commerce-logistics-bundle` enregistré, `LogisticsUnitCosts` le lit dans le
  calcul des coûts du module de logistique : les unités propres de la boutique, jamais celles laissées en consignation.
  Sinon, une application fait pointer l'alias de `UnitCosts` vers un de ses propres services.
- Un produit composé dont une partie n'a aucun coût connu n'en a pas non plus : `costOf()` donne null plutôt qu'une somme
  à laquelle il manque une partie. Les coûts des parties sont dans une seule devise, sinon `CatalogRefused::currency()`
  les refuse.
- Tout autre *SKU* coûte ce que dit `UnitCosts` ; une famille, jamais vendue elle-même, ne coûte rien de connu ; sans
  `UnitCosts`, aucun coût n'est connu.
- `costOf()` lit le produit une fois, puis un coût unitaire par partie, et n'écrit rien.
