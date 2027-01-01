# Returns

## The way of a return

```text
requested → authorized → received → resolved
requested, authorized → awaiting information → requested
requested, awaiting information, authorized → rejected, cancelled
authorized → expired
```

```php
$return = $returns->request($order, [
    ['line' => 'product:TEA-1', 'quantity' => 2, 'reason' => ReturnReason::Defective],
    ['line' => 'product:MUG', 'quantity' => 1, 'reason' => ReturnReason::ChangedMind],
], $clock->now());

$returns->authorize($return->id, $clock->now());          // or reject($id, 'Opened and used', $at), cancel($id, $at),
                                                          // askForInformation($id, 'A photo, please', $at)
$returns->receive($return->id, [
    'product:TEA-1' => ItemCondition::Resellable,
    'product:MUG' => ItemCondition::Damaged,
], $clock->now());
$settlement = $returns->refund($return->id, $clock->now());   // or credit($id, $customer, $at), exchange($id, $newOrder, $at)
```

A line is named as the order names it, `type:id`. A request is refused for an order that is not placed, past
`window_days`, for a line the order lacks, for a part of one of its sets, or for more units than are left once the
other returns of the order — rejected, cancelled and expired ones aside — are counted.

**Two requests of one order made at once never hold the same units.** Each takes the lock of the order's returns
before it reads them, through `ReturnRepository::lockOrder()`: with Doctrine, the order's row of
`phil_commerce_return_order_lock`, under a version. The second request's flush is refused — Doctrine's
`OptimisticLockException`, or `UniqueConstraintViolationException` when both were the order's first —, and the caller
retries that unit of work in a new entity manager: the request then counts the first one's return, and is refused
beyond what is left.

At the counter, the same steps follow one another at once.

| Step | What it does |
|---|---|
| `request($order, $lines, $at, $requester)` | Values the lines and holds their units; a requester — the customer's stable identifier — is held to the rate limiter when `rate_limiter` names one |
| `askForInformation($id, $note, $at)` | From requested or authorized: the note says what the shop needs, in 1 to 255 characters; `provideInformation($id, $at)` makes it requested again |
| `authorize()`, `reject()`, `cancel()` | A rejection says why; a return waiting for information may be rejected or cancelled |
| `expire($now)` | Expires the returns authorized more than `expiry_days` ago whose goods never came, and frees their units; a scheduled task calls it; nothing when `expiry_days` is `null` |
| `label($id, $at, $replace)` | Asks the `ReturnLabels` adapter for a carrier's label for an authorized return, and keeps its carrier, tracking number and file |
| `receive()`, then `refund()`, `credit()` or `exchange()` | See below |
| `anonymize($id)` | Erases the note — a rejection, a question —, keeping what the accounts need |

### The window

`window_days` counts from the order's placement, or, with `window_from: shipped`, from its last shipment, which
`phil/commerce-logistics-bundle` knows; an order nothing of which shipped yet counts from its placement. The last
moment of the window is included.

## What a return is worth

Each unit is worth its share of what its order line came to: the line's subtotal, its promotions and its taxes — neutral
adjustments, already in the price, aside —, divided among its units to the nearest minor unit. A line returned in
several returns is shared so that the parts add up to the line: its units are numbered, each has its share, and a return
takes the first numbers no other return holds — a line of 2.00 for 3 units, returned one unit at a time, gives 0.67,
0.66 and 0.67. A return cancelled or rejected leaves its numbers to the next, with their cents. Tips and anything else
on no line are not given back; the delivery follows [its own rule](#the-delivery).

The restocking fee, `restocking_fee` parts per million, is kept on the lines whose reason is not the shop's fault —
`ChangedMind`, `Other`; never on `Defective`, `Damaged`, `WrongItem` or `NotAsDescribed`. A unit received `Missing`
is worth nothing. The fee is rounded to the nearest minor unit on each line of each return: 3 units worth 10.05 at 10 %
give back 9.04 in one return, and 9.03 in three.

### Sets

A set — a box assembled once and sold as one product, a composite product of `phil/commerce-catalog-bundle` — is one
line of the order: its units come back whole. A request naming one of its parts is refused:

```text
In the order A-1, product:DICE came in the set product:BOX: the set comes back whole, never a part of it.
```

The `SetParts` port tells which lines are sets; `CatalogSetParts` reads the catalogue when it is registered.

### Specials

A special — a price for products bought together, a bundle price of `phil/commerce-promotions-bundle` — keeps a line
per product, each with its share of the discount. A product returned alone is given back at its value less the
special's discount, which disappears: the products kept are paid in full.

| Order | Return | Given back |
|---|---|---|
| A book at 30.00 and dice at 20.00, 40.00 together | The book | 30.00 − 10.00 = 20.00; the dice cost 20.00 |
| The same | Then the dice | 20.00; 40.00 in all, what was paid |
| Two pairs, 80.00 | One book | 30.00 − 10.00: one special broken, the other kept |

- **The line's value** is its share of what the order line came to with the special's discount put back, and the
  tax that discount saved.
- **The return is charged** the part of each special's discount, taxes included, that the units back so far break:
  the share of the most returned of its lines, halves up, less what earlier holding returns were charged. It is kept
  on the return, by the adjustment's origin, `specialCharges()`.
- **The charges never take the lines below zero**: a return is never worth less than nothing on account of them.

The `SpecialDiscounts` port tells which promotion adjustments are specials; `PromotionSpecials` reads the promotions
when they are registered. Without it, every discount stays on its line, as the share described above.

### The delivery

The delivery charge — the order's shipping adjustments on no line, their waivers included, a charge already in the
prices aside — comes back once per order, with the first holding return that `delivery_refund` lets give it back:

| `delivery_refund` | Given back with |
|---|---|
| `never` | No return |
| `shops_fault`, the default | A return whose every line is the shop's fault, or the one that brings back every unit of the order left |
| `whole_order` | Only the return that brings back every unit of the order left |

It adds to the return's value, `deliveryRefund()`; a rejected, cancelled or expired return lets the next one give it
back.

**Its taxes come back with it**, apart, `deliveryTaxes()`: the order's tax adjustments on no line whose origin is
`shipping`, which `ShippingTaxProcessor` of `phil/commerce-logistics-bundle` writes; a tax already in the prices is in
the charge. They come back as invoiced, whole: when a promotion reduced the delivery, they were computed on the reduced
charge. An application that taxes the delivery itself gives its adjustments that origin.

| Order | Given back for the delivery |
|---|---|
| A delivery of 10.00, taxed 0.50 and 1.00 | 10.00 and 1.50 |
| The same, reduced to 8.00 by a promotion, taxed 0.40 and 0.80 | 8.00 and 1.20 |

## Restocking

On reception, every `Restocking` service is asked to put back the units received `Resellable`. The module holds no
stock itself. It is given the reference of the order line, read back by `SellableReference::fromValue()`: the
fingerprint of a configured line stays on it, and what goes back on the shelf is its `unconfigured()` sellable.

With `phil/commerce-logistics-bundle`, `logistics_restocking` puts them back in its stock through
`LogisticsRestocking`:

```yaml
phil_commerce_returns:
    logistics_restocking:
        location: returns   # or ~ for where each SKU left from
```

- **A product line only.** The units of the line's product go back through `Stock::returnFromCustomer()`, under the
  return's order; another sellable, or a SKU the stock never reserved for the order — one it does not track —, puts
  nothing back.
- **Where they go**: the configured location — a returns area — or, without one, where the order's units of that SKU
  left from that have not all come back, the first such reservation first.
- **At the cost they left at.** With the logistics module's costing enabled, the units come back at their share of what
  the order's issues of the SKU cost, never at the day's cost, under either method — see the logistics module's
  documentation of costing.
- The stock refuses units beyond what left and did not come back yet; the refusal fails the reception, which records
  nothing.
- Enabling it without `PhilCommerceLogisticsBundle` registered fails the container build.

## Settling

| Resolution | What happens |
|---|---|
| `refund()` | The value goes back to the order's completed payments, the latest first, each up to what it can still refund — payments of method `exchange` aside; what none can take is the settlement's shortfall |
| `credit()` | The value becomes the customer's store credit, through `phil/commerce-stored-value-bundle` |
| `exchange()` | The value pays a placed order in the same currency, as a payment of the core of method `exchange`; what that order does not take is refunded |

`Settlement` tells the value, each refund and its payment, the shortfall, the credit, the exchange payment, and the
refunds that failed. The exchange that pays the new order in full announces it, as a processor's payment does: the core
dispatches `OrderPurchased` once. Refunds go through the core's `Payments::refund()`, each under the idempotency key
`<return id>:<payment id>`, the same on every try, so that a processor asked again refunds once: a processor's refund
is recorded when its notification comes.

- **A payment of method `exchange` is never refunded as money.** Its value came from an earlier return; refunding it
  would move nothing. Its part stays in the shortfall, which the application gives back as it decides — as store
  credit, say.
- **A processor that fails is passed over, not rolled back.** Refunds sent to other processors cannot be called
  back, so the failure goes to `Settlement::$failures` — the payment, the amount and the exception — and its part
  goes to the next payments, or to the shortfall. The return is resolved with the refunds that went out, and the
  application retries the failed part itself, with `Payments::refund()` and an idempotency key of its own.

The credit note of a return, part of a line included, is `ReturnCreditNotes::issue()` — see
[Credit notes and slips](credit-notes-and-slips.md).

## The shop's reasons

The module's reasons — defective, damaged, wrong item, not as described, changed mind, other — say whether the shop is
at fault, which decides the restocking fee and the delivery refund. A shop keeps a finer list of its own under them in
`shop_reasons.reasons`, by code: a scratched disc under `damaged`, a missing part under `defective`.

```yaml
phil_commerce_returns:
    shop_reasons:
        required_from_staff: true
        reasons: { scratched_disc: damaged, missing_parts: defective }
```

A line names one by `shop_reason`, and gets the module's reason under it; one naming both a `shop_reason` and another
`reason` is refused. `ShopReasons::all()` lists them in the shop's order, for a list to pick from, and
`ShopReason::labelKey()` gives the key of each label, `phil_commerce_returns.shop_reason.<code>`, which the application
translates; a slip prints that label, or the module's reason when the shop gave none.

```php
$returns->request($order, [['line' => 'product:CD', 'quantity' => 1, 'shop_reason' => 'scratched_disc']], $at, byStaff: true);
```

With `required_from_staff`, the default, a return asked with `byStaff: true` — at the counter, from the back office —
names one of the shop's reasons for each line, or is refused. An integration, or a customer from the shop's site, may
still give the module's reason alone.

## Returns without a receipt

A return names its order, so that what it gives back is what was paid. Without a receipt (LS-11), nothing tells what
was paid, nor that the goods were bought here: they are refused unless `receiptless.mode` takes them.

```yaml
phil_commerce_returns:
    receiptless:
        mode: credit_or_exchange   # refused, credit_or_exchange or refund
        price_days: 30             # each unit at its lowest price over these days
        period_days: 30            # a customer's returns without a receipt counted over these days
        max_returns: 1             # how many per period; ~ for no bound
        max_value: 10000           # what they come to per period, in minor units; ~ for no bound
```

```php
$return = $returns->requestWithoutReceipt($customer, Currency::of('CAD'), [
    ['line' => 'product:DICE', 'quantity' => 2, 'reason' => ReturnReason::ChangedMind],
], $at, byStaff: true);
```

- **Each unit is worth the lowest price it sold at** over `price_days`, which the application's `RecentPrices` tells:
  a unit bought on sale never comes back at its full price. A sellable that did not sell over the days, or not in that
  currency, is refused. The restocking fee applies as to any return.
- **Each customer is bounded** over `period_days`: `max_returns` returns, one by default, and `max_value` in the
  return's currency; a rejected, cancelled or expired return is not counted. The customer's returns without a receipt
  are locked before they are counted, as an order's are, so that two asked at once never both pass the bound.
- **No money leaves the till by default**: with `credit_or_exchange`, `refund()` is refused and the return is settled
  by `credit()` or `exchange()`; with `refund`, `refund()` finds no payment to take it back, and the whole value is the
  settlement's shortfall, which the till pays out. What an exchange does not take is the shortfall as well: with
  `credit_or_exchange`, give it back as store credit, with `StoreCredits::grant()`, never as money.

Such a return is kept under the order number `no-receipt:` and the customer's identifier, 1 to 53 visible characters:
`ReturnRepository::returnsOf('no-receipt:'.$customer)` lists them, and `ReturnRequest::isReceiptless()` tells them. It
has no credit note, which needs a receipt.

## Returns without an account

A guest — who bought without an account — has no account to open her order's returns: `GuestReturns`, registered with
`guest_returns`, opens them with the order number and the email address given at checkout, which the application
tells through its `GuestContacts`.

1. `open($number, $email, $at)` compares the address, trimmed and in lower case, with the one on file, and gives the
   token of a signed link that opens the order's returns for `link_minutes`, a day by default. The application sends
   the link to the address on file and shows only that a link was sent, if the order matches: whoever knows a number
   and an address does not hold the mailbox.
2. `order($token, $at)`, `returns($token, $at)` and `request($token, $lines, $at)` then read the order, list its returns
   — to take one back up from the receipt — and ask for one, as `Returns::request()` does, the window and the
   quantities left included.

An unknown order, an order bought with an account, an order with no address on file and an address that does not
match all get the same refusal, `ReturnRefused::guestNotFound()`, after the same work: the refusal does not tell a
wrong address from a wrong number. An order bought with an account goes through the account; its link is refused too.

With `guest_returns.rate_limiter`, each order number is held to the limiter before anything is read, so that guessing
addresses for one order stops there; a factory shared with `rate_limiter` counts the links and the requests of a guest
order in one budget, the requester of `Returns::request()` being `guest:` and the number.

The token is `<number>.<expiry>.<email>.<signature>`: the number in unpadded base64url, a Unix time, the digest of the
address, and an HMAC-SHA256 of the three under a key derived from `guest_returns.secret` with HKDF and the label
`phil_commerce_returns.guest_link`. The digest is the SHA-256 of the address, trimmed and in lower case, under a key of
its own — the label `phil_commerce_returns.guest_link.email` —, so that a link found in a log confirms no guessed
address.

**A link belongs to the address it was asked for.** Each use compares its digest with the address `GuestContacts` tells
then: once the order's address is corrected, or erased, the links sent before open nothing. `GuestContacts` is asked
only about a link signed here and not expired.

A link of another shape, of another secret, of another address or past its expiry gets
`ReturnRefused::guestLinkInvalid()`. Changing the secret closes every link given.

## Labels

`label()` asks the application's `ReturnLabels` adapter — a carrier's, which knows the shop's account and the
customer's address — for the label of an authorized return. The `ReturnLabel` it gives back — a carrier and a tracking
number in visible ASCII, and the adapter's own reference to the label's file — is kept on the return, `label()`, and
printed on its slip. Without an adapter, `label()` is refused.

Asked again, `label()` gives the same label; `replace: true` buys another, for a label lost or expired. Two requests at
the very same moment may still buy two: have the adapter send the return's identifier as its idempotency key — and, for
a replacement, that identifier with the tracking number of the label it replaces.

## Personal data

With phil/privacy-bundle 0.6.4 or later, `ReturnsPrivacy` takes part in a customer's requests as the module
`commerce.returns`; there is nothing to configure. The data subject is the `customer` of the orders, compared byte by
byte: `ann` is not `Ann`. A guest's order, which has no customer, is found by no request.

The export gives each return: its lines and their reasons, its state, its resolution, its value, its note and the
tracking of its label. The erasure clears the notes and the labels, and replaces the customer by one random pseudonym in
the returns without a receipt, their lock and their credit notes; the numbers and the amounts stay, for the accounts.

The returns of an order are found by the customer it names: an application that takes the customer off its orders does
so once the erasure of this module is reported done. The PDF of a label, kept by the application, is the application's
to delete.

## Events

With an event dispatcher, each step is told, carrying identifiers, states and amounts only; a listener — the stock,
a notification, the accounts — reads the rest from its store.

| Event | When |
|---|---|
| `ReturnStateChanged` | Each step: requested (from no state), authorized, sent back for information, requested again, rejected, cancelled, received, resolved, expired — the return, the order, the state before and after, the moment |
| `ReturnSettled` | After the resolution's `ReturnStateChanged`: the return, the order, the resolution, the value |
| `ReturnCreditNoteIssued` | A credit note issued: its number, the return, the order, its total |
