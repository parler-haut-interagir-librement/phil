# Online payments

`StripePaymentGateway` is the `CapturingGateway` of phil/commerce-bundle for Stripe. `Payments::start()` creates the
payment and hands it to the gateway; the gateway asks Stripe for the payment's amount and answers how the buyer goes
on.

## The methods

The method names of phil/commerce-bundle are Stripe's payment method types. The gateway answers for those of
`online.methods`, and asks Stripe for the payment's method only:

```yaml
phil_commerce_stripe:
    online:
        methods: ['card', 'link']
```

A payment of the method `link` then asks Stripe for a Link payment, and phil/commerce-bundle reads its notifications
at `/commerce/webhooks/link`. One method is usually enough: `card` takes the card wallets, Apple Pay and Google Pay,
too. With several, see [webhooks.md](webhooks.md#several-methods).

## A PaymentIntent

By default `start()` creates a PaymentIntent:

| Field sent | Value |
|---|---|
| `amount`, `currency` | The payment's amount, in the currency's smallest unit, and its currency in lowercase |
| `payment_method_types[]` | The payment's method |
| `metadata` | `phil_payment` (the payment's id), `phil_order` (the order number) and `phil_channel` (`online`) |
| `Idempotency-Key` header | `phil-payment-<payment id>`: a second start of the same payment gives the same PaymentIntent |

It answers a `PaymentStart` named by the PaymentIntent's id, with its client secret, which the page hands to Stripe's
Payment Element to confirm the payment. The page never sends an amount: what is charged is the payment's.

## Capturing later

With `online.manual_capture`, the PaymentIntent only authorizes: it is created with `capture_method=manual`, and the
payment becomes `Authorized` when Stripe's `payment_intent.amount_capturable_updated` notification says so. Once the
order is packed or shipped, `Payments::capture()` captures part or all of it:

```yaml
phil_commerce_stripe:
    online:
        manual_capture: true
```

```php
$payments->capture($payment, Money::of(4_250, Currency::of('CAD')));
```

| Request | Value |
|---|---|
| `POST /v1/payment_intents/<id>/capture` | The payment's PaymentIntent |
| `amount_to_capture` | The amount captured, at most the amount authorized |
| `Idempotency-Key` header | `phil-capture-<payment id>`: Stripe captures a PaymentIntent once, and a capture asked again after a timeout gives the same answer |

Stripe releases the rest of the authorization to the buyer. Its `payment_intent.succeeded` notification carries the
amount received, which the gateway reads as the amount captured: the payment completes for that amount, and the rest
is left to pay on the order. Stripe holds a card authorization for about seven days, after which it cancels it, and
`payment_intent.canceled` cancels the payment. A hosted Checkout page captures at once: `manual_capture` with
`checkout` fails when the container is built.

## Charging a saved card without the buyer

A campaign's balance, an instalment: the buyer saved a card once, and agreed to be charged later without being there.
`StripeSavedMethods`, registered with the online gateway, saves it in three steps:

```php
$customer = $savedMethods->customer($buyer->id);              // once per buyer: cus_…, to keep
[$setupIntent, $clientSecret] = $savedMethods->setUp($customer, 'card', $consent->id);
// The page confirms the SetupIntent with the Payment Element and $clientSecret, stating what will be charged.
$saved = $savedMethods->saved($setupIntent);                  // a SavedPaymentMethod once it succeeded, null before
```

`customer()` gives Stripe the application's own reference of the buyer in the metadata `phil_customer`, and nothing
else; it refuses an email or anything but 1 to 64 letters, digits, `_`, `.`, `:` or `-`. Then
`OffSessionCharges::charge($order->number, $saved, $key, $now)` of phil/commerce-bundle charges it:

| Request | Value |
|---|---|
| `POST /v1/payment_intents` | `customer`, `payment_method`, `off_session=true`, `confirm=true`, and `capture_method=manual` with `online.manual_capture` |
| `metadata` | `phil_payment`, `phil_order`, `phil_channel` and `phil_off_session=true` |
| `Idempotency-Key` header | `phil-payment-<payment id>`: Stripe charges that payment once |

**A card the bank declines, or one that asks the buyer to authenticate**, is answered by Stripe with a 402 and the
PaymentIntent it created: the payment is named by it, and its `payment_intent.payment_failed` fails the payment, which
frees its share of the order. The application then asks the buyer to come back and pay. A refusal without a
PaymentIntent — an unknown customer — takes nothing: the payment comes back failed at once.

**After any other failure, `StripeUnreachable` among them, call `charge()` again with the same key**, or `finish()`:
Stripe may have charged the card. The gateway first lists the customer's PaymentIntents (`GET
/v1/payment_intents?customer=…`), and takes the one whose metadata `phil_payment` is the payment; it charges, under the
same `Idempotency-Key`, only when there is none. Stripe forgets a key after 24 hours, never a PaymentIntent. The
`payment_intent.succeeded` of a charge whose answer was lost completes its payment too, by the same metadata.

A hosted Checkout reads the notifications of sessions, not of PaymentIntents: with `checkout`, the gateway does not
declare the charge, and `Payments` refuses it.

## What the gateway declares

`StripePaymentGateway` implements `DeclaresCapabilities` by its configuration:

| Configuration | Capabilities |
|---|---|
| Any | `Refund`, `PartialRefund` |
| `online.manual_capture` | `DelayedCapture`, `PartialCapture` |
| No `checkout` | `OffSessionCharge` |

## A Checkout Session

With `online.checkout.enabled`, `start()` creates a hosted Checkout Session in `payment` mode instead: one line of the
payment's amount, named by `product_name`, the same metadata on the session and on its PaymentIntent, the payment's id
as `client_reference_id`, and the pages to come back to. It answers a `PaymentStart` named by the session's id, with
the page to send the buyer to.

```yaml
phil_commerce_stripe:
    online:
        checkout:
            enabled: true
            success_url: 'https://shop.example/orders/{order}/paid?session={CHECKOUT_SESSION_ID}'
            cancel_url: 'https://shop.example/orders/{order}'
```

## Amounts

Stripe counts most currencies in the minor units of ISO 4217, which is how phil/money counts them. The Icelandic króna
(`ISK`) and the Ugandan shilling (`UGX`) are counted otherwise by Stripe: a payment in either is refused before any
request, rather than charged a hundred times too little or too much.

## Refunds

`Payments::refund()` hands the gateway the payment, the amount and a key that stays the same for every try of one
refund. The gateway creates a Stripe refund of the payment's PaymentIntent — found from the session for a Checkout
payment — with that key in the `Idempotency-Key` header: a refund asked again after a timeout, a crash or by a second
worker is made once. The refund carries `phil_payment`, `phil_reference` and `phil_channel` in its metadata. It is
recorded when Stripe's `refund.created` or `refund.updated` notification says it succeeded, not when it is asked.

## Errors

| Exception | When |
|---|---|
| `InvalidArgumentException` | A payment in `ISK` or `UGX`, a refund or a capture in another currency, a reference of the other mode, a manual capture with a hosted Checkout |
| `LogicException` | A refund or a capture of a payment Stripe never took |
| `Stripe\Exception\StripeRequestFailed` | Stripe refused the request — a card declined, an idempotency key reused with other parameters — or answered with something else; its status, type, code and request id |
| `Stripe\Exception\StripeUnreachable` | Stripe did not answer within 30 seconds of silence or a minute in all; whether the request was applied is unknown. A refund or a capture asked again within 24 hours keeps its key, and is made once; so is a charge without the buyer, asked again with its key or taken up by `finish()` |
