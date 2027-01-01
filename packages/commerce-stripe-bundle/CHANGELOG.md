# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/commerce-stripe-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.3-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- Accepts `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as 0.8.
- Accepts `phil/commerce-pos-bundle` 0.7, the minor version its main branch opens, as well as 0.6.

## 0.4.2-alpha - 2026-12-29

### Security

- A charge without the buyer whose answer was lost no longer debits the card twice when it is tried again: the gateway
  first looks for it among the customer's PaymentIntents, and its notification finds the payment by its metadata.
  Replace your calls to `Payments::chargeOffSession()` by `OffSessionCharges::charge()` of `phil/commerce-bundle`. See
  [Charging a saved method](doc/online.md).
- Requires `phil/commerce-bundle` 0.8, and no longer accepts the versions before it, where MySQL and MariaDB took two
  orders whose numbers differ by case for one. Run its migration on MySQL and MariaDB.
- Refuses `phil/commerce-pos-bundle` before 0.6: on MySQL and MariaDB, the PIN of `Ann` opened the register for `ann`.
  Run its migration on MySQL and MariaDB.

### Changed

- A charge that Stripe refuses without creating a PaymentIntent, or a reference that is not Stripe's, throws
  `ChargeRefused`, which fails the payment, instead of `StripeRequestFailed` or `InvalidArgumentException`.
- The development requirements take `phil/commerce-pos-bundle` 0.6, the minor version its main branch opens, and no
  earlier one.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- The documentation says that the bundle takes one Stripe account per application, and no longer shows how to register the
  readers of a second one.

## 0.4.1-alpha - 2026-12-26

### Changed

- The documentation no longer says that a charge without the buyer may be asked again without risk after
  `StripeUnreachable`: a second call of `Payments::chargeOffSession()` creates another payment, under another idempotency
  key, and the card may be charged twice. It says what to look for in Stripe first. A refund or a capture keeps its key.
- The development requirements take `phil/commerce-pos-bundle` 0.5, the minor version its main branch opens, and no
  earlier one.
- Accepts `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as 0.6.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

## 0.4.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- Requires `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.
- The development requirements take `phil/commerce-pos-bundle` 0.4, the minor version released with it, and no earlier
  one.

## 0.3.1-alpha - 2026-12-16

### Changed

- The development requirements take `phil/commerce-pos-bundle` 0.3, the minor version published on 2026-12-15, and no
  earlier one.

### Security

- Requires `phil/commerce-bundle` 0.5.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.0-alpha - 2026-12-15

It needs phil/commerce-bundle 0.5.7, for `OffSessionGateway` and
`DeclaresCapabilities`.

### Added

- Charging a saved card without the buyer (v2-038): `StripePaymentGateway`, now an `OffSessionGateway`, creates and
  confirms a PaymentIntent with `off_session`, the saved customer and payment method, and the metadata
  `phil_off_session`, under the idempotency key `phil-payment-<payment id>`; with `online.manual_capture`, it only
  authorizes. A charge Stripe declines with a PaymentIntent — a card refused, an authentication required — still names
  it, and its `payment_intent.payment_failed` is read as failed; a buyer's failed attempt stays ignored. Not with a
  hosted Checkout.
- `StripeSavedMethods`, a service of the online gateway: `customer()` creates the Stripe customer of an opaque
  reference of the application, once; `setUp()` creates a SetupIntent for off-session use and answers its client
  secret; `saved()` reads a succeeded SetupIntent as a `SavedPaymentMethod`.
- Declared capabilities: `StripePaymentGateway` implements `DeclaresCapabilities` — refunds, whole or partial, always;
  a capture later, whole or partial, with `online.manual_capture`; a charge without the buyer without a hosted
  Checkout.
- `StripeRequestFailed::$paymentIntent`, the PaymentIntent of a declined request, read from Stripe's error.
- The test against Stripe's test mode saves `pm_card_visa` by a SetupIntent and charges it off session.

### Changed

- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.
- Accepts `phil/ddd-bundle` 0.4, the minor version its main branch opens, as well as 0.3.
- Accepts `phil/money` 0.2, the minor version its main branch opens, as well as 0.1.1.

### Security

- Requires `phil/safe-http` 0.5.0-alpha, released beside this version with its security fixes (credentials kept on the
  first origin across redirects, host lookup bounded by the timeout); earlier versions are no longer accepted. A host
  that resolves to no address now fails as unreachable rather than refused.
- Requires `phil/commerce-bundle` 0.5.7-alpha, released beside this version, which requires the security release of
  `phil/safe-http`; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-11

It needs phil/commerce-bundle 0.5.6, for `CapturingGateway`.

### Added

- Capturing later, VA10: with `online.manual_capture`, the PaymentIntent is created with `capture_method=manual` and
  only authorizes; `StripePaymentGateway`, now a `CapturingGateway`, captures part or all of it with
  `POST /v1/payment_intents/<id>/capture` and `amount_to_capture`, under the idempotency key `phil-capture-<payment
  id>`, and Stripe releases the rest. A manual capture with a hosted Checkout is refused when the container is built.
- `payment_intent.succeeded` is read with its `amount_received`, as the amount captured, so that a capture for less
  completes the payment for what Stripe received.
- The test against Stripe's test mode authorizes a PaymentIntent with the test card `pm_card_visa`, captures part of
  it and checks what Stripe received.

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.0-alpha - 2026-12-08

### Added

- The package `phil/commerce-stripe-bundle`, under the namespace `Phil\CommerceStripeBundle\`, as its class
  `PhilCommerceStripeBundle` and its type `symfony-bundle` say; it was first written as `phil/commerce-stripe`, under
  which no version was published.
- The configuration `phil_commerce_stripe`: the secret key, the pinned API version, the webhook tolerance, the HTTP
  client, the clock, the online gateway — its methods, its signing secrets and the pages of a hosted Checkout — and the
  terminal adapter — its name, its card-present types and its signing secrets —; the Flex recipe.
- `StripeApi`: Stripe's REST API over phil/safe-http, form-encoded, authenticated by the secret key, at the pinned
  `Stripe-Version`, with the `Idempotency-Key` header, no redirect, 30 seconds of silence and a minute in all, answers
  read up to 1 MiB; the paths checked; its mode taken from the key; refusals and failures logged on the channel
  `payment` as fixed templates with scalars only, never the key nor a parameter; `StripeRequestFailed`,
  `StripeUnreachable` and `StripeException`.
- `StripeObject`, `StripeIds` and `StripeAmount`: the API's objects read field by field, the ids checked before a path
  or a notification trusts them, and amounts in the currency's minor units, the Icelandic króna and the Ugandan
  shilling refused.
- `WebhookSignature`: the `Stripe-Signature` header verified on the raw body — HMAC-SHA256 under one to four signing
  secrets, compared in constant time, a timestamp within the tolerance either way, eight signatures, a 4 KiB header and
  a 1 MiB body at most.
- `StripeEvent`, `StripeNotifications` and `StripeReading`: the events of a webhook read, the other mode refused, only
  the types a side asks for — PaymentIntents, Checkout Sessions, succeeded refunds under their own id, disputes —
  interpreted as phil/commerce-bundle's payment events; a forged signature, a timestamp out of the tolerance or an event
  of the other mode refused by `InvalidNotification`, while any other verified event — of a type outside the side's
  table, a refund not yet succeeded — is read as ignored (`StripeReading::ignored()`, `isIgnored()`); the fuzz target
  `commerce-stripe-notifications`.
- `StripePaymentGateway`, the `PaymentGateway` of phil/commerce-bundle: Stripe's payment method types as the methods,
  a PaymentIntent for the Payment Element or a hosted Checkout Session (`CheckoutPages`) for the payment's own amount,
  with its id and order number in the metadata and the idempotency key `phil-payment-<id>`; refunds under the key it is
  given; notifications named by the PaymentIntent or the session, a refund or a dispute made elsewhere traced back to
  its session; a payment of the till, or a PaymentIntent no session of the gateway holds, read as
  `PaymentNotification::ignored()`, which phil/commerce-bundle's webhook acknowledges with `204` instead of a `400` that
  Stripe retries for three days.
- `StripeTerminal`, the `PaymentTerminal` of phil/commerce-pos-bundle for server-driven Stripe Terminal readers: a
  card-present PaymentIntent handed to the reader under `phil-terminal-<payment>`, the reader's action cancelled,
  refunds of the till's PaymentIntents under the key it is given, notifications named by the payment the PaymentIntent
  carries, an event about no payment of a till read as `PaymentNotification::ignored()`, Stripe's signature recognised.
- The documentation: installation, configuration, online payments, webhooks, Stripe Terminal, security, extension
  points, testing and reference; the test against Stripe's test mode, skipped without a test key.
