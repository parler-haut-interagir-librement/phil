# Subscriber alerts

## Subscribing

A subscription is made only by a customer's explicit request — a form they fill in with their address —, never from
an account, an order or a newsletter list.

```php
use Phil\EmailAddress\EmailAddress;
use Phil\InventoryAlerts\Subscription\Price;

$email = EmailAddress::parse($form['email']);

$subscriptions->subscribeBackInStock('MUG-BLUE', $email, $now, locale: $request->getLocale());
$subscriptions->subscribePriceDrop('MUG-BLUE', $email, new Price(1_999, 'CAD'), $now, 'fr-CA'); // at 19.99 CAD or less
```

An address has at most one active subscription per SKU and kind. Subscribing again returns the back-in-stock
subscription it has; a price-drop subscription keeps its place and takes the new threshold. Either keeps its place and
takes the locale of the new request when one is given.

The locale is the language the customer subscribed in — a language tag such as `fr` or `fr-CA`, as the application
names its locales, at most 35 characters —, and the alert is written in it. A subscription made without one, or before
0.1.3, has none: the notifier writes it in the shop's default language. A `Price` is in the minor
units of an ISO 4217 currency, and a price is at or below a threshold only in the same currency.

## Waves

When units are received, the application calls `SubscriberAlerts::restocked()` with the units available. The wave
holds the first active subscribers in the order they subscribed, as many as the `WavePolicy` gives for those units:

```text
wave = min(maximum, max(minimum, units × subscribers per unit))
```

With the default policy — 2 subscribers per unit, 10 at least, 500 at most —, 3 units tell 10 people and 1,000 units
tell 500. The application calls again later, once the first buyers have had their chance, while units remain and the
last wave was `full`; those already told are not told twice. No unit available tells nobody.

When a price changes, `SubscriberAlerts::priceChanged()` tells the subscribers whose threshold the new price is at or
below, up to the maximum of a wave; the application calls again at once while the wave was `full`.

```php
$wave = $alerts->restocked('MUG-BLUE', available: 3, at: $now);

if (null !== $wave && $wave->full) {
    // Schedule the next wave in an hour if units remain.
}
```

## Only a SKU on sale

Given the catalogue's `SellableSkus` as its fourth argument, `SubscriberAlerts` tells nobody about a SKU that is not on
sale — hidden, withdrawn or not orderable —: `restocked()` and `priceChanged()` return null without reading the store,
and the subscriptions stay active. The application calls again once the SKU is offered, as it does after receiving
units. Without `SellableSkus`, every SKU is taken as on sale.

```php
$alerts = new SubscriberAlerts($store, $notifier, new WavePolicy(), $sellableSkus);
```

The library checks again what the store returns — active, same SKU and kind, threshold reached — and sorts it again
by subscription date then identifier.

## After the alert

`SubscriberNotifier` sends the wave; then its subscriptions are marked notified, and are no longer active. If the
notifier throws, nothing is marked and the wave is sent again on the next call. A subscription serves one alert: once
it is delivered, `Subscriptions::purgeNotified($before)` deletes it, address included.

## Two calls at once

Two workers that receive the same units, or a job run twice, never tell anyone twice: the subscriptions of a wave are
**reserved** in the store before it is sent, and each call sends only what it reserved. The other call returns null, or
a smaller wave. While a wave is being sent, a call may so return null although others wait behind it: call again later,
as for a full wave.

A reservation lasts 10 minutes, the fifth argument of `SubscriberAlerts` in seconds. Make it longer than the notifier
takes to send its largest wave; a notifier that throws lifts it at once.

```php
$alerts = new SubscriberAlerts($store, $notifier, new WavePolicy(), $sellableSkus, reservationSeconds: 1_800);
```

A process killed while it sends leaves its wave reserved: once the reservation is over, the next call sends the wave
again, in full. A notifier that must not repeat the alerts already gone keeps the subscription identifiers it sent: a
subscription serves one alert, so its identifier is the key.

A wave carries the kind, the SKU, the subscriptions and, for a price drop, the new price — never the units left. An
alert says the SKU is back or cheaper; it never presses with a scarcity.

## One-click unsubscription

Every alert carries an unsubscription link with the token of its subscription:

```php
$token = $subscriptions->unsubscribeToken($subscription);
// https://shop.example/alerts/unsubscribe/{token}, also in the List-Unsubscribe header of the message.

$subscriptions->unsubscribe($token); // deletes the subscription; true for a token this application issued
```

The token is the subscription identifier signed by a keyed SHA-256 hash with the signing key given to `UnsubscribeTokens`:
nothing more is stored, and a token cannot be made for another subscription. A link followed twice finds nothing to
delete and still answers true. The page that follows a `GET` link shows a button that posts the token, so that a mail
scanner opening links does not unsubscribe anyone; RFC 8058 one-click posts go to the same action.
