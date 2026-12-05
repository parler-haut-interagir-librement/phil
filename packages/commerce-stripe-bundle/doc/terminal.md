# Stripe Terminal

`StripeTerminal` is the `PaymentTerminal` of phil/commerce-pos-bundle for Stripe Terminal readers driven from the
server. The till asks its server, the server asks Stripe, and Stripe asks the reader: the till runs no script of Stripe,
holds no key, and needs no connection token.

```yaml
phil_commerce_stripe:
    terminal:
        enabled: true
        payment_method_types: ['card_present', 'interac_present']
        webhook_secrets: ['%env(STRIPE_TERMINAL_WEBHOOK_SECRET)%']
```

Register each reader as a terminal of phil/commerce-pos-bundle, with the adapter `stripe` (`terminal.name`) and the
reader's id at Stripe, `tmr_…`, as its device. Only a server-driven reader — a smart reader registered to a location
of the account — takes requests this way.

## Presenting a charge

`present()` makes two requests:

1. `POST /v1/payment_intents` for the charge's amount, the configured card-present types, an automatic capture, and
   the metadata `phil_payment` (the charge's payment), `phil_order` and `phil_channel` (`terminal`), under the
   idempotency key `phil-terminal-<payment>`: presenting the same payment again within 24 hours gives the same
   PaymentIntent;
2. `POST /v1/terminal/readers/<reader>/process_payment_intent`: the reader shows the amount and waits for the card.

It answers the PaymentIntent's id as the processor's reference. A reader that is busy or offline makes Stripe refuse
the second request, and `present()` throws `StripeRequestFailed` with Stripe's code, such as `terminal_reader_busy`.

## Cancelling

`cancel()` asks `POST /v1/terminal/readers/<reader>/cancel_action`: the reader stops waiting for the card. The
PaymentIntent stays, so that the payment can be presented again.

## Refunds

`refund()` reads the PaymentIntent, refuses one the till did not create, then creates a refund of the amount under the
idempotency key it is given, with `phil_payment`, `phil_reference` and `phil_channel` in its metadata. The refund is
recorded when its notification comes.

Stripe makes the refund of an Interac payment on the reader itself, with the card present; the adapter does not
drive it: refund such a payment from the Dashboard or the reader, and its notification is read like any other.

## Notifications

The readers' endpoint ([webhooks.md](webhooks.md#the-endpoints-to-create-at-stripe)) reads the PaymentIntents the till
created and their refunds and disputes; each notification names the payment by the `phil_payment` of the PaymentIntent.
`recognises()` answers for a request that carries a `Stripe-Signature` header, and `read()` then verifies it. A
verified event about no payment of a till — an online PaymentIntent, a refund of the online shop, a type outside the
table — is read as ignored, which the route acknowledges.
