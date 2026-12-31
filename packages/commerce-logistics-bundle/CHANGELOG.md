# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-logistics-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.7.1-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

### Fixed

- The name of a location and the label of a delivery method are refused beyond 255 characters: they reached the column,
  which the database refused with an error, or MySQL cut without a sign outside its strict mode.

## 0.7.0-alpha - 2026-12-29

### Security

- **Migration.** On MySQL and MariaDB, the reservations, shipments, cancellations, documents, serial numbers, print
  jobs, wave and costs of the order `A-1` are no longer found for `a-1`, and the margins no longer sum two orders as
  one: `BinaryKeysListener` gives `order_number`, and the `reference` of the stock and of the costs, the `utf8mb4_bin`
  collation. The owners of the units and those who force a shipment take it in the same migration. See [Upgrading to
  0.7](doc/installation.md#upgrading-to-07).
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.

### Added

- `OrderReservations` reserves the stock of an order as it is placed, for a module that sells to several buyers at once:
  `lock()` makes the other orders for the same products wait and reads their levels again, `reserve()` is that of
  `Stock`. From 0.4, `phil/commerce-storefront-bundle` calls it without a setting.
- The contract `StockLocks`, which the Doctrine adapter implements. An application that stores the stock with its own
  adapters, without DoctrineBundle, declares one.

### Changed

- Requires `doctrine/dbal` 4.6 by its name, which came with the ORM until now.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- An order that is cancelled, that expires unpaid or that is forced to `cancelled` gives back the units it still holds:
  `CancelledOrderStock` listens to the core's `OrderCancelled`. An application that already called `Stock::release()`
  may stop; calling it as well changes nothing.

### Fixed

- `Stock::reserve()` called twice before one flush no longer reserves the order twice.

## 0.6.2-alpha - 2026-12-26

### Changed

- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- An order is no longer placed by a delivery method that stopped serving it: withdrawn since it was chosen, of another
  zone, or ruled out by a line. It lost its delivery charge and kept the method. `ShippingProcessor` now leaves the
  core's `DeliveryMethodWithdrawn` issue on the order, until the method serves it again or another is chosen. The core
  refuses a quote and the change of a placed order the same way: `OrderChanges::confirm()` then throws `OrderLocked`
  after it reopened the order, so the application saves nothing. A code the store does not know stays the application's.
- `DeliveryOptions::withdrawn()` returns the method of the store the order chose that no longer serves it, or `null`.

## 0.6.1-alpha - 2026-12-22

### Fixed

- The access token of Canada Post is kept for the time set around a change of time, when the clock runs in a timezone
  that has one: it was an hour off.

## 0.6.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.5.1-alpha - 2026-12-16

### Changed

- Requires `phil/ddd-bundle` 0.4, `phil/money` 0.2 and `phil/url` 0.2, the minor versions published on 2026-12-15, and
  no earlier ones.

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.5.0-alpha - 2026-12-11

A minor bump, since an order's total changes once its delivery is taxed.

### Added

- `Box` and `BoxFit`: a box of the packing station and the grams it carries at most, or an unknown limit (VA04 of the
  watch sorting of 2026-12-01). `RateRequest` and `LabelRequest::of()` take the box the parcel is packed in;
  `ShippingLabels::rates()` and `label()` refuse a parcel heavier than its box with `CarrierRefused::overweight()`
  before asking any carrier. Exactly the limit passes, a gram more does not; a box without limit lets every parcel
  through, its fit `Unknown`.
- `ShippingTaxProcessor`, tagged after the core's `TaxOrderProcessor`: GST and QST on the delivery charged, as on the
  goods it carries. The charge is shared among the tax categories of the lines that ship, in proportion to their bases,
  the leftover cents to the largest remainders; each share is taxed with its category's rates, in `Tax` adjustments
  without a line, of origin `shipping`. Requires `phil/tax`.
- `Stock` implements the core's `SellableStock` and is tagged `phil_commerce.sellable_stock`: the cart review asks it
  whether the open locations still hold the units of a product the cart holds, as `reserve()` would take them, and a
  cart it no longer covers is not placed. A SKU tracked at no open location, one that allows backorders, and any
  sellable but a product are always covered; what the order already holds — an order reopened — counts. Requires
  `phil/commerce-bundle` 0.5.6.

- `ShippingTaxProcessor` drops the rates the order's tax exemption lifts while it holds, at the instant of its clock,
  given as its fourth argument, `$clock`. Delivery to a buyer exempted on a proof is exempted as the goods are.
- The documentation of delivery taxes cites its sources: Revenu Québec's interpretation letter 00-0112425
  (2001-02-19) and the CRA's GST/HST interpretation 52333 (2004-08-03), which make delivery follow the goods' tax
  status and accept a split by their value applied consistently.

### Changed

- A delivery charge is now taxed: an order with a tax zone and a charged delivery gains `Tax` adjustments, and its
  total changes. An application that taxed delivery itself removes its own processor.
- Requires `phil/commerce-bundle` 0.5.6 in its constraint too, which still read 0.5.5.
- The description in `composer.json` names the box weight limits and the delivery taxed as the goods it carries.
- A test proves that `CanadaPostCarrier` cancels an answer too large once it has read past the limit, through a test
  client that keeps the responses it returns.

## 0.4.0-alpha - 2026-12-08

A change of schema in alpha, a minor bump: the tables of reservations and purchase orders each gain a `version`
column, 1 for the rows already there; reservations gain a `released` column, 0 for the rows already there, shipments a
nullable `tracked_at` and a nullable `tracking_corrections`, and the cancelled rest of order lines a table of its own. The migration on MySQL, which
`doctrine:migrations:diff` writes:

```sql
ALTER TABLE phil_commerce_logistics_reservation ADD version INT DEFAULT 1 NOT NULL;
ALTER TABLE phil_commerce_logistics_purchase_order ADD version INT DEFAULT 1 NOT NULL;
ALTER TABLE phil_commerce_logistics_reservation ADD released INT DEFAULT 0 NOT NULL;
ALTER TABLE phil_commerce_logistics_shipment ADD tracked_at DATETIME DEFAULT NULL;
ALTER TABLE phil_commerce_logistics_shipment ADD tracking_corrections JSON DEFAULT NULL;
CREATE TABLE phil_commerce_logistics_line_cancellation (id CHAR(36) NOT NULL, order_number VARCHAR(64) NOT NULL, line VARCHAR(255) NOT NULL, quantity INT NOT NULL, cancelled_at DATETIME NOT NULL, INDEX IDX_F7036E1C551F0F81 (order_number), PRIMARY KEY (id));
```

A shipment tracked before this version keeps an empty `tracked_at`; a reservation released before it keeps 0 in
`released`, which only a held reservation reads.

### Added

- The days of a convention are documented as calendar days, read back from the `date` columns in the default time
  zone of PHP; the tests give their instants in UTC.
- `Application\Contract\LineShipping`, tagged `phil_commerce_logistics.line_shipping` by autoconfiguration, says
  whether an order line leaves in a parcel; `EveryLineShipping` ships a line unless one of them says no, and every line
  ships without any. `FulfilmentState::NotRequired` is the state of an order whose lines none ship.
  `StockRefused::notShipping()` refuses to ship such a line.
- `Shipments::cancelLeft()` cancels the rest of an order line — every unit left, or some — after a first parcel or
  before any (VA02): a `Domain\Model\LineCancellation` keeps the units, order and moment, stored by the new port
  `Domain\Contract\LineCancellationRepository`, which `DoctrineLogisticsRepository` implements; the line's
  reservations give the units back, newest first, through `Stock::releasePart()` and `Reservation::releasePart()`,
  each in a `released` movement. `Shipments::progress()` gives each line that ships as a
  `Domain\Delivery\LineProgress` — ordered, shipped, cancelled, left —, and `left()` and `state()` count the
  cancelled units: an order whose every unit left or was cancelled is shipped, or `NotRequired` when nothing of it
  left. `StockRefused::overCancelled()` and `cancellationsNotKept()` say why a cancellation is refused.
- `Shipments::track()` and `Shipment::track()` enter, once, the tracking number of a parcel that left without one —
  dropped off at the post office counter (VA03) —, keep when in `Shipment::$trackedAt`, and dispatch the new event
  `Domain\Event\ShipmentTracked`; `Shipment::isTracked()` says whether the customer has a tracking link yet.
- `Shipments::correctTracking()` and `Shipment::correctTracking()` replace a wrong tracking number — a digit mistyped
  from the counter's receipt —, never silently: the shipment keeps each correction, oldest first, as a
  `Domain\Delivery\TrackingCorrection` — the number replaced, the right one, when, who and why —, which
  `Shipment::trackingCorrections()` gives, and the new event `Domain\Event\ShipmentTrackingCorrected` sends the
  customer the right link. A number not yet entered, or the same one, is refused.
- `Application\Contract\DeliveryEligibility`, tagged `phil_commerce_logistics.delivery_eligibility` by
  autoconfiguration, says whether an order line rules a delivery method out (VA05). `DeliveryOptions::for()` offers a
  method only when no line that ships rules it out, through `AnyDeliveryEligibility`, and
  `DeliveryOptions::exclusions()` lists the methods withdrawn, each a `Domain\Delivery\DeliveryExclusion` with the
  lines that exclude it, for the cart to name the item; the method comes back once the item leaves the order.

### Changed

- `Shipment::$tracking` is no longer `readonly`, only privately set: `track()` fills it once, `correctTracking()`
  replaces it. `DeliveryOptions` takes a
  `DeliveryEligibility` and a `LineShipping`, and `Shipments` a `LineCancellationRepository`, each optional.
- `FulfilmentState` gains the case `NotRequired`: a `match` over its cases without a default arm needs one more.
- `Reservation` and `PurchaseOrder` carry a Doctrine version column, as `StockLevel` does: a flush that changes one over
  a copy another request changed since it was read throws Doctrine's `OptimisticLockException`, and the caller retries
  that unit of work in a new entity manager.
- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

### Fixed

- The state of an order no longer counts the lines that do not ship: an order of two games, a workshop and the
  delivery stayed partial once both games had left, never shipped, and a workshop alone stayed unshipped. `Shipments::state()`, `left()` and
  `ship()` read only the lines every `LineShipping` says ship; the catalogue's says no for a digital product or a
  service.

### Security

- Two returns of one order taken back at once, each to its own location, no longer both count the same units: the
  levels differ, so their versions let both through, and the units came back twice, stock that was never there. The
  reservation's version refuses the second.
- Two receipts of one purchase order at once, each of its own SKU, no longer write over one another: the second wrote
  the units received over the first's, which were then expected and received again. The order's version refuses the
  second.
- `Stock::shipPart()` refuses a quantity below one with `StockRefused::quantity()`, before any lookup, as
  `returnFromCustomer()` does; it answered a part of zero or less as if that many units had left.
- Requires `phil/commerce-bundle` 0.5.5-alpha, whose payment webhook refuses a body declared too long before reading it,
  and whose messages no longer copy a client address; earlier versions are no longer accepted.

## 0.3.2-alpha - 2026-12-01

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.

### Security

- Requires `phil/commerce-bundle` 0.5.4-alpha, which bounds the body of a payment webhook it reads before the gateway
  verifies it, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are no longer
  accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.3.1-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.3.0-alpha - 2026-11-25

A behaviour change in alpha, a minor bump — an order ships once its payments cover what
it is due, or once an authorization of the application says so, and the table of shipments gains two columns,
`forced_by` and `force_reason`, null for the shipments already there.

### Added

- Authorized shipments: the port `ShipmentAuthorization`, tagged `phil_commerce_logistics.shipment_authorization` by
  autoconfiguration, which `Shipments::ship()` asks through `AnyShipmentAuthorization`, an order leaving when one says
  yes; `PaidShipmentAuthorization`, the bundle's own, says yes once the payments of the core's `Payments::summary()`
  cover what the order is due; `Shipments::isAuthorized()`; `StockRefused::notAuthorized()`.
- Forced shipments: `Shipments::force()`, for whoever the port `ShipmentForcing` allows — `DenyShipmentForcing`, the
  default alias, refuses everyone —, with a reason of 1 to 255 characters on one line; `Shipment::forced()`,
  `wasForced()`, `forcedBy` and `forceReason`, the columns `forced_by` and `force_reason` of the table of shipments,
  null for a shipment an authorization let leave; the event `ShipmentForced`, the shipment, the order and who forced it,
  dispatched through the service `event_dispatcher` when there is one; `StockRefused::forcingRefused()`.

### Changed

- `Shipments` takes a `ShipmentAuthorization` as its third argument, then a `ShipmentForcing` and an event dispatcher,
  both optional; the bundle wires them. An order whose payments do not cover what it is due — unpaid, a deposit only, a
  payment pending — no longer ships; an application that shipped such orders adds its own authorization, or forces them.

### Security

- An order ships only once it is paid or otherwise authorized: before, `Shipments::ship()` let any placed order leave, a
  deposit or nothing paid at all; forcing it takes a permission, and the shipment keeps who forced it and why.

## 0.2.0-alpha - 2026-11-24

### Added

- `UnitsShipped` and `ShippedLine`: `Stock::ship()` and `Stock::shipPart()` dispatch, by its class, once per call that
  moved units, the order's number and, per SKU and location, the units that left, at the call's moment in UTC; no
  personal data. It is dispatched after the movements are written to the unit of work and before the application
  flushes it, through the service `event_dispatcher` when there is one; the bundle requires
  `symfony/event-dispatcher-contracts`.
- Customer returns: `Stock::returnFromCustomer()` puts units a customer sent back on a shelf under the order's number,
  never more of a SKU than left with the order and did not come back yet, refused otherwise with
  `StockRefused::overReturned()`; the movement kind `returned`; `Reservation::shipped()`, `returned()`, `returnable()`
  and `returnPart()`, and the reservation's `returned` column, 0 by default.
- Adjustments by a difference: `Stock::adjust()` and `StockLevel::adjust()` change what is on hand by a difference,
  never below zero, refused otherwise with `StockRefused::belowZero()`, under the level's version; the movement kind
  `adjusted`.
- The unit cost and owner of purchase order lines: `PurchaseLine`, which `Purchasing::order()` and `PurchaseOrder::of()`
  take in place of the units of a SKU, with an optional `Money` unit cost and an optional owner, the caller's own
  identifier; `PurchaseOrder::line()`, which a receipt reads back; the purchase order's `line_terms` column, null when
  no line gives them. A database of 0.1.0-alpha gains the two columns and nothing else changes.
- Costing, off by default: the configuration `costing.enabled`, `costing.method` — `weighted_average` or `fifo` — and
  `costing.currency`; `Costing`, which `Stock` and `Purchasing` call with each movement, `CostLayer` and `CostEntry`,
  tables `phil_commerce_logistics_cost_layer` and `_cost_entry`, `CostingMethod`, `CostEntryKind`, `CostShare` and
  `CostRefused`; `CostRepository`, implemented by `DoctrineLogisticsRepository`, which finds the layers and entries
  given to it and not flushed yet. Units come in at the unit cost of their purchase order line, or the one given to
  `Stock::receive()`, and leave at the pool's average or from the oldest layer, in integers through
  `Money::allocate()`; units without a known cost are counted apart, as uncosted.
- Landed costs: `Purchasing::receive()` takes the freight, duties and brokerage of a receipt and shares them over its
  lines of the shop's units with a unit cost, in proportion to their value, to the minor unit.
- Variances by reason: `VarianceReason`, `Stock::adjustFor()` and the reason of `Stock::count()`, kept in the stock
  journal's `reason` column, null by default, and, with costing, in the cost journal beside the value of the units at
  cost.
- Customer returns at their cost: with costing, `Stock::returnFromCustomer()` puts the units back at their share of
  what the order's issues cost, under either method.
- Consigned units: units received with an owner hold no value and never enter the shop's layers; `StockOwnership`,
  whose alias an application points at its own service, says whose units leave a level the shop and owners share, and
  `ShopUnitsFirst` lets the shop's own leave first.
- `InventoryValuation`, a public alias of `InventoryValue`: the unit cost of a SKU, the stock valued at a moment
  (`ValuedStock`), the cost of sales of a period (`SaleCost`) and the cost journal, a page at a time.

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `symfony/event-dispatcher-contracts` 3.8,
  `symfony/http-client-contracts` 3.8, `symfony/polyfill-php86` 1.43, …), and of each development requirement
  (`doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).
- It requires `phil/commerce-bundle` 0.5, the minor released the same evening.

### Fixed

- It requires `phil/commerce-bundle` 0.4, the version published on 2026-11-20, beside which its requirement of 0.2 or
  0.3 kept it from installing.

## 0.1.0-alpha - 2026-11-20

### Added

- `Location`, `StockLevel`, `StockMovement`, `Reservation`, `MovementKind`, `ReservationState`, `StockRefused`; the
  `Stock` service, whose `reserve()` reserves an order once, leaving an order that already has reservations as it
  is, refuses an order that is not placed (`StockRefused::notReservable()`), and looks the stock up once per order,
  for its product lines only, the configured lines of one SKU reserved together from the same stock; a shipment that
  asks a level for more units than it holds on hand is refused before anything moves (`StockRefused::notOnHand()`).
- Backorders: `StockPolicy` and `StockPolicyRepository`, table `phil_commerce_logistics_stock_policy`, a flag per SKU
  with neither threshold nor ceiling; `Stock::allowBackorders()`, `forbidBackorders()`, `allowsBackorders()` and
  `backordered()`, `StockLevel::backorder()` and `backordered()`, `Reservation::backorder()`, the movement kind
  `backordered`: the shortfall of a SKU that allows backorders is reserved at its first open location.
- `DeferredStock`, the core's `StockCommitments`, tagged `phil_commerce.stock_commitments`: the stock of a sale paid
  later is reserved when its policy commits it and released when the sale is cancelled, at the PSR-20 clock's moment.
- Conventions: `Convention`, `ConventionQuantity`, `PrintJob` and `ConventionRepository`, tables
  `phil_commerce_logistics_convention`, `_convention_quantity` and `_print_job`; `ConventionStock`, whose `toPrint()`
  sends the convention items of an order placed online to print while a convention falls within `window_days` (30 by
  default), or when their stock is short, and whose `shortfall()` gives what is left to print for a convention;
  `Stock::reserve()` leaves those items to print and reserves the rest; the `PrintOnDemand` port, tagged
  `phil_commerce_logistics.print_on_demand` by autoconfiguration, called once per order and SKU; the configuration
  `conventions.window_days` and `conventions.online_channels`.
- Purchasing: `PurchaseOrder`, `PurchaseState`, `PurchaseRefused` and `PurchaseOrderRepository`, table
  `phil_commerce_logistics_purchase_order`; `Purchasing`, which opens purchase orders of 1 to 500 SKUs, receives
  against them into the journal under their number, closes them and gives what is on order.
- Serial numbers: `SerialNumber`, `SerialState` and `SerialNumberRepository`, table
  `phil_commerce_logistics_serial_number`; `SerialNumbers`, which registers units at a location, never more than it
  holds on hand, moves, ships and puts them back, 1 to 1,000 per call.
- Documents: `LogisticsDocumentTypes`, the core's `DocumentTypes`, tagged `phil_commerce.document_types`, with the
  series `delivery_note` and `picking_slip` and the configuration `documents`; `ShippingDocument`,
  `ShippingDocumentKind` and `ShippingDocumentRepository`, table `phil_commerce_logistics_document`;
  `ShippingDocuments`, which numbers a delivery note once per shipment and a picking slip once per order, and gives
  `DeliveryNote`, `DeliveryNoteLine`, `PickingSlip` and `PickingLine`, with the order's gift wrapping, message and
  hidden prices.
- Shipping waves: `ShippingWave`, `WaveAssignment` and `ShippingWaveRepository`, tables `phil_commerce_logistics_wave`
  and `_wave_order`; `ShippingWaves`, which plans, assigns, reschedules and releases them.
- Shipments: `Shipment`, its units by line in the column `line_items`, `FulfilmentState`, `ShipmentRepository`, `Shipments`; `Stock::shipPart()`,
  `Reservation::shipPart()` and `remaining()`, and the reservation's `shipped` column.
- `DeliveryMethod` and `DeliveryKind`: `serves()` compares currency codes, and `costFor()` and `freeFrom()` read the
  price once; `DeliveryOptions`; `ShippingProcessor`, the core's `OrderProcessor`, after the catalogue's promotions
  and before the taxes.
- Carriers: the `CarrierGateway` port, tagged `phil_commerce_logistics.carrier` by autoconfiguration; `Parcel`,
  `ShippingAddress`, `RateRequest`, `LabelRequest`, `RateQuote`, `Label`, `ShippingMargin` and `CarrierRefused`;
  `ShippingCost`, one per shipment, and `ShippingCostRepository`; `ShippingLabels`, which asks the carriers' rates,
  the cheapest first, buys their labels, records what each shipment cost and reads an order's margin against its
  delivery charge, never changing the order.
- `CanadaPostCarrier`, `CanadaPostCredentials` and `CanadaPostPayloads`: Canada Post's REST API in JSON on Symfony's
  HTTP client, its OAuth 2.0 token kept until shortly before it expires and reset between the requests of a worker,
  links followed to the API's own scheme, host and port only, each read by `phil/url` and sent as it was read,
  answers read chunk by chunk within a limit and checked field by field;
  the bundle requires `ext-mbstring`, `psr/clock`, `symfony/clock`, `symfony/http-client-contracts` and
  `symfony/service-contracts`; the field names are not yet compared with Canada Post's OpenAPI document.
- `LocationRepository`, `StockRepository` with `levelsOfSkus()`, the levels of several SKUs in one lookup,
  `DeliveryMethodRepository` and `DoctrineLogisticsRepository`, which also stores the costs of shipments and implements
  every repository of the module, its queries sorted by PHP's `\SortDirection` through `symfony/polyfill-php86`.
- `PhilCommerceLogisticsBundle`, extension alias `phil_commerce_logistics`, which refuses to load without
  `PhilCommerceBundle`; its configuration `carriers.canada_post` registers Canada Post's adapter, its credentials read
  from the environment.
- The Flex recipe in `recipe/0.1`: the bundle registered, its defaults needing no configuration file.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
