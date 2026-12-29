# Webhooks

Stripe tells the application what happened to a payment by its webhooks. The bundle verifies each one, reads only the
events it needs, and hands phil/commerce-bundle or phil/commerce-pos-bundle a `PaymentNotification`; the bundles
apply it once, whatever the number of times Stripe sends it.

## The endpoints to create at Stripe

Create one endpoint per side, at the API version of `api_version`. The Dashboard, under Developers › Webhooks, creates
an endpoint at the latest version only; at any other version, such as the default `2025-03-31.basil`, create it
through Stripe's API or CLI, with its `api_version` parameter. An endpoint keeps the version it was created at: to
change it, create a new endpoint and remove the old one.

Subscribe each endpoint to the events of its table only:

| Side | Address | Events |
|---|---|---|
| Online, PaymentIntent | `https://shop.example/commerce/webhooks/card` | `payment_intent.processing`, `payment_intent.amount_capturable_updated`, `payment_intent.succeeded`, `payment_intent.canceled`, `payment_intent.payment_failed`, `refund.created`, `refund.updated`, `charge.dispute.created`, `charge.dispute.closed` |
| Online, Checkout | `https://shop.example/commerce/webhooks/card` | `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `checkout.session.expired`, `refund.created`, `refund.updated`, `charge.dispute.created`, `charge.dispute.closed` |
| Readers | `https://shop.example/register/terminal-notifications` | `payment_intent.processing`, `payment_intent.succeeded`, `payment_intent.canceled`, `refund.created`, `refund.updated`, `charge.dispute.created`, `charge.dispute.closed` |

Each endpoint has its own signing secret, `whsec_…`: put it in Symfony secrets and in the side's `webhook_secrets`.
Stripe writes an endpoint's events at the API version it was created at; an endpoint of another version may send
objects the bundle does not read.

## What each event does

| Event | Notification |
|---|---|
| `payment_intent.processing` | processing |
| `payment_intent.amount_capturable_updated` | authorized |
| `payment_intent.succeeded` | captured, for its `amount_received`: less than the amount once a capture took part of it |
| `payment_intent.canceled` | cancelled |
| `payment_intent.payment_failed` | failed, for a charge without the buyer (metadata `phil_off_session`); ignored otherwise |
| `checkout.session.completed` | captured when paid; processing while an asynchronous payment is on its way |
| `checkout.session.async_payment_succeeded` | captured |
| `checkout.session.async_payment_failed` | failed |
| `checkout.session.expired` | cancelled |
| `refund.created`, `refund.updated` | refunded, of the refund's amount, once the refund succeeded; ignored before |
| `charge.dispute.created` | dispute opened |
| `charge.dispute.closed` | dispute won — or closed as a warning, an inquiry that did not become a chargeback — or lost |

The notification's id is the event's id, so that an event sent twice applies once. A refund's is the refund's own id:
Stripe may announce one refund by `refund.created` and again by `refund.updated`, and it is counted once.

A buyer's failed attempt, `payment_intent.payment_failed` without `phil_off_session`, is ignored: they may try another
card on the same PaymentIntent, which then succeeds or is cancelled. A charge without the buyer has no one to try
again: its failure fails the payment. A payment never settled is abandoned by phil/commerce-bundle's `Payments::abandonStale()`.

Any other verified event is ignored: an event of a type outside the side's table, a refund that has not succeeded yet,
an event about a payment of the other side, a refund or a dispute of a PaymentIntent no Checkout Session of the gateway
holds. The adapter reads it as `PaymentNotification::ignored()`, with the event's id and type; phil/commerce-bundle's
route answers `204` and logs the id and the type only, and Stripe stops sending it, where a `400` would make it retry
for three days.

## How a notification is checked

1. **The signature.** The `Stripe-Signature` header holds a timestamp `t` and one or more `v1` signatures: each an
   HMAC-SHA256, in hexadecimal, of `<t>.<body>` under the endpoint's secret. The body is verified byte for byte as it
   came, before anything reads it, and every signature is compared with every configured secret in constant time.
2. **The time.** A timestamp more than `webhook_tolerance` seconds before or after the clock is refused: a recorded
   notification cannot be sent again later.
3. **The mode.** A test event reaching a live key's endpoint, or the reverse, is refused.
4. **The type.** Only the events of the side's table are read; any other is ignored.
5. **The object.** The event's object must be what its type says, with Stripe ids of the expected kind; a refund not
   yet succeeded is ignored, and a succeeded one must carry a positive amount in a known currency.
6. **The payment.** Online, the notification names the PaymentIntent or the Checkout Session; at the till, the payment
   id the PaymentIntent carries in its metadata. A refund or a dispute that names neither — made in the Dashboard —
   is traced back by one request to Stripe: the Checkout Session holding the PaymentIntent, or the PaymentIntent's
   metadata. An event that names no payment of the side is ignored.

A notification refused at any step throws `InvalidNotification`, and the route answers `400`. The signature, the time
and the mode are never ignored: a forged, replayed or misdirected event is always refused. A request to Stripe that
fails at step 6 throws a `StripeException`, the route fails, and Stripe sends the notification again later.

## Several methods

phil/commerce-bundle reads a notification at the route of its method: `/commerce/webhooks/card` reads the payments of
`card`. Each endpoint at Stripe sends every event it subscribes to, whatever the payment's method, so an endpoint per
method receives the events of the others too; the route answers `404` for a payment it does not know, and Stripe
retries such an event for up to three days. Keep one method where possible: the bundle takes one Stripe account per
application.

## Online and readers on one account

An event about a payment of the other side — a reader's PaymentIntent on the online endpoint, an online one on the
readers' endpoint — is ignored by its `phil_channel` metadata, or because no payment of the side holds it: the route
acknowledges it and Stripe does not retry it. Subscribing each endpoint to its table only keeps those to the
PaymentIntent and refund events both sides share.

## Rolling a secret

Roll the endpoint's secret in the Dashboard, keeping the old one valid for a while: during that time Stripe signs with
both. Add the new secret to `webhook_secrets` before the old one expires, then remove the old one:

```yaml
phil_commerce_stripe:
    online:
        webhook_secrets:
            - '%env(STRIPE_WEBHOOK_SECRET)%'
            - '%env(default::STRIPE_WEBHOOK_SECRET_NEXT)%'
```

An empty or null value, an environment variable left unset with `default::`, is left out.
