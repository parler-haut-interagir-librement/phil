<!-- phil-dev source-sha256=31f0cdb049635030d78f2ca5c0cb4fe3e89b3eae8fabf6f1b77a66fd2ba0ea93 -->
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
le catalogue ou charger la base de données. Avec `phil/rate-limit-bundle`, déclarez un limiteur pour chacun et
nommez-les :

```yaml
phil_rate_limit:
    limiters:
        quick_order_paste: { policy: sliding_window, limit: 30, interval: '1 minute', key: user_or_ip }
        quick_order_scan: { policy: token_bucket, limit: 120, rate: { interval: '1 minute', amount: 120 }, key: user_or_ip }

phil_commerce_quick_order:
    rate_limits: { paste: quick_order_paste, scan: quick_order_scan }
```

Un collage compte une fois à l'aperçu et une fois à l'application, quelle que soit sa longueur, que `max_lines` borne.
Un refus est le `TooManyRequests` du bundle, répondu `429 Too Many Requests` avec `Retry-After`. Hors d'une requête —
une commande, un worker —, rien n'est compté. Les listes d'achat et les commandes passées sont celles de l'acheteur et
bornées : elles ne sont pas comptées.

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
