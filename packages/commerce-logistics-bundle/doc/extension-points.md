# Extension points

What the module plugs into `phil/commerce-bundle`, and what an application extends or replaces. The ports of the
core and their contracts are described there.

## The core's ports it implements

| Port | Service | Tag and order |
|---|---|---|
| `OrderProcessor` | `ShippingProcessor`, the delivery charge | `phil_commerce.order_processor`, after the promotions and before the core's taxes |
| `StockCommitments` | `DeferredStock`, the stock of a sale paid later | `phil_commerce.stock_commitments` |
| `DocumentTypes` | `LogisticsDocumentTypes`, the delivery note and the picking slip | `phil_commerce.document_types` |

A processor of the application's own names `ShippingProcessor` in its tag's `before` or `after`. See
[Scope](scope.md).

## Carriers

`Application\Port\CarrierGateway` is the module's own port for a carrier's rates and labels. An application adds a
carrier by a service implementing it, which autoconfiguration tags `phil_commerce_logistics.carrier`; `ShippingLabels`
asks every tagged carrier. `CanadaPostCarrier` is registered when `phil_commerce_logistics.carriers.canada_post` is
enabled — see [Carriers](carriers.md).

| Configuration | What it sets |
|---|---|
| `carriers.canada_post.enabled` | Registers Canada Post's adapter; off by default |
| `carriers.canada_post.api_key`, `api_secret` | The developer application's key and secret, from the environment or the secrets vault |
| `carriers.canada_post.customer_number`, `contract_id` | The customer billed; the contract that gives commercial rates |
| `carriers.canada_post.base_uri`, `token_uri` | The API's gateway and the address of its access tokens, HTTPS only |
| `carriers.canada_post.language` | `en-CA` or `fr-CA`, the language of the carrier's messages |

## Printing on demand

`Application\Port\PrintOnDemand` receives the convention items of an order placed online that go to print. A service
implementing it is tagged `phil_commerce_logistics.print_on_demand` by autoconfiguration; `ConventionStock` calls every
one, once per order and SKU — see [Conventions](conventions.md).

| Configuration | What it sets |
|---|---|
| `documents.delivery_note_prefix`, `picking_slip_prefix`, `digits` | The series of the two documents in the core's register; `DN-`, `PS-` and 8 by default |
| `conventions.window_days` | How many days ahead a convention counts as near, 0 to 366; 30 by default |
| `conventions.online_channels` | The channels whose orders are placed online, beside orders without a channel |

## `ShipmentAuthorization`

`Application\Contract\ShipmentAuthorization` says whether a placed order may leave now. A service implementing it is
tagged `phil_commerce_logistics.shipment_authorization` by autoconfiguration; `Shipments::ship()` asks them through
`AnyShipmentAuthorization` and ships when one says yes. `PaidShipmentAuthorization`, the bundle's own, says yes once the
payments cover what the order is due — see [Shipments](shipments.md#authorized-to-ship).

| Method | Contract |
|---|---|
| `authorizes(Order $order): bool` | Whether the order may leave; it changes, charges and records nothing |

```php
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceLogisticsBundle\Application\Contract\ShipmentAuthorization;

/** The customers the application invoices at the end of the month, whose orders leave before they are paid. */
final readonly class InvoicedCustomers implements ShipmentAuthorization
{
    /** @param list<string> $customers stable identifiers */
    public function __construct(private array $customers)
    {
    }

    public function authorizes(Order $order): bool
    {
        return \in_array($order->customer(), $this->customers, true);
    }
}
```

## `LineShipping`

`Application\Contract\LineShipping` says whether an order line leaves in a parcel. A service implementing it is tagged
`phil_commerce_logistics.line_shipping` by autoconfiguration; `Shipments` asks them through `EveryLineShipping`, and a
line ships unless one says no. The catalogue's `LogisticsLineShipping` says no for a digital product or a service — see
[Shipments](shipments.md#lines-that-do-not-ship).

| Method | Contract |
|---|---|
| `ships(OrderLine $line): bool` | Whether the line leaves in a parcel; `true` for every line the service does not know |

```php
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceLogisticsBundle\Application\Contract\LineShipping;

/** Gift cards sent by e-mail: nothing of them leaves in a parcel. */
final readonly class EmailedGiftCards implements LineShipping
{
    public function ships(OrderLine $line): bool
    {
        return 'gift_card' !== $line->reference->type;
    }
}
```

## `DeliveryEligibility`

`Application\Contract\DeliveryEligibility` says whether an order line rules a delivery method out. A service
implementing it is tagged `phil_commerce_logistics.delivery_eligibility` by autoconfiguration; `DeliveryOptions` asks
them through `AnyDeliveryEligibility`, and a method is withdrawn from the order once one says a line that ships
excludes it — see [Delivery](delivery.md#methods-an-item-rules-out).

| Method | Contract |
|---|---|
| `excludes(DeliveryMethod $method, OrderLine $line): bool` | Whether the line rules the method out; `false` for every line or method the service does not know |

```php
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceLogisticsBundle\Application\Contract\DeliveryEligibility;
use Phil\CommerceLogisticsBundle\Domain\Model\DeliveryMethod;

/** The envelope carries flat items only. */
final readonly class FlatItemsInEnvelopes implements DeliveryEligibility
{
    public function __construct(private BoxedProducts $boxed) {}

    public function excludes(DeliveryMethod $method, OrderLine $line): bool
    {
        return 'envelope' === $method->code && $this->boxed->needsABox($line->reference->id);
    }
}
```

## `ShipmentForcing`

`Application\Contract\ShipmentForcing` says who may ship an order no authorization lets leave, through `Shipments::force()`.
`DenyShipmentForcing`, the bundle's alias, refuses everyone — see [Shipments](shipments.md#forcing-a-shipment).

| Method | Contract |
|---|---|
| `allows(Order $order, string $actor): bool` | Whether the actor, by their stable identifier, may force the shipment of the order |

```php
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceLogisticsBundle\Application\Contract\ShipmentForcing;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class VoterShipmentForcing implements ShipmentForcing
{
    public function __construct(private Security $security)
    {
    }

    public function allows(Order $order, string $actor): bool
    {
        return $this->security->isGranted('ROLE_SHIPMENT_FORCE', $order);
    }
}
```

```yaml
services:
    Phil\CommerceLogisticsBundle\Application\Contract\ShipmentForcing: '@App\Logistics\VoterShipmentForcing'
```

## Costing

`Application\Contract\StockOwnership` says whose units leave a stock level that the shop's own units and units left on
consignment share. With costing enabled, its alias points at `ShopUnitsFirst`, the shop's units first; an application,
or a consignment module, points it at a service of its own. `Application\Contract\InventoryValuation` is what an
application, a report or a catalogue reads of the value of the stock: a public alias of `InventoryValue`, registered
with or without costing. See [Costing](costing.md).

| Configuration | What it sets |
|---|---|
| `costing.enabled` | Values the stock at cost; off by default |
| `costing.method` | `weighted_average`, the default, or `fifo` |
| `costing.currency` | The ISO 4217 code every cost is given in, required once costing is on |

## Events

| Event | Dispatched by | When |
|---|---|---|
| `Domain\Event\UnitsShipped` | `Stock`, through the service `event_dispatcher` when there is one | Units left the shelf: once per `ship()` or `shipPart()` that moved units, a line per SKU and location |
| `Domain\Event\ShipmentForced` | `Shipments`, through the service `event_dispatcher` when there is one | Someone forced a shipment no authorization let leave, once it is kept |
| `Domain\Event\ShipmentTracked` | `Shipments`, through the service `event_dispatcher` when there is one | A shipment that left without its number received it, from the counter's receipt |

The events carry identifiers and counts only — see [Shipments](shipments.md#units-shipped).

## Repositories

Each repository port is a public alias of the module's Doctrine adapter; an application points it at a service of
its own under the same contract. `DoctrineLogisticsRepository` implements them all.

| Port | What a store of the application's own keeps |
|---|---|
| `StockRepository` | Every movement in the journal, `levelsOfSkus()` reading many SKUs at once |
| `LocationRepository` | The locations, and those open |
| `DeliveryMethodRepository` | The delivery methods, and those active |
| `ShipmentRepository` | The shipments of an order |
| `Domain\Contract\LineCancellationRepository` | The cancelled rest of an order's lines, oldest first |
| `ShippingCostRepository` | One cost per shipment, and the costs of an order |
| `StockPolicyRepository` | Whether each SKU sells without stock |
| `ConventionRepository` | Conventions, the quantities prepared for them, `conventionsMeeting()` and `conventionSkus()` in one query each, and the units sent to print |
| `PurchaseOrderRepository` | Purchase orders, and those open |
| `SerialNumberRepository` | Serialised units, how many are in stock at a location, those of an order |
| `ShippingDocumentRepository` | The numbers of delivery notes and picking slips |
| `ShippingWaveRepository` | Shipping waves, those planned, and the orders of each |
| `Domain\Contract\CostRepository` | Cost layers, with those given and not flushed yet, and the cost journal, summed per SKU and location or per sale, and paged |

## Services

| Service | How an application relies on it |
|---|---|
| `Stock` | Receives, counts, adjusts, transfers, reserves, ships and takes customer returns back; public — see [Stock](stock.md) |
| `Shipments` | Ships in one parcel or several, with carrier and tracking, cancels the rest of a line, enters a tracking number later; public — see [Shipments](shipments.md) |
| `DeliveryOptions` | The delivery methods of a zone that no item rules out, their prices and estimated days, and those an item rules out; public — see [Delivery](delivery.md) |
| `ShippingLabels` | The carriers' rates and labels, the cost of each shipment, an order's margin; public — see [Carriers](carriers.md) |
| `ConventionStock` | The quantities prepared per convention, what is left to print, the route of an order placed online; public — see [Conventions](conventions.md) |
| `Purchasing` | Purchase orders, the unit cost and owner of their lines, and their receipts; public — see [Purchasing](purchasing.md) |
| `SerialNumbers` | The serial number of each unit; public — see [Purchasing](purchasing.md) |
| `ShippingDocuments` | Delivery notes and picking slips; public — see [Shipments](shipments.md) |
| `ShippingWaves` | Orders planned to ship together on an estimated day; public — see [Shipments](shipments.md) |
| `InventoryValuation` | The unit cost of a SKU, the stock at cost, the cost of sales, the cost journal; public — see [Costing](costing.md) |

With `phil/commerce-returns-bundle`, its logistics restocking, or a `Restocking` of the application's own, puts returned
units back in stock through `Stock::returnFromCustomer()`, at the cost they left at when costing is enabled.
