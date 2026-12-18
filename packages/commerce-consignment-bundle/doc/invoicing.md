# With the invoicing module

`phil/invoicing-bundle` drafts, issues and sends invoices outside the cart. A sale that takes units of several owners —
two copies of one game, one left by each of two consignors — is billed line by line, and each line keeps who owned its
units and the terms agreed for them: what the shop owes is then read from the line the units were sold on, never
worked out again from the invoice as a whole.

## Billing a sale

`SaleInvoiceLines::of()` turns a `Sale` into the invoice's lines, one per layer the sale took units from:

```php
use Phil\CommerceConsignmentBundle\Infrastructure\Invoicing\SaleInvoiceLines;
use Phil\Tax\TaxRate;

$sale = $stock->sell('ORD-1', 'GAME-3', 'store', 1, Money::of(2000, $cad), $clock->now());

foreach (SaleInvoiceLines::of($sale, 'Carcassonne', [TaxRate::ofPercent('GST', '5')]) as $line) {
    $desk->addLine($invoice->id, $line);
}
```

| Line | Quantity | Unit price | Beneficiary |
|---|---|---|---|
| Units of the shop's own | the units of the layer | the price they sold at | none |
| Units on consignment | the units of the layer | the price they sold at | the consignor, and their terms: `share 15.00 CAD a unit` or `commission 300000 ppm` |

The terms are those of the layer, as they were received: a consignor's agreement changed since does not reach a line
already sold. Two copies of the same SKU sold on two days, each from another consignor, are two sales, each billed with
its own consignor and terms.

A return is credited, not invoiced: `SaleInvoiceLines::of()` refuses the `Sale` that `returnSold()` gives back.

## Requirements

The invoicing module is optional: `composer require phil/invoicing-bundle`, at 0.2.0-alpha or later — the first
version whose lines have a beneficiary. Nothing is registered in the container: the application calls
`SaleInvoiceLines::of()` where it drafts its invoices.
