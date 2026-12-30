<!-- phil-dev source-sha256=febfeb3d46aa4711ad244498cb34e485775feb9fa6af9c56e68b17bd59013741 -->
# Installation

## Prérequis

| Prérequis | Version | Pourquoi |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que le module déclare et sur lequel il est testé |
| `ext-mbstring` | toute | Compte les caractères des noms, comme la base de données |
| `phil/commerce-bundle` | ^0.2@dev ou ^0.3@dev | Le noyau sur lequel le module se branche : ses commandes, `OrderModifier` et `SellableResolver` |
| `phil/ddd-bundle` | ^0.1@dev | `InvalidValue` et `DomainError` |
| `phil/money` | ^0.1@dev | Le prix d'une offre |
| `doctrine/orm` | ^3.7 | Les attributs de correspondance de `Offer`, `Subscription`, `Gift` et `Seat`, et les adaptateurs des dépôts |
| `symfony/uid` | ^8.2 | L'UUID ordonné dans le temps qui nomme un abonnement et un cadeau |
| `symfony/dependency-injection` | ^8.2 | La classe du bundle est un `AbstractBundle` |
| `symfony/config` | ^8.2 | L'arbre de configuration |

## Installer

```sh
composer require phil/commerce-bundle phil/commerce-subscription-bundle
```

## Enregistrer

Avec Symfony Flex, la recette de chaque paquet enregistre son bundle ; les valeurs par défaut du module n'exigent aucun fichier de configuration.
Sans Flex :

Enregistrez le noyau et le module ; l'ordre des deux lignes n'a pas d'importance.

```php
// config/bundles.php
return [
    // ...
    Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
    Phil\CommerceSubscriptionBundle\PhilCommerceSubscriptionBundle::class => ['all' => true],
];
```

Enregistré sans le noyau, le module fait échouer la construction du conteneur :

```text
PhilCommerceSubscriptionBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.
```

Les clés du module sont décrites dans [configuration.md](configuration.md). Avec DoctrineBundle, générez une
migration pour ses quatre tables.

Chaque service du module lit un dépôt : avec DoctrineBundle, le module les enregistre avec ses adaptateurs Doctrine ;
sans lui, il n'enregistre rien, et l'application déclare les services avec ses propres adaptateurs.

## Mise à niveau vers la 0.6

La migration ajoute la colonne `unpaid_since` à `phil_commerce_subscription` sur toutes les bases ; elle est vide dans
les lignes déjà là. Les paiements qu'elles attendent commencent leur délai au premier `sweep()` après la mise à
jour, personne n'est donc coupé d'un coup : en souffrance `unpaid_after_days` plus tard, terminé
`end_past_due_after_days` après. Un abonnement déjà en souffrance depuis plus de
`end_past_due_after_days` se termine dès ce premier balayage.

Sur MySQL et MariaDB, ces colonnes prennent la collation `utf8mb4_bin`, comme les numéros de commande et les clients
de `phil/commerce-bundle` 0.8 :

| Table | Colonnes |
|---|---|
| `phil_commerce_subscription` | `awaited_order`, `payer`, `subscriber` |
| `phil_commerce_subscription_gift` | `awaited_order`, `beneficiary`, `buyer` |
| `phil_commerce_subscription_order_address` | `order_number`, `subscriber` |
| `phil_commerce_subscription_seat` | `member` |

`doctrine:migrations:diff` écrit une seule migration pour ce module et `phil/commerce-bundle` ; exécutez-la avec
`doctrine:migrations:migrate`. Chaque ligne est gardée. Le serveur réécrit les tables et retient les écritures pendant
ce temps : choisissez un moment calme pour les grandes. Sur PostgreSQL et SQLite, le diff ne
contient que `unpaid_since`.

L'ancienne collation prenait `a-1` pour `A-1` : une ligne écrite sous une autre casse que sa commande était trouvée
avec elle, et ne l'est plus après la migration. Listez ces lignes **avant** la migration, et écrivez-y le numéro exact
de la commande. Rien de listé, rien à faire :

```sql
SELECT 'phil_commerce_subscription.awaited_order' AS source, o.number, x.awaited_order FROM phil_commerce_order o
    JOIN phil_commerce_subscription x ON x.awaited_order = o.number AND CAST(x.awaited_order AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_subscription_gift.awaited_order' AS source, o.number, x.awaited_order FROM phil_commerce_order o
    JOIN phil_commerce_subscription_gift x ON x.awaited_order = o.number AND CAST(x.awaited_order AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'phil_commerce_subscription_order_address.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_subscription_order_address x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

Elle prenait aussi `ann` pour `Ann`. Si l'application écrivait la même personne de deux façons, ce qui est à elle se
sépare après la migration : listez ces personnes **avant**, et écrivez l'identifiant que l'application emploie
aujourd'hui. Pour deux personnes différentes, rien à faire :

```sql
SELECT p.person, GROUP_CONCAT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) AS spellings FROM (
    SELECT payer AS person FROM phil_commerce_subscription WHERE payer IS NOT NULL
    UNION ALL SELECT subscriber AS person FROM phil_commerce_subscription WHERE subscriber IS NOT NULL
    UNION ALL SELECT beneficiary AS person FROM phil_commerce_subscription_gift WHERE beneficiary IS NOT NULL
    UNION ALL SELECT buyer AS person FROM phil_commerce_subscription_gift WHERE buyer IS NOT NULL
    UNION ALL SELECT subscriber AS person FROM phil_commerce_subscription_order_address WHERE subscriber IS NOT NULL
    UNION ALL SELECT member AS person FROM phil_commerce_subscription_seat WHERE member IS NOT NULL
) p GROUP BY p.person HAVING COUNT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

Jusqu'à la 0.5, MySQL refusait la table des offres, dont la colonne JSON `dunning` avait une valeur par défaut :
seules les installations sur MariaDB ont des lignes à migrer.
