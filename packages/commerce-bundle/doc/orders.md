# Orders

An order is built line by line, then its adjustments are recomputed by the order processors. The core holds the
order and the ports; what is sold and at what price comes from the modules and the application.

| Type | Role |
|---|---|
| `Domain\Model\Order` | The order: number, currency, lines, adjustments, tax zone, state; totals always computed |
| `Domain\Order\OrderState` | `Cart`, `Quoted`, `Placed`, `Cancelled` |
| `Domain\Repository\OrderRepository` | Finds and stores orders; `DoctrineOrderRepository` with DoctrineBundle |
| `Domain\ValueObject\OrderLine` | One line: what is sold, quantity, unit price, tax category, configuration ([options.md](options.md)) |
| `Domain\ValueObject\SellableReference` | What a line sells: a type and an identifier, `product:42`, and a configured line's fingerprint |
| `Domain\ValueObject\Sellable` | What a module says about a reference: description, base unit price, tax category, options, the most units an order holds |
| `Domain\ValueObject\PricingContext` | What a price may depend on: quantity, moment, customer group, channel |
| `Domain\ValueObject\Adjustment` | An amount on the order or a line, with its label; neutral or not; its origin, as its processor names it |
| `Domain\Adjustment\AdjustmentType` | `Option`, `Promotion`, `Proration`, `Tax`, `Shipping`, `Fee`, `Tip` |
| `Application\OrderModifier` | Changes an order through the ports and recomputes it; reviews a cart before it is placed |
| `Domain\ValueObject\CartIssue`, `Domain\Order\CartIssueKind` | A problem kept on a cart until resolved: `PriceChanged`, `Unavailable`, `PaymentMethodWithdrawn`, `DeliveryMethodWithdrawn`, `QuantityAboveLimit` |
| `Application\PaymentMethods` | The payment methods accepted now: a gateway's, or paid offline |

## Example

```php
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Currency;

$order = Order::open('2026-0001', Currency::of('CAD'));
$context = PricingContext::of(1, $clock->now(), customerGroup: 'wholesale', channel: 'web');

$modifier->add($order, SellableReference::of('product', 'dice'), 2, $context); // OrderModifier, from the container
$modifier->changeTaxZone($order, 'QC');

$order->itemsTotal();        // the lines, at the prices the resolvers gave
$order->adjustmentsTotal();  // promotions, taxes, shipping, fees, tips that are not neutral
$order->total();

$modifier->place($order, $clock->now());   // recomputed once more, then frozen
$orders->add($order);                       // OrderRepository; the application commits its unit of work
```

## `OrderModifier`

| Method | Behaviour |
|---|---|
| `add(Order, SellableReference, int $quantity, PricingContext, ?LineConfiguration): OrderLine` | Resolves the sellable and its options, checks the configuration, prices the line for its whole new quantity, adds it, recomputes; returns the line |
| `changeQuantity(Order, SellableReference, int $quantity, PricingContext)` | Prices the line again for the new quantity, recomputes |
| `remove(Order, SellableReference)` | Removes the line and its adjustments, recomputes |
| `changeTaxZone(Order, ?string $zone)` | Sets the zone the tax rates are read for, recomputes |
| `changeBillingAddress(Order, ?BillingAddress)` | Bills the order to another address, which withdraws its tax exemption, recomputes |
| `exemptFromTax(Order, ?TaxExemption)` | Gives the cart the exemption verified on the buyer's proof, or takes it away, recomputes ([taxes.md](taxes.md#exemptions-verified-on-a-proof)) |
| `changeAudience(Order, ?string $channel, ?string $customerGroup, PricingContext)` | Sets who the order is sold through and to, prices every line again for them, recomputes |
| `chooseDeliveryMethod(Order, ?string $method)` | Records the delivery method the buyer chose, recomputes; `MethodNotOffered` for a method the order's channel does not offer ([channels.md](channels.md#payment-and-delivery-methods)) |
| `enterCode(Order, string $code)`, `removeCode(Order, string $code)` | Records or drops a promotion code the buyer entered, recomputes |
| `review(Order, DateTimeImmutable $at): list<CartIssue>` | Checks each line, for the order's channel and customer group, and the payment and delivery methods against what is sold now, keeps the issues found on the cart, recomputes; returns the issues left |
| `place(Order, DateTimeImmutable $at)` | Reviews the cart one last time, then places it; `OrderLocked` while an issue is left |
| `recalculate(Order)` | Runs every processor again, after a change the modifier did not make |

- **Prices come from the resolvers, never from the caller.** A request names what to buy and how many; the
  server decides what it costs.
- **The order's channel must sell it**: every `SellableAvailability` is asked, on adding a line and on
  `changeAudience()`; a sellable no order of the channel may hold throws `NotSoldThere` before anything
  changes, and one its direct link alone reaches is sold as anything listed ([channels.md](channels.md)).
- **The first sellable resolver that supports the reference's type answers**; if it knows nothing by that
  identifier, `UnknownSellable` is thrown, and no other resolver is asked.
- **The unit price** is the first one a `UnitPriceResolver` gives, in the order of their tags, asked with the line's
  whole quantity and the order's channel and customer group — unless the caller's `PricingContext` names its own —;
  otherwise the sellable's base price.
- **The options come from the first `SellableOptions` of the reference's type**, through `LineOptions`, and check the
  configuration: `InvalidConfiguration` before anything changes ([options.md](options.md)).
- **Resolvers, prices and selections are asked with the reference `unconfigured()`**: what is sold, without the
  configuration of a line.
- **Every processor runs after each change**, in the order of their tags.

## `Order`

| Member | Behaviour |
|---|---|
| `static open(string $number, Currency $currency): self` | Number: 1 to 64 visible ASCII characters |
| `add(Sellable, int $quantity, Money $unitPrice, ?LineConfiguration): OrderLine` | Adds a line, or adds to the line that sells the same thing with the same option values, at the new unit price; the sellable's options check the configuration |
| `changeQuantity(SellableReference, int $quantity, Money $unitPrice)` | `LineNotInOrder` when the order has no such line |
| `remove(SellableReference)` | Removes the line and the adjustments on it |
| `recordDraws(SellableReference, string $option, list<string> $draws)` | A placed order only: the draws of an option left to draw, one per unit |
| `line(SellableReference): ?OrderLine`, `lines(): list<OrderLine>`, `isEmpty()` | The lines, in the order they were first added |
| `taxZone(): ?string`, `changeTaxZone(?string)` | The zone the tax rates are read for; `null` until known |
| `channel(): ?string`, `changeChannel(?string)` | The channel that sells — a site, a point of sale —; 1 to 64 visible ASCII characters |
| `customerGroup(): ?string`, `changeCustomerGroup(?string)` | The buyer's customer group; 1 to 64 visible ASCII characters |
| `deliveryMethod(): ?string`, `chooseDeliveryMethod(?string)` | The delivery method chosen, as the logistics module names it; choosing one resolves the issue of a method withdrawn |
| `paymentMethod(): ?string`, `choosePaymentMethod(?string)` | The payment method chosen, as a gateway or `offline_payments` names it; choosing one resolves the issue of a method withdrawn |
| `issues(): list<CartIssue>`, `raise(CartIssue)`, `resolve(CartIssueKind, ?SellableReference)`, `acknowledgePriceChanges()` | The issues kept on a cart — see [Cart issues](#cart-issues) |
| `codes(): list<string>`, `enterCode(string)`, `removeCode(string)` | The promotion codes entered, each once; whether one is worth anything is the promotions' decision |
| `replaceAdjustments(AdjustmentType, list<Adjustment>)` | Replaces every adjustment of that type; refused, without change, when one is of another type, in another currency or on a line the order lacks |
| `adjustments(?AdjustmentType)`, `lineAdjustments(SellableReference, ?AdjustmentType)` | The adjustments, all or of one type, on the order or on one line |
| `adjustmentsByLine(?AdjustmentType)` | The adjustments on lines, all or of one type, keyed by the line's reference value, read in one pass: what a processor visiting every line uses instead of one `lineAdjustments()` per line |
| `itemsTotal()`, `adjustmentsTotal(?AdjustmentType)`, `total()` | Computed each time; neutral adjustments are left out of the sums |
| `taxIncluded()`, `changeTaxIncluded(bool)` | Whether the prices include the taxes; a cart only |
| `billingAddress(): ?BillingAddress`, `changeBillingAddress(?BillingAddress)` | Who the order is billed to; another address, or none, withdraws the exemption; a cart only |
| `taxExemption(): ?TaxExemption`, `exemptFromTax(?TaxExemption)` | The exemption verified on the buyer's proof; `OrderLocked` without a billing address; a cart only |
| `taxRatesDue(list<TaxRate>, DateTimeImmutable $at): list<TaxRate>` | The rates still due at that instant: all of them, less those the exemption lifts while it holds |
| `includedTax()` | The neutral tax adjustments: the taxes the prices include |
| `state()`, `placedAt()`, `cancelledAt()` | Where the order stands, and when it moved |
| `quote()` | A cart with at least one line and no issue left becomes quoted: frozen until it is placed or reopened |
| `place(DateTimeImmutable $at)` | A cart with at least one line and no issue left, or a quote, becomes placed |
| `reopen()` | A quote or a placed order becomes a cart again, to be changed; a placed order forgets its moment |
| `cancel(DateTimeImmutable $at)` | A cart, a quote or a placed order becomes cancelled |
| `version(): int` | The stored version, which each write moves on |

- **One currency per order.** A price or an adjustment in another currency throws `CurrencyMismatch`.
- **A line holds at least one unit, at a unit price of zero or more.** A discount is an adjustment, never a
  negative price.
- **A neutral adjustment is shown but not added**: a tax already included in the price, for instance.
- **An adjustment may keep its origin**, what gave it as its processor names it (`promotion:black-friday`): never
  shown, it lets a module read after placement what the order got, rather than compute it again from rules that
  may have changed since.

## States

| From | To | By |
|---|---|---|
| `Cart` | `Quoted` | `quote()`, when the cart has a line |
| `Cart` | `Placed` | `place()`, when the cart has a line |
| `Cart` | `Cancelled` | `cancel()` |
| `Quoted` | `Placed` | `place()`: the quote accepted, at its prices |
| `Quoted` | `Cart` | `reopen()`: the quote declined |
| `Quoted` | `Cancelled` | `cancel()` |
| `Placed` | `Cart` | `reopen()`: the order amended; whether it still may — no receipt, nothing shipped — is the application's |
| `Placed` | `Cancelled` | `cancel()`; refunding what was paid is the payment's affair |

- **Only a cart changes**, but for the draws a placed order records after payment
  ([options.md](options.md#draws-after-payment)). Adding, changing or removing a line, changing the tax zone, the
  channel, the customer group, the delivery method or the codes, or replacing adjustments on a quoted, placed or
  cancelled order throws `OrderLocked`, and so does a move the table does not list.
- **What the buyer agrees to is what the resolvers and the processors give when the order is placed**:
  `OrderModifier::place()` reviews the cart before placing it, and refuses it while an issue is left.
- **The `phil_commerce_order` workflow describes these moves**, journals them, and lets someone allowed to force a
  move outside them; `Order::expire()` cancels a placed order nobody paid in time ([lifecycle.md](lifecycle.md),
  [expiry.md](expiry.md)).

## Cart issues

A cart changes under the buyer's feet: a price book starts, a product sells out, the store stops taking a payment
method, a channel stops offering a delivery method. Rather than a silent change or a refusal at the last step, the
review keeps each problem on the cart, with what the buyer needs to see, and the cart is neither quoted nor placed until
it is resolved.

```php
$issues = $modifier->review($cart, $clock->now());
$entityManager->flush(); // the issues are stored with the cart, shown on every page until resolved

foreach ($issues as $issue) {
    // $issue->kind, ->line, ->seenPrice, ->newPrice, ->paymentMethod, ->deliveryMethod
}

$cart->acknowledgePriceChanges(); // the buyer saw the new prices
$modifier->place($cart, $clock->now());
```

| Kind | Found when | Kept until |
|---|---|---|
| `PriceChanged` | The line's unit price, asked again for its whole quantity, differs from the one it holds: the line takes the new price | The buyer acknowledges it, `acknowledgePriceChanges()`, or the price comes back to the one the buyer saw |
| `Unavailable` | No resolver sells the line's type, the resolver no longer knows its identifier — withdrawn —, the order's channel no longer lets an order hold it — outside the selection —, or a `SellableStock` no longer covers the units of every line that sells it — sold out | The line is removed, or sold again at the next review |
| `PaymentMethodWithdrawn` | The method chosen is neither a registered gateway's nor one of `offline_payments`, or the order's channel does not accept it | Another method is chosen, or the method is accepted again at the next review |
| `DeliveryMethodWithdrawn` | The order's channel no longer offers the delivery method chosen | Another method is chosen, or the channel offers it again at the next review |
| `QuantityAboveLimit` | The lines that sell it hold more units than its `maxQuantity` | The buyer lowers the quantity, or the limit covers it at the next review |

- **A sellable may limit its units**: `->withMaxQuantity(1)`, given by its resolver, for what an order holds once, such as
  a place in a course. `add()` and `changeQuantity()` count every line that sells it, whatever its options, and throw
  `QuantityRefused`, which carries the reference and the limit; only the review of a cart filled before the limit finds
  the issue.
- **The price the buyer saw stays**: a price that changes twice keeps the first one as `seenPrice`, so the buyer
  compares the new price with what they last agreed to, never with a price they never saw.
- **`place()` reviews first**: the issues it finds are kept on the cart, and `OrderLocked` names them; the
  application commits the cart, so that they stay, and shows them.
- **A line of a type no resolver sells is no longer sold**: a line added with `Order::add()` directly, outside the
  modifier, is placed only once a resolver sells its type — the application registers one for what it prices itself.
- **The stock is asked once per sellable**, with the units of all its lines, through the services tagged
  `phil_commerce.sellable_stock` ([extension-points.md](extension-points.md#sellablestock)): with the logistics
  module, a product its open locations no longer hold, unless it allows backorders.
- **Without `PaymentMethods`**, as when `OrderModifier` is built by hand without it, the method chosen is not
  reviewed. The bundle registers it with the gateways tagged `phil_commerce.payment_gateway` and
  `phil_commerce.offline_payments`.
- **Without `ChannelMethods`** — no DoctrineBundle, or a modifier built by hand without it —, every channel allows the
  store's methods.

## Beside the lines

| Member | Holds | See |
|---|---|---|
| `customer()`, `assignCustomer()` | The buyer's stable identifier, never an email address; `null` for a guest | [payments.md](payments.md#an-order-paid-in-full) |
| `giftOptions()`, `offerAsGift()` | Wrapping, recycled wrap, message, hidden prices | [gifts.md](gifts.md) |
| `wishList()`, `buyFromWishList()` | The wish list the order buys from | [gifts.md](gifts.md#wish-lists) |
| `manualDiscounts()`, `grantManualDiscount()`, `withdrawManualDiscount()` | The discounts granted by hand | [discounts.md](discounts.md) |
| `status()`, `changeStatus()` | The application's status, attached to a state | [lifecycle.md](lifecycle.md#statuses) |
| `revision()`, `recordRevision()` | 1 when placed, one more per confirmed change | [order-changes.md](order-changes.md) |
| `expiredAt()`, `expire()` | When the order expired unpaid | [expiry.md](expiry.md) |

## Quotes

`Quotes` offers a cart to a customer until a date: `issue()` recomputes it one last time and freezes it; `accept()`
places it **at the prices quoted**, without recomputing anything, and is refused once the quote has expired;
`decline()` makes it a cart again. Each quote is a `Quote` — the order's number, the customer, when it was issued,
until when it is valid, `Pending`, `Accepted` or `Declined` — in the table `phil_commerce_quote`.

```php
$quotes->issue($order, 'customer-42', $clock->now(), $clock->now()->modify('+30 days'));
$quotes->accept($order, $clock->now());
```

## Amending a placed order

`OrderAmendments::reopen()` makes a placed order a cart again, unless its receipt is issued — a credit note and a
new order replace it then. The cart is changed with the `OrderModifier` and placed anew; its payments stay. What it
then lacks is `payable()`; what was paid beyond its new total is `overpaid()`, for the application to refund.
Releasing and reserving its stock again is the logistics module's. A change prepared, confirmed and versioned, with
its difference due, goes through `OrderChanges` ([order-changes.md](order-changes.md)).

## A frozen order

A module or the application may hold an order as it is — one paid in instalments, until its last payment — by answering
the [`FrozenOrders`](extension-points.md#frozenorders) port. Only a cart changes, so the core refuses to make a frozen
order a cart again, and neither its lines nor its total change:

| Call | On a frozen order |
|---|---|
| `OrderAmendments::reopen()`, `OrderLifecycle::reopen()`, `Quotes::decline()` | `OrderLocked` |
| `OrderChanges::prepare()` and `confirm()`, even for a change prepared before | `OrderChangeRefused` |
| `OrderLifecycle::force()` to `cart` or `quoted` | `OrderLocked`, whoever `TransitionForcing` allows |
| The `reopen` transition asked of the workflow itself, as `workflow_can()` does | Blocked by a guard |

Everything else stays open: paying the order, setting its status, recording its draws, and cancelling it, by which the
store gives the sale up. `OrderFreeze::isFrozen()` tells a page whether to offer a change. `Order::reopen()`, called
directly, asks nobody, neither for a freeze nor for a receipt: an application goes through the services above.

## Storage

With DoctrineBundle registered, the bundle maps `Order` to the table `phil_commerce_order` and aliases
`OrderRepository` to `DoctrineOrderRepository`. **An order is one row**: its lines and adjustments are values of
the order, stored in two JSON columns of their own types, `phil_commerce_order_lines` and
`phil_commerce_adjustments`, never as entities of their own.

| Column | Type | Holds |
|---|---|---|
| `number` | `VARCHAR(64)`, primary key | The order number |
| `currency` | `CHAR(3)` | The ISO 4217 code of the order's currency |
| `lines` | JSON (`phil_commerce_order_lines`) | Each line: reference, description, quantity, unit price in minor units, currency, tax category, and a configured line's versioned configuration ([options.md](options.md#storage)) |
| `adjustments` | JSON (`phil_commerce_adjustments`) | Each adjustment: type, label, amount in minor units, currency, line with a configured line's fingerprint, neutral, origin (a row without it has none) |
| `tax_zone` | `VARCHAR(64)`, nullable | The zone the tax rates are read for |
| `tax_included` | `BOOLEAN`, default false | Whether the unit prices include the taxes |
| `billing_address` | JSON, nullable | Who the order is billed to: name and lines |
| `tax_exemption` | JSON, nullable | The exemption verified on a proof: number, codes, when verified, the period it holds, instants to the microsecond with their offset |
| `channel`, `customer_group` | `VARCHAR(64)`, nullable | Who the order is sold through and to |
| `delivery_method` | `VARCHAR(64)`, nullable | The delivery method chosen |
| `payment_method` | `VARCHAR(64)`, nullable | The payment method chosen |
| `issues` | JSON | The issues kept on a cart: kind, line, price seen and new price in minor units, payment method, delivery method (absent from an issue kept before 0.5.7-alpha) |
| `codes` | JSON | The promotion codes entered |
| `state` | `VARCHAR(16)`, indexed with `placed_at` | `cart`, `quoted`, `placed` or `cancelled` |
| `placed_at`, `cancelled_at` | `DATETIME`, nullable | When the order moved |
| `customer` | `VARCHAR(255)`, nullable, indexed with `placed_at` | The buyer's stable identifier; the index serves a customer's orders, the latest first |
| `gift` | JSON, nullable | The gift options |
| `wish_list` | `CHAR(36)`, nullable | The wish list the order buys from |
| `manual_discounts` | JSON | The discounts granted by hand |
| `status` | `VARCHAR(64)`, nullable | The application's status |
| `revision` | `INTEGER`, default 1 | One more per confirmed change |
| `expired_at` | `DATETIME`, nullable | When the order expired unpaid |
| `payments_started` | `INTEGER`, default 0 | How many payments were started; each start moves the version on ([payments.md](payments.md#paying-an-order)) |
| `version` | `INTEGER` | Moved on by each write; a write over a stale copy fails with Doctrine's `OptimisticLockException` |

- **The application creates the table with its migrations**: `doctrine:migrations:diff` sees the mapping like
  its own entities'. A table created before 0.5.5-alpha gains `payment_method`, null for the existing rows, and
  `issues`, which the migration fills with `[]`. A table created before 0.5.6-alpha gains `billing_address` and
  `tax_exemption`, both nullable, null for the existing rows.
- **`add()` only schedules**: the application commits its unit of work, and a change to an order it found is
  written with that same commit.
- **A stored value no code could have written** — a line with no quantity, an unknown currency — is refused on
  reading as a DBAL conversion error rather than read into an order.

## Value objects

| Type | Rules |
|---|---|
| `SellableReference::of(string $type, string $id, ?string $configuration)` | Type: up to 32 lowercase letters, digits or `_`, starting with a letter; identifier: 1 to 128 visible ASCII characters; configuration: a fingerprint of 16 lowercase hexadecimal digits, or none; `value()` is `type:id`, or `type.fingerprint:id`, read back by `fromValue()` |
| `Sellable::of(SellableReference, string $description, Money $unitPrice, string $taxCategory, ?OptionSet $options)` | A reference without a configuration, a description, a unit price of zero or more, a tax category; no options by default, `withOptions()` |
| `PricingContext::of(int $quantity, DateTimeImmutable $at, ?string $customerGroup, ?string $channel)` | At least one unit; a group or channel, when given, has a name |
| `Adjustment::of(AdjustmentType, string $label, Money $amount, ?SellableReference $line, bool $neutral, ?string $origin)` | A label the receipt shows; a signed amount; an origin of 1 to 255 visible ASCII characters, or none |
| `BillingAddress::of(string $name, list<string> $lines)` | A name and at most 8 lines, each 1 to 255 characters on one line, never blank |

Every refusal throws `InvalidValue` from `phil/ddd-bundle`. `LineNotInOrder` and `UnknownSellable` implement its
`DomainError`.

## Elsewhere

Payments are in [payments.md](payments.md), receipts and credit notes in [receipts.md](receipts.md).
