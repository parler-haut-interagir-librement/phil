# phil/commerce-paypal-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/commerce-paypal-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/commerce-paypal-bundle)

**Take PayPal payments online, captured at once or later, refunded, with webhooks PayPal verifies: the PayPal adapter
of phil/commerce-bundle.**

phil/commerce-paypal-bundle is a Symfony bundle that speaks to PayPal for the `PaymentGateway` port of
phil/commerce-bundle, the second processor of the PHIL commerce packages after Stripe:

- an order of PayPal's Orders API v2 for the payment's own amount — never an amount taken from the request —, which
  the buyer approves on PayPal's pages;
- the approved order completed by its webhook, or sooner by the return page: captured at once, or only authorized
  and captured later for part or all of it, the rest released;
- refunds, whole or partial, under the idempotency key phil/commerce-bundle gives;
- PayPal's webhooks verified by PayPal itself before they are read, and only the events the adapter needs read; any
  other is acknowledged as ignored.

Every request goes to PayPal's REST API through phil/safe-http, with an OAuth 2.0 token of the REST app's credentials,
which no log, exception or answer names.

## Status

| Part | State |
|---|---|
| `PayPalPaymentGateway`: orders, completion, capture later, refunds, webhooks, declared capabilities | Implemented and tested |
| `PayPalApi`, `WebhookVerification`, `PayPalNotifications`: the REST API over phil/safe-http, the verification, the events | Implemented, tested and fuzzed |
| Configuration and Flex recipe | Implemented and tested |
| Disputes, read as ignored; PayPal's vault, for a charge without the buyer | Not written: see [Webhooks](doc/webhooks.md) |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, the REST app, the bundle, the route of the webhooks. |
| [Configuration](doc/configuration.md) | Every option, with its default. |
| [Online payments](doc/online.md) | The order, its completion, capturing later, what the gateway declares, the amounts, refunds. |
| [Webhooks](doc/webhooks.md) | The webhook to create at PayPal, the events read, what each one does. |
| [Security](doc/security.md) | Credentials, the verification, replays, amounts, logs. |
| [Extension points](doc/extension-points.md) | The services an application replaces or decorates. |
| [Testing](doc/testing.md) | The tests, the local PayPal, the fuzz target and the test against PayPal's sandbox. |
| [Reference](doc/reference.md) | Every public type and service. |

## Quick start

```sh
composer require phil/commerce-paypal-bundle
php bin/console secrets:set PAYPAL_CLIENT_ID
php bin/console secrets:set PAYPAL_CLIENT_SECRET
php bin/console secrets:set PAYPAL_WEBHOOK_ID
```

```yaml
# config/packages/phil_commerce_paypal.yaml
phil_commerce_paypal:
    client_id: '%env(PAYPAL_CLIENT_ID)%'
    client_secret: '%env(PAYPAL_CLIENT_SECRET)%'
    webhook_id: '%env(PAYPAL_WEBHOOK_ID)%'
    return_url: 'https://shop.example/orders/{order}/paid'
    cancel_url: 'https://shop.example/orders/{order}'
```

A payment of the method `paypal` is then handed to PayPal's sandbox, and PayPal's notifications reach
phil/commerce-bundle's webhook route for that method. `environment: live` takes real money.

## Requirements

PHP 8.5 or later, Symfony 8.2, phil/commerce-bundle 0.5.7.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
