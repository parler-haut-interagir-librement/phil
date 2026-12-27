<!-- phil-dev source-sha256=b7d350ebbb1c5a238fe1d0961f9bdc3e7b86141389d7655e55ada152faeb4e1e -->
# Installation

```sh
composer require phil/commerce-quick-order-bundle
```

Le paquet demande PHP 8.5 ou plus récent avec `ext-mbstring` et `ext-sodium`, Symfony 8.2.2 ou plus récent,
`phil/commerce-bundle`, `phil/commerce-catalog-bundle` et `phil/rate-limit-bundle` enregistrés, et Doctrine DBAL.

## Le bundle

Enregistrez-le dans `config/bundles.php`, après les deux bundles du commerce :

```php
Phil\CommerceQuickOrderBundle\PhilCommerceQuickOrderBundle::class => ['all' => true],
```

Il enregistre `QuickOrder` et `ShoppingLists`, tous deux publics. Chaque option est sur la page de la
[configuration](configuration.md).

## La table

Les listes d'achat vivent dans une table, `phil_quick_order_lists`, sur la connexion que nomme la configuration. Le
bundle l'ajoute au schéma que l'ORM génère pour cette connexion : `doctrine:migrations:diff` écrit la migration qui la
crée, et `doctrine:schema:validate` la garde. Une application sans l'ORM la crée à partir de
`QuickOrderTables::configure()` :

```php
use Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine\QuickOrderTables;

$schema = QuickOrderTables::configure($schema, $connection->getDatabasePlatform());
```

## L'index des GTIN

Le catalogue trouve un produit par son SKU. Pour en trouver un par le code-barres imprimé dessus — un EAN, un UPC,
l'EAN-13 d'un ISBN —, la recherche lit le service `GtinIndex`. Quand ce bundle est enregistré,
`phil/commerce-catalog-bundle` le déclare : `DbalGtinIndex` garde les GTIN de l'attribut `gtin` des produits dans la
table `phil_commerce_catalog_gtin`, à jour des produits que l'ORM écrit. Générez sa migration avec
`doctrine:migrations:diff`, puis indexez une fois les produits déjà enregistrés :

```bash
php bin/console phil:commerce-catalog:rebuild-gtin-index
```

L'option `quick_order.gtin_attributes` du catalogue nomme d'autres attributs. Une application qui garde les codes
ailleurs donne son propre service qui implémente `Application\Port\GtinIndex` et le nomme dans la configuration :

```yaml
phil_commerce_quick_order:
    gtin_index: App\Catalogue\GtinIndex
```

`Infrastructure\Memory\InMemoryGtinIndex` garde les codes en mémoire, pour un petit catalogue ou un test.

## Limites de débit

Chaque ligne d'un collage ou d'une lecture est une recherche dans le catalogue, qu'un script pourrait répéter pour lire
le catalogue ou charger la base de données. Le bundle compte les deux par défaut, par deux limiteurs qu'il déclare dans
la configuration de `phil/rate-limit-bundle`, chacun sur une minute glissante, par acheteur connecté ou sinon par
adresse :

| Limiteur | Capacité | Ce qui le consomme |
|---|---|---|
| `phil_commerce_quick_order.paste` | 15 000 lignes : 30 collages de 500 lignes | Un collage, aperçu ou appliqué : un par ligne non vide, un au moins |
| `phil_commerce_quick_order.scan` | 120 lectures | Une lecture : un |

Un collage de 500 lignes compte donc pour l'un des 30 de la minute, et un de 10 lignes pour un cinquantième : chaque
ligne coûte la même recherche. Un refus est le `TooManyRequests` de ce bundle, répondu `429 Too Many Requests` avec
`Retry-After`. Hors d'une requête — une commande, un worker —, rien n'est compté. Les listes d'achat et les commandes
passées sont celles de l'acheteur et bornées : elles ne sont pas comptées.

Déclarer un limiteur du même nom le règle ; ses options sont fusionnées par-dessus celles du bundle. Ici, les lectures
ont un débit plus grand, et les collages sont d'abord mesurés sur le trafic réel, jamais refusés :

```yaml
phil_rate_limit:
    limiters:
        phil_commerce_quick_order.scan: { limit: 300 }
        phil_commerce_quick_order.paste: { observe: true }
```

Ou nommez d'autres limiteurs, ou `~` pour ne rien compter :

```yaml
phil_commerce_quick_order:
    rate_limits: { paste: app_paste, scan: ~ }
```

Un limiteur des collages tient au moins `max_lines`, le poids du plus long collage : un plus petit refuse ce collage
avec l'erreur propre à symfony/rate-limiter. Sans `PhilRateLimitBundle` enregistré, la construction du conteneur
s'arrête, à moins que les deux soient `~`.

## Sans le bundle

```php
use Phil\CommerceBundle\Application\SellableOffers;
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\CommerceQuickOrderBundle\Application\ShoppingLists;
use Phil\CommerceQuickOrderBundle\Infrastructure\Catalog\CatalogAdmission;
use Phil\CommerceQuickOrderBundle\Infrastructure\Catalog\CatalogCodeLookup;
use Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine\DbalShoppingLists;

$admission = new CatalogAdmission($reservedSales);   // Phil\CommerceCatalogBundle\Application\ReservedSales
$quickOrder = new QuickOrder(new CatalogCodeLookup($products, $admission, $gtins), $orderModifier, $sellableResolvers, new SellableOffers($availabilities), admission: $admission);
$lists = new ShoppingLists(new DbalShoppingLists($connection), $sellableResolvers, admission: $admission);
```
