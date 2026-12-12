# phil/commerce-stripe-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/commerce-stripe-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/commerce-stripe-bundle)

**Take card payments online and on Stripe Terminal readers, with verified webhooks: the Stripe adapter of
phil/commerce-bundle and phil/commerce-pos-bundle.**

phil/commerce-stripe-bundle is a Symfony bundle that speaks to Stripe for the two payment ports of the PHIL commerce
packages:

- **online**, the `PaymentGateway` of phil/commerce-bundle: a PaymentIntent the page confirms with Stripe's Payment
  Element, or a hosted Checkout page, always for the payment's own amount — never an amount taken from the request —,
  a payment authorized first and captured later for part or all of it, the rest released, a card saved once and
  charged later without the buyer, refunds under the idempotency key the bundle gives, and Stripe's webhooks verified
  and read;
- **at the till**, the `PaymentTerminal` of phil/commerce-pos-bundle: Stripe Terminal readers driven from the server,
  so the till runs no script of Stripe and never holds a key; a charge presented, withdrawn, refunded, and the
  webhooks read.

Every request goes to Stripe's REST API through phil/safe-http, at a pinned API version, with the secret key read from
the configuration and never logged. Every webhook is verified before it is read: the `Stripe-Signature` HMAC-SHA256,
compared in constant time, against one or two signing secrets while one is rolled, within a time tolerance; then only
the events the adapter needs are read, and any other is acknowledged as ignored.

## Status

| Part | State |
|---|---|
| `StripePaymentGateway`: PaymentIntent or Checkout Session, capture later, charge without the buyer, refunds, webhooks, declared capabilities | Implemented and tested |
| `StripeSavedMethods`: a card saved by a SetupIntent for off-session charges | Implemented and tested |
| `StripeTerminal`: server-driven Stripe Terminal readers, refunds, webhooks | Implemented and tested |
| `StripeApi`, `WebhookSignature`, `StripeNotifications`: the REST API over phil/safe-http, the signature, the events | Implemented, tested and fuzzed |
| Configuration and Flex recipe | Implemented and tested |
| Refunds of Interac payments taken on a reader, which Stripe makes on the reader itself | Not written: see [Stripe Terminal](doc/terminal.md) |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, the keys, the bundle, the routes of the webhooks. |
| [Configuration](doc/configuration.md) | Every option, with its default. |
| [Online payments](doc/online.md) | PaymentIntent or Checkout, the methods, capturing later, charging a saved card without the buyer, what the gateway declares, the amounts, refunds. |
| [Webhooks](doc/webhooks.md) | The endpoints to create at Stripe, the events read, what each one does. |
| [Stripe Terminal](doc/terminal.md) | Readers driven from the server: presenting, cancelling, refunding. |
| [Security](doc/security.md) | Keys, signatures, replays, amounts, logs. |
| [Extension points](doc/extension-points.md) | The services an application replaces or decorates. |
| [Testing](doc/testing.md) | The tests, the local Stripe, the fuzz target and the test against Stripe's test mode. |
| [Reference](doc/reference.md) | Every public type and service. |

## Quick start

```sh
composer require phil/commerce-stripe-bundle
php bin/console secrets:set STRIPE_SECRET_KEY
php bin/console secrets:set STRIPE_WEBHOOK_SECRET
```

```yaml
# config/packages/phil_commerce_stripe.yaml
phil_commerce_stripe:
    secret_key: '%env(STRIPE_SECRET_KEY)%'
    online:
        webhook_secrets: ['%env(STRIPE_WEBHOOK_SECRET)%']
```

A payment of the method `card` is then handed to Stripe, and Stripe's notifications reach phil/commerce-bundle's
webhook route for that method.

## Requirements

PHP 8.5 or later, Symfony 8.2, phil/commerce-bundle 0.5, and phil/commerce-pos-bundle 0.1 for the readers.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
