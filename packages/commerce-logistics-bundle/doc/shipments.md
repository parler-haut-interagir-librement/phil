# Shipments

An order leaves in one parcel or several. Each shipment names how many units of which lines leave, takes them off
the shelf from the order's reservations, and keeps the carrier and the tracking number.

```php
$shipments->ship($order, $clock->now(), ['product:DICE' => 4], carrier: 'Canada Post', tracking: 'CP123456789CA');
$shipments->left($order);    // ['product:DICE' => 2, 'product:MAP' => 1]
$shipments->state($order);   // FulfilmentState::Partial
$shipments->ship($order, $clock->now());   // everything left
```

- Lines are named as the order names them, `type:id`. Only a placed order ships, and no line ships more than is left
  of it.
- A `product` line takes its units from the order's reservations, in the order they were made; a line of another
  type, or a product not tracked, leaves without touching the stock.
- Shipping more of a SKU than its reservations still hold is refused; releasing the order afterwards gives back only
  what is still held.

## Lines that do not ship

A workshop, a download or a gift card sent by e-mail never leaves in a parcel. `Shipments` asks the `LineShipping`
services, tagged `phil_commerce_logistics.line_shipping`, about each line, and a line ships unless one of them says
no; with none, every line ships.

- **Neither shipped nor counted**: a line that does not ship is not in `left()`, shipping it is refused with
  `StockRefused`, and `state()` reads only the lines that ship. An order of two games and a workshop is partial once
  one game left and shipped once both did.
- **`FulfilmentState::NotRequired`** is the state of an order whose lines none ship: the workshop alone needs no
  shipment.
- **The catalogue says it for its products**: with `phil/commerce-catalog-bundle` registered, a digital product or a
  service does not ship. Another module, or the application, adds its own by implementing the port
  ([extension-points.md](extension-points.md#lineshipping)).

## Cancelling the rest of a line

A club orders ten games, receives six, and gives up on the four still to come. `cancelLeft()` keeps the units that will
no longer leave, gives their reservations back, and leaves what was ordered and what left as they were: support still
finds the first request and the first parcel.

```php
$shipments->cancelLeft($order, 'product:GAME', $clock->now());       // the four left; or a quantity: 2
$progress = $shipments->progress($order)['product:GAME'];
// $progress->ordered 10 · $progress->shipped 6 · $progress->cancelled 4 · $progress->left 0
$shipments->state($order);    // FulfilmentState::Shipped
```

- **Within what is left**: only a placed order's line that ships is cancelled, one unit or more and never more than is
  left to deliver; anything else is refused with `StockRefused`.
- **The stock comes back**: a `product` line's reservations give their units back, newest first, each in a `released`
  movement of the journal; the oldest — the ones a partial shipment takes from — keep theirs. A reservation with
  nothing left held is shipped if some of it left, released otherwise. The next picking slip no longer lists the
  cancelled units, and a backorder cancelled no longer waits for goods.
- **The state follows**: `left()` and `state()` count the cancelled units as gone. An order whose every unit left or
  was cancelled is shipped, or needs no shipment (`NotRequired`) when nothing of it left.
- **A journal of their own**: each cancellation is a `LineCancellation` — order, line, units, moment — kept by the
  `LineCancellationRepository`; without one, `cancelLeft()` is refused and nothing is counted cancelled.

## A tracking number after the drop-off

A parcel dropped off at the post office counter leaves before its number exists: it ships without one, and the number
on the counter's receipt is entered afterwards.

```php
$shipment = $shipments->ship($order, $clock->now(), carrier: 'Canada Post');   // no number yet
$shipment->isTracked();     // false: no tracking link to show
$shipments->track($shipment, '7023210039414604', $clock->now());
$shipment->trackedAt;       // when the number was entered
```

- **Once**: a number already entered is never replaced, and is checked as at shipping, 1 to 128 visible ASCII
  characters. An internal reference is not a tracking number: until `isTracked()`, the customer sees no link.
- **Announced**: `track()` dispatches `ShipmentTracked` — the shipment and the order — on the event dispatcher, for
  the listener that sends the customer the link.
- A shipment that leaves with its number is tracked when it leaves: its `trackedAt` is its `shippedAt`.

### A wrong number corrected

A number mistyped from the receipt, or the label of another parcel, is replaced by `correctTracking()`, with who
replaces it and why:

```php
$shipments->correctTracking($shipment, '7023210039414604', $clock->now(), $staff->id, 'Two digits swapped');
$shipment->trackingCorrections();   // [TrackingCorrection: previous, corrected, at, actor, reason]
```

- **Kept**: the shipment keeps every correction, oldest first, in its `tracking_corrections` column: the number
  replaced, the right one, the moment in UTC to the second, the actor's stable identifier and the reason, 1 to 255
  characters on one line. `trackedAt` becomes the moment of the correction.
- **Refused**: a shipment without a number yet, which `track()` takes, and the number it already has.
- **Announced**: `ShipmentTrackingCorrected` — the shipment and the order — for the listener that sends the customer
  the right link.

## Authorized to ship

An order leaves once it is authorized. `Shipments::ship()` asks the `ShipmentAuthorization` services, tagged
`phil_commerce_logistics.shipment_authorization`, and ships when one of them says yes; otherwise it throws
`StockRefused` and nothing leaves the shelf.

- **By default, the payments cover what is due.** `PaidShipmentAuthorization` reads the core's `Payments::summary()`:
  what the processors captured, less what went back, must be the order's total or more. An unpaid order, a deposit
  alone, a payment still pending or a refund that leaves less than the total keeps the order; an order of nothing is
  covered.
- **Another authorization may let it leave.** `phil/commerce-wholesale-bundle` adds one for a buyer on credit, within the
  credit of the account; an application adds its own by implementing the port
  ([extension-points.md](extension-points.md#shipmentauthorization)). An authorization only answers.
- **`isAuthorized()`** tells a page whether to offer the button, without shipping.

```php
if (!$shipments->isAuthorized($order)) {
    // waiting for the payment
}
```

## Forcing a shipment

An order no authorization lets leave — paid at the door, an exchange agreed by phone — is shipped by someone allowed to
force it, for a reason:

```php
$shipments->force($order, 'manager-2', 'Paid in cash at the counter', $clock->now(), carrier: 'Canada Post');
```

- **Nobody forces by default**: the `ShipmentForcing` port answers, and `DenyShipmentForcing`, the bundle's alias,
  refuses everyone until the application aliases its own, usually on its security voters
  ([extension-points.md](extension-points.md#shipmentforcing)). A refusal throws `StockRefused`.
- **The shipment is its own journal**: it keeps who forced it, `forcedBy`, a stable identifier of 1 to 255 visible
  ASCII characters without `@`, and why, `forceReason`, 1 to 255 characters on one line; `wasForced()` tells a forced
  shipment from another. The columns `forced_by` and `force_reason` are those of the table of shipments.
- **It is announced** by `ShipmentForced`, through the application's event dispatcher, once the shipment is kept: the
  shipment's identifier, the order's number and who forced it, never the reason, so the event may cross a Messenger
  transport as it is.
- What a forced shipment cannot change: only a placed order ships, and no line ships more than is left of it.

## Units shipped

When units leave the shelf, `Stock` dispatches `UnitsShipped` through the application's event dispatcher, by its class:
what a ledger of owners, a sales report or a notification listens to.

```php
use Phil\CommerceLogisticsBundle\Domain\Event\UnitsShipped;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class RecordTheSale
{
    public function __invoke(UnitsShipped $event): void
    {
        foreach ($event->lines as $line) {
            // $event->orderNumber, $line->sku, $line->location, $line->units, $event->occurredAt()
        }
    }
}
```

- **One event per call that moved units**: `Stock::ship()` announces every unit of the order that left, and
  `Stock::shipPart()` — which `Shipments::ship()` calls once per product line — those of one SKU. A call that moves
  nothing — an order shipped already, a SKU not tracked — dispatches nothing.
- **A line per SKU and location**, with the units that left from there; `units()` gives the total. The moment is the
  one the call was given, in UTC.
- **No personal data**: the order's number, SKUs, locations and units only. A listener reads what else it needs from
  its own store, and the event can cross a Messenger transport as it is.
- **After the journal, before the commit.** The event is dispatched once the movements are written to the unit of work,
  and before the application flushes it, as the core's events are. A listener that writes to the database writes in
  the same transaction: the sale and the movement are committed together, or neither is. A flush retried after a
  failure does not dispatch the event again, since it is dispatched by the call, not by the flush; a call made again
  in a new unit of work after a rollback announces what it moves then. A listener that reaches the outside world —
  an e-mail, a webhook — does it after the commit, through Messenger with Doctrine's transaction middleware for
  instance.
- Without an event dispatcher, nothing is dispatched, and units ship as before.

## Delivery notes and picking slips

`ShippingDocuments` issues the delivery note of a shipment and the picking slip of an order. `LogisticsDocumentTypes`
declares both to the core's register of document types, tagged `phil_commerce.document_types`, each numbered in its
own series without gaps: `DN-00000001`, `PS-00000001` by default.

```php
$slip = $entityManager->wrapInTransaction(fn () => $documents->pickingSlip($order, $clock->now()));
$slip->lines;         // [PickingLine('DICE', 'store', 2), PickingLine('DICE', 'warehouse', 1), PickingLine('MAP', null, 2)]
$slip->giftWrapped;   // true: wrap it, in recycled wrap when $slip->recycledWrap

$note = $entityManager->wrapInTransaction(fn () => $documents->deliveryNote($order, $shipment, $clock->now()));
$note->lines;         // [DeliveryNoteLine('product:DICE', 'Dice', 2, Money 10.00 CAD), …]
$note->giftMessage;   // 'Bonne fête!'
```

- **A number is drawn inside the transaction that stores the document**, as the core's register asks: wrap the call in
  `wrapInTransaction()`. A document is numbered once — one delivery note per shipment, one picking slip per order —,
  and issuing it again gives back its number and moment, with what the order holds now.
- **The picking slip** lists the units still held for the order, by location then by SKU, and last the product lines
  whose stock is not tracked, without a location. It says whether to wrap the order, and in which wrap.
- **The delivery note** lists what the parcel holds of each line, with the carrier and tracking number, and the gift
  options of the order: the wrapping, the message for the person who receives it, and no unit price when the order
  hides its prices. The core charges the wrapping itself, through its `GiftWrapping` processor.
- `DeliveryNote` and `PickingSlip` are what the application prints, in the template it chooses.

## Shipping waves

`ShippingWaves` plans orders that leave together on an estimated day — the goods of a preorder arriving, a print run
—, shows the buyer that day, and releases the wave when it comes.

```php
$waves->plan('january', 'January run', new DateTimeImmutable('2027-01-15'));
$waves->assign('2026-0412', 'january');
$waves->estimatedOn('2026-0412');            // 2027-01-15
$waves->reschedule('january', new DateTimeImmutable('2027-01-29'));
$orders = $waves->release('january', $clock->now());   // the numbers of its orders, ready to ship
```

- An order is in one wave at most: assigning it again moves it, `withdraw()` takes it out.
- A released wave keeps its orders and its day: it is no longer assigned to, withdrawn from, rescheduled or released.
- `planned()` lists the waves not released yet, the earliest first.

## Storage

| Table | Holds |
|---|---|
| `phil_commerce_logistics_shipment` | `id` (UUID v7), `order_number`, `line_items` (JSON, units by line), `shipped_at`, `carrier`, `tracking`, `tracked_at`, `tracking_corrections` (JSON, null until the first); indexed by order |
| `phil_commerce_logistics_line_cancellation` | `id` (UUID v7), `order_number`, `line`, `quantity`, `cancelled_at`; indexed by order |
| `phil_commerce_logistics_document` | `number` (primary key), `kind` (`delivery_note`, `picking_slip`), `order_number` (indexed), `shipment` (empty for a picking slip), `issued_at`; unique by kind, order and shipment |
| `phil_commerce_logistics_wave` | `code` (primary key), `name`, `estimated_on` (date), `released_at`; indexed by release and day |
| `phil_commerce_logistics_wave_order` | `order_number` (primary key), `wave` (indexed) |

A reservation also keeps how many of its units already left, in its `shipped` column, and how many it gave back
before they left, in its `released` column.
