# Extension points

What the module plugs into `phil/commerce-bundle`, and what an application implements, configures or relies on. The
ports of the core and their contracts are described there.

## The core's ports it implements

| Port | Service | Tag |
|---|---|---|
| `PaymentGateway` | `ReturnsGateway`, for the method `exchange` | `phil_commerce.payment_gateway` |
| `DocumentTypes` | `ReturnDocumentTypes`, the series `return_slip` | `phil_commerce.document_types`, by autoconfiguration |

See [Scope](scope.md).

## Its own ports

### `Restocking`

`Phil\CommerceReturnsBundle\Application\Port\Restocking` — puts back on the shelf what came back resellable. A service
implementing it is tagged `phil_commerce_returns.restocking` by autoconfiguration; every one runs when a return is
received, in the transaction that records it.

| Method | Contract |
|---|---|
| `restock(SellableReference $line, int $quantity, string $return, DateTimeImmutable $at): void` | Puts the units back — a stock movement of `phil/commerce-logistics-bundle`, or the application's own; `$line` is the order line's reference, and what goes back on the shelf is its `unconfigured()` sellable |

`Infrastructure\Logistics\LogisticsRestocking` is the module's own, on `phil/commerce-logistics-bundle`, registered and
tagged when `logistics_restocking` is enabled; an application that restocks otherwise leaves it off, so that no unit
comes back twice.

### `StoreCreditGranter`

`Phil\CommerceReturnsBundle\Application\Port\StoreCreditGranter` — gives a customer store credit for a return.
`StoredValueStoreCredit` uses `phil/commerce-stored-value-bundle` when it is registered; an application aliases the
port to its own otherwise.

| Method | Contract |
|---|---|
| `grant(string $customer, Money $amount, DateTimeImmutable $at, string $note, string $orderNumber): void` | Credits the customer with the amount, in the order's currency |

### `SetParts`, `SpecialDiscounts`, `ShipmentDates`

`Phil\CommerceReturnsBundle\Application\Contract\…` — what other modules know of an order. Each is served by an
adapter the module registers when the module that knows is registered; an application aliases the port to its own
service otherwise.

| Port | Method | Adapter |
|---|---|---|
| `SetParts` | `partsOf(SellableReference $reference): list<string>` — the parts one unit of a set holds, as order lines would name them | `CatalogSetParts`, on `phil/commerce-catalog-bundle` |
| `SpecialDiscounts` | `isSpecial(Adjustment $adjustment): bool` — whether a promotion adjustment is a special's | `PromotionSpecials`, on `phil/commerce-promotions-bundle` |
| `ShipmentDates` | `lastShippedAt(string $orderNumber): ?DateTimeImmutable` | `LogisticsShipmentDates`, on `phil/commerce-logistics-bundle` |

### `ReturnLabels`

`Phil\CommerceReturnsBundle\Application\Contract\ReturnLabels` — asks a carrier for the label of an authorized
return. The application implements it — an adapter per carrier — and aliases the port; `Returns::label()` is refused
without one.

| Method | Contract |
|---|---|
| `labelFor(ReturnRequest $return, DateTimeImmutable $at): ReturnLabel` | The carrier, the tracking number, and the adapter's own reference to the label's file |

### `GuestContacts`

`Phil\CommerceReturnsBundle\Application\Contract\GuestContacts` — the email address a guest gave for an order. The
core keeps no address: the application's checkout implements it and aliases the port when it enables `guest_returns`.
It is asked when a link is requested and at each use of the link, which closes once the address changes.

| Method | Contract |
|---|---|
| `emailOf(string $orderNumber): ?string` | The address given at checkout; `null` when the order is unknown or none was given |

### `RecentPrices`

`Phil\CommerceReturnsBundle\Application\Contract\RecentPrices` — the prices a sellable sold at, from the application's
history of sales or of prices. Required when `receiptless.mode` takes returns without a receipt: the container build
fails without a service of that name.

| Method | Contract |
|---|---|
| `lowestPrice(SellableReference $sellable, Currency $currency, DateTimeImmutable $since, DateTimeImmutable $until): ?Money` | The lowest price of one unit over the period, in that currency; `null` when it did not sell then |

### `ReturnSlipRenderer`

`Phil\CommerceReturnsBundle\Application\Contract\ReturnSlipRenderer` — draws a slip as a PDF.
`PagedMediaReturnSlips` serves it when `phil/paged-media` is installed; an application aliases the port to its own
renderer to draw its own slip.

| Method | Contract |
|---|---|
| `render(ReturnSlip $slip, ?string $locale = null): string` | The PDF's bytes, in the locale given |

## Repositories

`ReturnRepository` is a public alias of `DoctrineReturnRepository`; an application points it at a service of its own
under the same contract. Its `lockOrder()` is taken before the returns of an order are read: of two requests of one
order made at once, the second's write must be refused — a lock, or a version compared and swapped, in the same
transaction as the return it adds.

`CustomerReturns` is a public alias of `DoctrineCustomerReturns`, for the access and erasure requests ([Personal
data](returns.md#personal-data)); an application that replaces `ReturnRepository` points it at its own too.

## Configuration

| Option | What it extends |
|---|---|
| `window_days` | How many days after an order is placed — or last shipped — its goods may come back; 30 by default |
| `window_from` | `placed`, the default, or `shipped`: the order's last shipment, when the logistics module knows one |
| `restocking_fee` | The share kept on the lines the shop is not at fault for, in parts per million |
| `delivery_refund` | `never`, `shops_fault` (the default) or `whole_order`: when the delivery charge comes back |
| `expiry_days` | How many days an authorized return waits for its goods before `expire()` expires it; `null`, the default, for ever |
| `rate_limiter` | The service of a `symfony/rate-limiter` factory that bounds the returns each customer asks for; `null`, the default, for none |
| `logistics_restocking.enabled` | Puts resellable units back in the stock of `phil/commerce-logistics-bundle`, which must be registered; off by default |
| `logistics_restocking.location` | The code of the location every return goes to, 1 to 64 characters; `null`, the default, for the one each SKU left from |
| `slips.prefix`, `slips.digits` | The prefix and the digits of the slips' numbers; `RS-` and 8 by default |
| `guest_returns.enabled` | Returns without an account through `GuestReturns`, the application implementing `GuestContacts`; off by default |
| `guest_returns.secret` | The secret the links are signed with, 32 bytes or more; required when enabled — an environment variable, say |
| `guest_returns.link_minutes` | How long a link opens the order's returns; 1440, a day, by default |
| `guest_returns.rate_limiter` | The service of a `symfony/rate-limiter` factory that bounds the links asked for each order; `null`, the default, for none |
| `shop_reasons.reasons` | The shop's reasons by code — 1 to 32 lowercase letters, digits and underscores —, each with the module's reason it falls under; none by default |
| `shop_reasons.required_from_staff` | Whether a return the staff asks for names one of them for each line; `true` by default |
| `receiptless.mode` | `refused`, the default, `credit_or_exchange` or `refund`: returns without a receipt, the application implementing `RecentPrices` |
| `receiptless.price_days`, `receiptless.period_days` | How far back a unit's lowest price is looked for, and a customer's returns without a receipt counted; 30 days each by default |
| `receiptless.max_returns`, `receiptless.max_value` | A customer's bounds over the period: 1 return by default, and no bound on the value, in minor units; `null` for no bound |

A rate limit counts in the store its factory names: behind a load balancer, a store shared by every server, so that a
customer cannot spend the limit once per server.

## Events

`ReturnStateChanged`, `ReturnSettled` and `ReturnCreditNoteIssued` are dispatched by their class through
`event_dispatcher`, when there is one: an application listens with `#[AsEventListener]` or the tag
`kernel.event_listener` — see [Returns](returns.md#events).

## Translations

The words of the slip are the keys `phil_commerce_returns.slip.*` and `phil_commerce_returns.reason.*` of the domain
`phil_commerce_returns`, translated in `translations/phil_commerce_returns.en.php` and `.fr.php`; an application
overrides them in its own translations, and translates its own reasons as `phil_commerce_returns.shop_reason.<code>`.

## Services

| Service | How an application relies on it |
|---|---|
| `Returns` | Requests, steps, settling, expiry, labels, anonymization; public — see [Returns](returns.md) |
| `ReturnCreditNotes` | Issues the credit note of a return; public — see [Credit notes and slips](credit-notes-and-slips.md) |
| `ReturnSlips` | The slip of an authorized return, and its PDF; public, registered when a renderer is |
| `GuestReturns` | Returns without an account, through a signed link; public, registered with `guest_returns` — see [Returns](returns.md) |
| `ShopReasons` | The shop's reasons of return, for a list to pick from; public — see [Returns](returns.md#the-shops-reasons) |
