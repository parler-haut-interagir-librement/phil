# Delivery

A delivery method is a way an order reaches its buyer: shipping by a carrier, local delivery, or pickup at a
location. It serves zones, costs a price, may be free from a threshold, and takes a number of days.

```php
use Phil\CommerceLogisticsBundle\Domain\Delivery\DeliveryKind;
use Phil\CommerceLogisticsBundle\Domain\Model\DeliveryMethod;

$methods->addMethod(DeliveryMethod::of('post', 'Postes Canada', DeliveryKind::Shipping,
    Money::of(1_200, $cad), freeFrom: Money::of(7_500, $cad), zones: ['QC', 'ON'], minDays: 2, maxDays: 5));
$methods->addMethod(DeliveryMethod::of('pickup-mtl', 'Ramassage au magasin', DeliveryKind::Pickup,
    Money::zero($cad), pickupLocation: 'store-mtl', priority: 10));

$options->for($order);                              // the methods serving the order, by priority
$modifier->chooseDeliveryMethod($order, 'post');    // the core's OrderModifier; the cost follows
```

| Argument of `DeliveryMethod::of()` | Rule |
|---|---|
| `code`, `label` | Up to 64 lowercase letters, digits, `_`, `.` or `-`; a label the receipt shows |
| `kind` | `Shipping`, `LocalDelivery`, `Pickup` |
| `price`, `freeFrom` | Zero or more; the threshold in the same currency |
| `zones` | Named as the order's tax zone; every zone when empty |
| `minDays`, `maxDays` | 0 to 365, the least before the most |
| `pickupLocation` | Required for a pickup, refused otherwise |
| `priority` | The order the methods are offered in |

## Methods an item rules out

A figurine that needs a box takes the envelope away. `DeliveryOptions` asks the `DeliveryEligibility` services, tagged
`phil_commerce_logistics.delivery_eligibility`, whether a line rules a method out, and offers a method only when none
of the order's lines that ship does; with none, every method serving the order is offered.

```php
$options->for($order);          // ['parcel', 'pickup']: the envelope is gone
$exclusions = $options->exclusions($order);
$exclusions[0]->method->code;   // 'envelope'
$exclusions[0]->lines;          // the OrderLine of the figurine: what the cart names
```

- **Named in the cart**: `exclusions()` lists, by priority, each method that serves the order but that some lines rule
  out, with those lines, so the cart explains which item imposes the parcel.
- **Back once the item leaves**: nothing is stored; once the last excluding line leaves the order, the method is
  offered again.
- **Only what ships counts**: a line that does not ship — a workshop, a download — excludes nothing.
- **The chosen method follows**: `chosen()` reads the offered methods, so a method an item rules out no longer adds
  its charge. The port is described in [extension-points.md](extension-points.md#deliveryeligibility).

## What an order pays

`ShippingProcessor` is an order processor of the core, tagged after the catalogue's `PromotionProcessor` and before the
core's `TaxOrderProcessor`. For the method the order chose (`OrderModifier::chooseDeliveryMethod()`), if it still serves
the order's tax zone in its currency, it adds one `Shipping` adjustment labelled as the method: its price, or zero once
the lines, **after their promotions**, reach its threshold. A method withdrawn, of another zone or unknown adds nothing;
the application checks `DeliveryOptions::chosen()` before placing the order.

`ShippingTaxProcessor` taxes that charge, tagged after the core's `TaxOrderProcessor`: GST and QST apply to delivery
the seller charges as they apply to the goods it carries. The charge is shared among the tax categories of the lines
that ship (the `LineShipping` of [shipments.md](shipments.md)), in proportion to their bases after options, promotions
and proration; the cents left over go to the largest remainders, so that the shares add up to the charge. Each share is
taxed with its category's rates in the order's zone, one `Tax` adjustment per rate without a line, labelled with the
rate's code, of origin `shipping` (`ShippingTaxProcessor::ORIGIN`). Delivery of a 30.00 book and a 10.00 game for 8.00
in Quebec: 6.00 pays GST, 2.00 pays GST and QST. When every shipped line is free, the charge follows the first shipped
line's category; an order with no line that ships, no tax zone or no charge pays no delivery tax. Prices that include
their taxes have them taken out, in neutral adjustments, as for the lines.

## Storage

With DoctrineBundle, a delivery method is one row of `phil_commerce_logistics_delivery_method`: `code` (primary key),
`label`, `kind`, `price`, `currency`, `free_from`, `zones` (JSON), `min_days`, `max_days`, `pickup_location`,
`priority`, `active`.
