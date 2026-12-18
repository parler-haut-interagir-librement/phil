<!-- phil-dev source-sha256=64642830e20493159ca4ff37053ea86dde7fd56a32c9cc78923ddd0f96d2d035 -->
# Avec le module de facturation

`phil/invoicing-bundle` prépare, émet et envoie des factures hors du panier. Une vente qui prend des unités de
plusieurs propriétaires — deux exemplaires d'un même jeu, laissés chacun par un autre consignataire — est facturée ligne
par ligne, et chaque ligne garde à qui étaient ses unités et les conditions convenues pour elles : ce que la boutique
doit se lit alors sur la ligne où les unités ont été vendues, jamais recalculé sur la facture entière.

## Facturer une vente

`SaleInvoiceLines::of()` change une `Sale` en lignes de la facture, une par couche d'où la vente a pris des unités :

```php
use Phil\CommerceConsignmentBundle\Infrastructure\Invoicing\SaleInvoiceLines;
use Phil\Tax\TaxRate;

$sale = $stock->sell('ORD-1', 'GAME-3', 'store', 1, Money::of(2000, $cad), $clock->now());

foreach (SaleInvoiceLines::of($sale, 'Carcassonne', [TaxRate::ofPercent('GST', '5')]) as $line) {
    $desk->addLine($invoice->id, $line);
}
```

| Ligne | Quantité | Prix unitaire | Bénéficiaire |
|---|---|---|---|
| Des unités de la boutique | les unités de la couche | le prix où elles ont été vendues | aucun |
| Des unités en consignation | les unités de la couche | le prix où elles ont été vendues | le consignataire, et ses conditions : `share 15.00 CAD a unit` ou `commission 300000 ppm` |

Les conditions sont celles de la couche, telles qu'elles ont été reçues : une entente changée depuis n'atteint pas une
ligne déjà vendue. Deux exemplaires du même SKU vendus deux jours de suite, chacun d'un autre consignataire, sont deux
ventes, facturées chacune avec son consignataire et ses conditions.

Un retour se crédite, il ne se facture pas : `SaleInvoiceLines::of()` refuse la `Sale` que rend `returnSold()`.

## Exigences

Le module de facturation est facultatif : `composer require phil/invoicing-bundle`, en 0.1.2-alpha ou plus récent — la
première version dont les lignes ont un bénéficiaire. Rien n'est inscrit dans le conteneur : l'application appelle
`SaleInvoiceLines::of()` là où elle prépare ses factures.
