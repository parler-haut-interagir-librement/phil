<!-- phil-dev source-sha256=5d84818af6f4005acaefdb5b502dd130d4f242cac91955c79c5a921950e76119 -->
# Installation

## Prérequis

| Prérequis | Version | Pourquoi |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que le module déclare et sur lequel il est testé |
| `ext-mbstring` | toute version | La longueur des libellés, en caractères |
| `phil/commerce-bundle` | ^0.2@dev ou ^0.3@dev | Le noyau auquel le module se branche : `OrderProcessor`, `Order`, `Adjustment` |
| `phil/commerce-catalog-bundle` | ^0.1@dev | Les produits que les promotions réduisent, sous le type de référence `product` |
| `phil/ddd` | ^0.1@dev | `InvalidValue` et `DomainError` |
| `phil/ddd-bundle` | ^0.5@dev, ^0.6@dev ou ^0.7@dev | Le vocabulaire commun des bundles qui ont une couche Domain |
| `phil/doctrine-behaviours` | ^0.2@dev | Les traductions des libellés |
| `phil/locale-dimensions` | ^0.1@dev | Les locales servies et leurs chaînes de repli |
| `phil/money` | ^0.1@dev | Les montants de rabais, les prix de lots et les minimums |
| `doctrine/orm` | ^3.7 | Les attributs de mappage et l'adaptateur du dépôt |
| `psr/clock` | ^1.0 | Le moment auquel les promotions sont vérifiées ; FrameworkBundle fournit l'horloge avec `symfony/clock` |
| `symfony/dependency-injection`, `symfony/config` | ^8.2 | La classe du bundle est un `AbstractBundle` avec un arbre de configuration |
| `symfony/translation-contracts` | ^3.6 | La locale de la requête, lue depuis le traducteur |

`phil/commerce-logistics-bundle` est suggéré : il calcule les frais de livraison qu'une livraison gratuite annule.

## Installer

```sh
composer require phil/commerce-bundle phil/commerce-catalog-bundle phil/commerce-promotions-bundle
```

## Enregistrer

Avec Symfony Flex, la recette de chaque paquet enregistre son bundle ; les valeurs par défaut du module n'exigent aucun fichier de configuration.
Sans Flex :

Enregistrez le noyau, le catalogue et le module ; l'ordre des lignes n'a pas d'importance.

```php
// config/bundles.php
return [
    // ...
    Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
    Phil\CommerceCatalogBundle\PhilCommerceCatalogBundle::class => ['all' => true],
    Phil\CommercePromotionsBundle\PhilCommercePromotionsBundle::class => ['all' => true],
];
```

Enregistré sans le noyau ou le catalogue, le module fait échouer la construction du conteneur :

```text
PhilCommercePromotionsBundle is a module of the core of commerce on its catalogue: register PhilCommerceBundle, from phil/commerce-bundle, and PhilCommerceCatalogBundle, from phil/commerce-catalog-bundle, too.
```

Avec DoctrineBundle, générez une migration pour ses tables `phil_commerce_promotion`,
`phil_commerce_promotion_translation`, `phil_commerce_promotion_code`, `phil_commerce_promotion_redemption` et
`phil_commerce_promotion_customer_use`. Enregistrez `TranslationListener` de `phil/doctrine-behaviours` — le
`phil/doctrine-behaviours-bundle` le fait — pour que les traductions gardent une rangée par promotion et par locale.

Chaque service du module lit le dépôt : avec DoctrineBundle, le module les enregistre avec son adaptateur Doctrine ;
sans lui, il n'enregistre rien, et l'application déclare les services avec son propre adaptateur.

## Mise à niveau vers la 0.4

Sur MySQL et MariaDB, ces colonnes prennent la collation `utf8mb4_bin`, comme les numéros de commande et les clients
de `phil/commerce-bundle` 0.8 :

| Table | Colonnes |
|---|---|
| `phil_commerce_promotion_customer_use` | `customer` |
| `phil_commerce_promotion_redemption` | `customer`, `order_number` |

`doctrine:migrations:diff` écrit une seule migration pour ce module et `phil/commerce-bundle` ; exécutez-la avec
`doctrine:migrations:migrate`. Chaque ligne est gardée. Le serveur réécrit les tables et retient les écritures pendant
ce temps : choisissez un moment calme pour les grandes. Sur PostgreSQL et SQLite, le diff est vide.

L'ancienne collation prenait `a-1` pour `A-1` : une ligne écrite sous une autre casse que sa commande était trouvée
avec elle, et ne l'est plus après la migration. Listez ces lignes **avant** la migration, et écrivez-y le numéro exact
de la commande. Rien de listé, rien à faire :

```sql
SELECT 'phil_commerce_promotion_redemption.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_promotion_redemption x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

Elle prenait aussi `ann` pour `Ann`. Si l'application écrivait la même personne de deux façons, ce qui est à elle se
sépare après la migration : listez ces personnes **avant**, et écrivez l'identifiant que l'application emploie
aujourd'hui. Pour deux personnes différentes, rien à faire :

```sql
SELECT p.person, GROUP_CONCAT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) AS spellings FROM (
    SELECT customer AS person FROM phil_commerce_promotion_customer_use WHERE customer IS NOT NULL
    UNION ALL SELECT customer AS person FROM phil_commerce_promotion_redemption WHERE customer IS NOT NULL
) p GROUP BY p.person HAVING COUNT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

Les utilisations de deux personnes comptées ensemble restent sur la seule ligne qui existe : la personne qu'elle nomme
garde le total, et l'autre repart de zéro.
