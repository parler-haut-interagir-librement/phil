<!-- phil-dev source-sha256=ad19bcba4002bc1c0352a31b2ed4bab5e91e354d1abbcf2ad8bb40a59b1ad30e -->
# Installation

```sh
composer require phil/commerce-quick-order-bundle
```

Le paquet demande PHP 8.5 ou plus récent avec `ext-mbstring` et `ext-sodium`, Symfony 8.2 ou plus récent,
`phil/commerce-bundle` et `phil/commerce-catalog-bundle` enregistrés, et Doctrine DBAL.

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
l'EAN-13 d'un ISBN —, donnez un service qui implémente `Application\Port\GtinIndex`, à partir de l'endroit où le
catalogue garde les codes, et nommez-le dans la configuration :

```yaml
phil_commerce_quick_order:
    gtin_index: App\Catalogue\GtinIndex
```

`Infrastructure\Memory\InMemoryGtinIndex` garde les codes en mémoire, pour un petit catalogue ou un test.

## Sans le bundle

```php
use Phil\CommerceBundle\Application\SellableOffers;
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\CommerceQuickOrderBundle\Application\ShoppingLists;
use Phil\CommerceQuickOrderBundle\Infrastructure\Catalog\CatalogCodeLookup;
use Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine\DbalShoppingLists;

$quickOrder = new QuickOrder(new CatalogCodeLookup($products, $gtins), $orderModifier, $sellableResolvers, new SellableOffers($availabilities));
$lists = new ShoppingLists(new DbalShoppingLists($connection), $sellableResolvers);
```
