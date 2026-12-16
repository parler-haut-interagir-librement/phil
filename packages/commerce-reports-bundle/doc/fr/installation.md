<!-- phil-dev source-sha256=89f6093c55613ac47cbac91ce6670a44866979382fdc35a98661b1df22fb56f7 -->
# Installation

```sh
composer require phil/commerce-reports-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php`, après le bundle de rapports :

```php
Phil\ReportingBundle\PhilReportingBundle::class => ['all' => true],
Phil\CommerceReportsBundle\PhilCommerceReportsBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente, `phil/reporting-bundle`,
`phil/money` et `phil/commerce-bundle`. Les rapports apparaissent parmi ceux du bundle de rapports, sous les clés
`commerce_sales`, `commerce_sell_through`, `commerce_dead_stock` et `commerce_products_added` : ses périodes, ses
formats, ses exports, ses planifications et ses livraisons s'y appliquent comme à tout autre rapport.

## Brancher les ports

Les rapports lisent cinq ports. Le bundle crée un alias pour chacun de ceux que l'application laisse de côté :

| Port | Avec | Sans |
|---|---|---|
| `SoldLines` | `phil/commerce-pos-bundle` et les commandes du noyau de commerce : `PosSoldLines` | un adaptateur en mémoire vide |
| `StockFigures` | `phil/commerce-logistics-bundle` : `LogisticsStockFigures` | un adaptateur en mémoire vide |
| `ReturnedLines` | — | un adaptateur en mémoire vide |
| `StockedSkus` | — | un adaptateur en mémoire vide |
| `AddedProducts` | — | un adaptateur en mémoire vide |

Aucun module ne liste encore `ReturnedLines`, `StockedSkus` ni `AddedProducts` : créez-leur des alias vers des
services de l'application, sans quoi les ventes ne comptent aucun retour, les rapports de stock ne connaissent que les
UGS vendues pendant leur période, et aucun produit n'est ajouté.

```yaml
# config/services.yaml
services:
    Phil\CommerceReportsBundle\Application\Contract\ReturnedLines: '@App\Reports\ShopReturns'
    Phil\CommerceReportsBundle\Application\Contract\StockedSkus: '@App\Reports\ShopSkus'
    Phil\CommerceReportsBundle\Application\Contract\AddedProducts: '@App\Reports\NewProducts'
```

Un alias que définit l'application est conservé ; [les points d'extension](extension-points.md) décrivent chaque port.

`DeadStockReport` lit l'heure dans `Psr\Clock\ClockInterface`, que FrameworkBundle enregistre avec `symfony/clock`.
