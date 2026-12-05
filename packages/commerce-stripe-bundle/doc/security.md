# Security

## Keys

- The secret key is read from the configuration, `%env(STRIPE_SECRET_KEY)%` from Symfony secrets, and held by
  `StripeApi` only. It is sent in the `Authorization` header to `https://api.stripe.com` and nowhere else; no
  exception, log or answer names it. A key that is not `sk_…` or `rk_…` of the test or live mode is refused.
- A restricted key (`rk_…`) limits what a leaked key can do. The bundle needs write access to PaymentIntents and
  Refunds, Checkout Sessions with Checkout, and Terminal readers with the readers.
- The signing secrets of the webhooks are refused unless they look like `whsec_…`, so that a secret key put there by
  mistake is caught.
- The till never holds a key: the readers are driven from the server.

## Requests

Every request goes through phil/safe-http: the address checked, no redirect followed, 30 seconds of silence and a
minute in all at most, an answer read up to 1 MiB, and the headers bounded. The ids put in a path are checked as Stripe
ids of the expected kind first, so that nothing from a notification or a terminal's device reaches another path.

## Amounts

The amount asked of Stripe is always the payment's, or the charge's, never one taken from a request. A refund is in
the payment's currency. The currencies Stripe counts otherwise than in their minor units are refused.

## Idempotency

A payment started twice gives one PaymentIntent or session, under `phil-payment-<id>` or `phil-terminal-<id>`. A
refund is sent under the key phil/commerce-bundle or phil/commerce-pos-bundle gives it, the same for every try, so that
a refund asked again is made once.

## Notifications

- This bundle never reads a request: the body comes from the route that received it, which reads it with
  phil/safe-http's `RequestBody::read()` to one byte past its ceiling and no further — 1 MiB for phil/commerce-bundle's
  webhook route, 64 KiB for phil/commerce-pos-bundle's terminal route.
- The signature is verified on the raw body before anything reads it, against every configured secret, with
  `hash_equals()`; a body past 1 MiB, a header past 4 KiB or with more than eight signatures, is refused unread.
- A timestamp out of the tolerance is refused, so that a recorded notification cannot be sent again later; the bundles
  apply each notification id once, so that one sent again within the tolerance changes nothing.
- A test event is refused by a live key's site, and a live event by a test key's.
- Only the events the side needs are read. A field of an unexpected type reads as missing: nothing of the body is
  trusted for its shape.
- The fuzz target `commerce-stripe-notifications` reads headers and bodies nobody wrote.

## Logs

`StripeApi` logs on the channel `payment`: a refusal as a warning, an unreachable Stripe as an error. Each message is
a fixed template; its context holds scalars only — the method, the path without its query, Stripe's status, error type
and code and its request id. No parameter of a request, no metadata, no amount and no key is logged.

## Workers

The services keep no state between two requests: the HTTP client is reset by `kernel.reset`, and the gateway, the
terminal adapter and the readers of notifications hold only their settings.
