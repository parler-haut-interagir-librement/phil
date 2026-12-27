<!-- phil-dev source-sha256=6047d6dd986e3c76eb268a4169ea0e9ada1251b1b3b1f3ba4064a096de5d4c23 -->
# Installation

## Prérequis

| Prérequis | Version | Raison |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que le module déclare et sur lequel il est testé |
| `ext-mbstring` | toute | Compte les caractères du nom d'acheteur d'un compte de crédit |
| `phil/commerce-bundle` | ^0.2@dev ou ^0.3@dev | Le noyau sur lequel le module se branche : ses commandes et `UnitPriceResolver` |
| `phil/ddd-bundle` | ^0.1@dev | `InvalidValue` et `DomainError` |
| `phil/money` | ^0.1@dev | Les commandes minimales et les prix de groupe |
| `doctrine/orm` | ^3.7 | Les attributs de correspondance des groupes et des appartenances, et l'adaptateur de dépôt |
| `symfony/dependency-injection` | ^8.2 | La classe du bundle est un `AbstractBundle` |
| `symfony/config` | ^8.2 | Exigé par `AbstractBundle` quand le module est installé seul |
| `symfony/uid` | ^8.2 | Les identifiants de créances |
| `symfony/validator` | ^8.2 | La contrainte `AllowedQuantity`, vérifiée par le validateur dans les formulaires et le panier |

Facultatif : `phil/commerce-logistics-bundle` 0.3 ou plus récent, dont l'acheteur à crédit reçoit alors les
expéditions avant de les payer ([Ventes à crédit](credit.md#expédier-avant-le-paiement)).

## Installer

```sh
composer require phil/commerce-bundle phil/commerce-wholesale-bundle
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
    Phil\CommerceWholesaleBundle\PhilCommerceWholesaleBundle::class => ['all' => true],
];
```

Enregistré sans le noyau, le module fait échouer la construction du conteneur :

```text
PhilCommerceWholesaleBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.
```

Le module n'a aucune clé de configuration. Ses services lisent un dépôt : avec DoctrineBundle, le module les enregistre
avec son adaptateur Doctrine — générez une migration pour ses cinq tables — ; sans lui, l'application les déclare avec
son propre adaptateur. Les règles de quantité ont besoin du validateur de FrameworkBundle, et de son traducteur pour
leurs messages dans la langue de l'acheteur.

## Mise à niveau vers la 0.3

Sur MySQL et MariaDB, ces colonnes prennent la collation `utf8mb4_bin`, comme les numéros de commande et les clients
de `phil/commerce-bundle` 0.8 :

| Table | Colonnes |
|---|---|
| `phil_commerce_wholesale_credit_account` | `buyer` |
| `phil_commerce_wholesale_membership` | `buyer` |
| `phil_commerce_wholesale_receivable` | `buyer`, `order_number` |

`doctrine:migrations:diff` écrit une seule migration pour ce module et `phil/commerce-bundle` ; exécutez-la avec
`doctrine:migrations:migrate`. Chaque ligne est gardée. Le serveur réécrit les tables et retient les écritures pendant
ce temps : choisissez un moment calme pour les grandes. Sur PostgreSQL et SQLite, le diff est vide.

L'ancienne collation prenait `a-1` pour `A-1` : une ligne écrite sous une autre casse que sa commande était trouvée
avec elle, et ne l'est plus après la migration. Listez ces lignes **avant** la migration, et écrivez-y le numéro exact
de la commande. Rien de listé, rien à faire :

```sql
SELECT 'phil_commerce_wholesale_receivable.order_number' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_wholesale_receivable x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

Elle prenait aussi `ann` pour `Ann`. Si l'application écrivait la même personne de deux façons, ce qui est à elle se
sépare après la migration : listez ces personnes **avant**, et écrivez l'identifiant que l'application emploie
aujourd'hui. Pour deux personnes différentes, rien à faire :

```sql
SELECT p.person, GROUP_CONCAT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) AS spellings FROM (
    SELECT buyer AS person FROM phil_commerce_wholesale_credit_account WHERE buyer IS NOT NULL
    UNION ALL SELECT buyer AS person FROM phil_commerce_wholesale_membership WHERE buyer IS NOT NULL
    UNION ALL SELECT buyer AS person FROM phil_commerce_wholesale_receivable WHERE buyer IS NOT NULL
) p GROUP BY p.person HAVING COUNT(DISTINCT CONVERT(p.person USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

Un acheteur qui a employé le compte d'un autre y a des créances, qui restent sous ce compte. Listez-les aussi
**avant** la migration, et réglez avec les deux acheteurs ce qui est à qui :

```sql
SELECT r.id, r.buyer, o.customer, r.order_number
FROM phil_commerce_wholesale_receivable r
    JOIN phil_commerce_order o ON o.number = r.order_number
WHERE r.buyer = o.customer AND CAST(r.buyer AS BINARY) <> CAST(o.customer AS BINARY);
```
