# Channels

A channel sells: a site of the application with its own domains — a shop and the second shop it runs under another
name —, or a point of sale. Each channel has its currency, its locale, its theme and the tax zone its orders start
in; the modules give it its own selection of products, prices and promotions.

```php
use Phil\CommerceBundle\Application\Channels;
use Phil\CommerceBundle\Domain\Model\Channel;

$second = Channel::create('second-shop', 'La deuxième boutique', Currency::of('CAD'), 'fr_CA', theme: 'second', taxZone: 'QC');
$second->answerOn('second-shop.example.ca');
$channelRepository->add($second);

// For each request
$channel = $channels->forHost($request->getHost());     // Channels, from the container
$order = $channels->newOrder($channel, $orderNumber);   // in its currency, through it, in its tax zone
```

| Member of `Channel` | Rule |
|---|---|
| `code` | Up to 64 lowercase letters, digits, `_`, `.` or `-`: what an order, a price book or a promotion names |
| `name()`, `rename()` | Not blank |
| `currency` | The currency of its orders |
| `locale()`, `theme()`, `present()` | `fr`, `fr_CA` or `sr_Latn_RS`; a theme as the application names it, or none |
| `taxZone()`, `startOrdersIn()` | The tax zone its orders start in — a store's own —, or none until the buyer's is known |
| `hostnames()`, `answerOn()`, `stopAnsweringOn()`, `answersOn()` | Its domains, lowercase; a point of sale has none |
| `close()`, `reopen()` | A closed channel answers no request and opens no order; its orders stay |
| `paymentMethods()`, `acceptPaymentsBy()`, `acceptsPaymentBy()` | The payment methods it accepts among the store's; `null`, the default, for every one ([below](#payment-and-delivery-methods)) |
| `deliveryMethods()`, `deliverBy()`, `deliversBy()` | The delivery methods it offers among the store's; `null`, the default, for every one |
| `documentIssuer()`, `issueDocumentsAs()` | Who its receipts are issued by; `null`, the default, for the store's issuer ([below](#documents)) |

| Method of `Channels` | Effect |
|---|---|
| `forHost(host)` | The open channel answering on the host, its port ignored; `UnknownChannel` otherwise |
| `open(code)` | The open channel of that code; `UnknownChannel` otherwise |
| `newOrder(channel, number)` | A cart in the channel's currency, sold through it, starting in its tax zone |

## A channel's selection

A channel offers a sellable through an `Offer`: how far it shows it, a `Visibility` at one of three levels, then
whether an order may hold it and whether its price is shown.

| `Visibility` | In the channel's lists and search | Its page |
|---|---|---|
| `Listed` | Yes | Shown |
| `Unlisted` | No | Shown to whoever has its direct link: a convention edition, hidden tickets, a presale |
| `Hidden` | No | Not shown |

| Offer | What a page shows |
|---|---|
| `Offer::full()` | Listed, its price and the button that buys it |
| `Offer::of(Visibility::Unlisted)` | Its page by direct link, its price and the button that buys it |
| `Offer::of(Visibility::Listed, orderable: false)` | Its page and its price, without the button: sold out for good, sold elsewhere |
| `Offer::of(Visibility::Listed, orderable: false, priceShown: false)` | Its page alone: an announcement |
| `Offer::hidden()` | Nothing |

An orderable offer always shows its price, and `Offer::of()` refuses one that does not; a hidden offer is neither
orderable nor priced.

Every `SellableAvailability` — tagged `phil_commerce.sellable_availability` — answers for what it knows, and the
strictest answer wins: the stricter visibility, orderable and priced only when every answer says so; hidden by one is
hidden. `SellableOffers::of($reference, $channel)` gives that answer to the pages. `OrderModifier` asks the same
selections when a line is added and when `changeAudience()` moves the order to another channel, and refuses with
`NotSoldThere` anything no order may hold, before anything changes; what only its direct link reaches is sold as
anything listed. The catalogue implements the port for its products; a sellable no implementation restricts is offered
in full everywhere.

## Payment and delivery methods

A channel narrows the store's methods: a convention stand takes cash and the card terminal, and ships nothing.

```php
$booth->acceptPaymentsBy(['cash', 'terminal']);
$booth->deliverBy(['pickup']);   // [] for none; null gives every method of the store back
```

A method is named as its gateway, `phil_commerce.offline_payments` or the logistics module names it: 1 to 64 visible
ASCII characters, each kept once in the order given. A channel never adds a method the store lacks: a payment method
is accepted only when the store accepts it too.

`ChannelMethods` answers for an order's channel — `acceptsPayment(channel, method)`, `offersDelivery(channel,
method)` —; an order without a channel, or of a channel no longer stored, is held to the store's methods alone. With
DoctrineBundle, the container hands it to the services that heed it:

| Service | What the channel's methods change |
|---|---|
| `OrderModifier::chooseDeliveryMethod()` | Refuses a method the channel does not offer with `MethodNotOffered`, before anything changes |
| `OrderModifier::review()` | Keeps a `PaymentMethodWithdrawn` issue on a payment method the channel no longer accepts, and a `DeliveryMethodWithdrawn` issue on a delivery method it no longer offers ([orders.md](orders.md#cart-issues)) |
| `Payments::start()`, `prepareOffSessionCharge()`, `declareOffline()` | Refuse a method the channel does not accept with `PaymentRefused`, before a payment is created |

The logistics module still lists the delivery methods serving the order's zone and currency; a page offers the buyer
those `Channel::deliversBy()` keeps.

## Documents

A channel may issue its receipts under its own name, address, contact lines, registration numbers and logo, in place
of the store's `phil_commerce.receipts.issuer` ([receipts.md](receipts.md#a-channels-own-issuer)):

```php
use Phil\CommerceBundle\Domain\ValueObject\Issuer;

$booth->issueDocumentsAs(Issuer::of('Le Kiosque', ['Stand 12, Centre des congrès'], ['GST' => '123456789 RT0001'], ['418 555-0199', 'kiosque.example.ca'], 'kiosque'));
$booth->issueDocumentsAs(null); // the store's issuer again
```

Its receipts copy that issuer when issued; a change afterwards reaches only the receipts that follow.

## Storage

With DoctrineBundle, a channel is one row of `phil_commerce_channel`: `code` (primary key), `name`, `currency`,
`locale`, `theme`, `tax_zone`, `hostnames` (JSON), `active`, `unpaid_expiry_hours`, `expired_retention_days`, and
three nullable JSON columns: `payment_methods`, `delivery_methods` and `document_issuer`. A table created before
0.5.7-alpha gains the last three, null for the existing rows — every method, the store's issuer —;
`doctrine:migrations:diff` writes the migration.
