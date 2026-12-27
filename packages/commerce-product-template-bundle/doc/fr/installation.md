<!-- phil-dev source-sha256=55568b2c8ac0c8c0650e3e3021403d835b073a5b7923ee093e4e58ab56905298 -->
# Installation

## Prérequis

| Prérequis | Pourquoi |
|---|---|
| PHP 8.5 ou plus récent | Les classes en lecture seule, les constantes typées, `new` sans parenthèses |
| `ext-sodium` | Le nom aléatoire du fichier temporaire dans lequel une maquette est écrite |
| `phil/commerce-bundle` | Le noyau : les commandes, leurs lignes configurées et le port `SellableOptions` |
| `phil/commerce-catalog-bundle` | Le catalogue dans lequel les produits sont générés |
| `phil/commerce-product-template` | Les gabarits, les motifs et le planificateur |
| `phil/print-compositor` | Les maquettes, dessinées avec GD |
| `phil/ddd-bundle`, `phil/money` | Les erreurs du domaine et les montants |
| Doctrine ORM 3.7, DoctrineBundle | Le stockage des gabarits, des motifs et des groupes |

## Installer

```sh
composer require phil/commerce-bundle phil/commerce-catalog-bundle phil/commerce-product-template-bundle
```

Avec Symfony Flex, la recette de chaque paquet enregistre son bundle ; les valeurs par défaut du module n'exigent aucun fichier de configuration.
Sans Flex :

Enregistrez les trois bundles ; le module refuse de se charger sans le noyau et le catalogue :

```php
// config/bundles.php
return [
    Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
    Phil\CommerceCatalogBundle\PhilCommerceCatalogBundle::class => ['all' => true],
    Phil\CommerceProductTemplateBundle\PhilCommerceProductTemplateBundle::class => ['all' => true],
];
```

Avec DoctrineBundle, le module déclare la correspondance de ses quatre entités ; créez leurs tables avec les migrations
de l'application ([Stockage](storage.md)). Sans DoctrineBundle, seul le planificateur est enregistré, et l'application
déclare les autres services avec ses propres dépôts ([Points d'extension](extension-points.md)).

## Mise à niveau vers la 0.2.2

Sur MySQL et MariaDB, ces colonnes prennent la collation `utf8mb4_bin`, comme les numéros de commande de
`phil/commerce-bundle` 0.8 :

| Table | Colonnes |
|---|---|
| `phil_commerce_product_design` | `code` |
| `phil_commerce_product_group` | `design`, `id`, `template` |
| `phil_commerce_product_group_member` | `group_id`, `sku` |
| `phil_commerce_product_template` | `code` |

`doctrine:migrations:diff` écrit une seule migration pour ce module, `phil/commerce-bundle` et
`phil/commerce-catalog-bundle` ; exécutez-la avec `doctrine:migrations:migrate`. Chaque ligne est gardée. Sur PostgreSQL
et SQLite, le diff est vide.

Jusqu'à la 0.2.1, MySQL refusait la table des motifs, dont la colonne JSON `print_layout` avait une valeur par défaut :
seules les installations sur MariaDB ont des lignes à migrer. L'ancienne collation prenait `naq001` pour `NAQ001` : un
groupe ou un membre écrit sous une autre casse que son motif, son gabarit ou son groupe était trouvé avec lui, et ne
l'est plus après la migration. Listez ces lignes **avant** la migration, et écrivez-y le code exact. Rien de listé, rien
à faire :

```sql
SELECT 'design' AS source, d.code, g.design AS written FROM phil_commerce_product_design d
    JOIN phil_commerce_product_group g ON g.design = d.code AND CAST(g.design AS BINARY) <> CAST(d.code AS BINARY)
UNION ALL SELECT 'template' AS source, t.code, g.template AS written FROM phil_commerce_product_template t
    JOIN phil_commerce_product_group g ON g.template = t.code AND CAST(g.template AS BINARY) <> CAST(t.code AS BINARY)
UNION ALL SELECT 'group' AS source, g.id, m.group_id AS written FROM phil_commerce_product_group g
    JOIN phil_commerce_product_group_member m ON m.group_id = g.id AND CAST(m.group_id AS BINARY) <> CAST(g.id AS BINARY);
```
