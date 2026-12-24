# phil/commerce-storefront-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/commerce-storefront-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/commerce-storefront-bundle)

**Sell from a Symfony shop without writing its pages: product list and filters, product page, cart,
checkout with or without an account, customer orders.**

phil/commerce-storefront-bundle is the storefront of a shop built on `phil/commerce-bundle` and
`phil/commerce-catalog-bundle`. Every page is a plain HTML page that works without JavaScript and fits a 375-pixel
screen; its templates are Twig templates you override, styled by the classes of the PHIL UX kit, and the cart's
quantities change without a reload through a Live Component.

- **List**: the products a channel lists, page by page with the catalogue's cursor, narrowed by category,
  availability and price, each filter a link to share.
- **Product page**: the variants of a family, the price of the channel's price books, the availability, and the
  product's schema.org `Product` in JSON-LD.
- **Cart**: an order in the cart state, found by a random token in an `HttpOnly`, `Secure`, `SameSite=Lax` cookie,
  stored hashed; idle carts swept by a daily command.
- **Checkout**: the address and the delivery, the core's taxes, the payment through the configured
  `PaymentGateway`, a second submission without effect, and a confirmation page without tracking. A price changed,
  a line no longer sold or a method withdrawn is shown at the review and blocks the order until the buyer resolves
  it, and an order changed since the review is shown again instead of being placed.
- **Pay again**: an order whose payment failed or was given up is paid later through a time-limited payment link,
  its items and prices kept, from the confirmation or from the order's page in the customer's account.
- **Guest checkout**: the email and address kept with the order only; no customer record unless the buyer asks for
  one; the order attached to an account afterwards, if the buyer wants it, by a one-time link sent to the order's
  address.
- **Account**: the orders of the signed-in customer, each refused to anyone else by a voter.

## Status

| Part | State |
|---|---|
| List, filters and cursor pagination | Implemented and tested |
| Product page, variants, price books, JSON-LD | Implemented and tested |
| Cart, its cookie and its Live Component | Implemented and tested |
| Checkout, delivery, taxes, payment, idempotency | Implemented and tested |
| Guest checkout and claim links | Implemented and tested |
| Cart issues at the review, payment links to pay again | Implemented and tested |
| Account and its voter | Implemented and tested |
| Browser tests at 375 pixels and axe-core | Written; skipped where no chromedriver drives the installed Chrome |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the routes, the stylesheet and the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Journeys](doc/journeys.md) | Each page, what it reads and what each form changes. |
| [Privacy](doc/privacy.md) | What is kept for a guest and a customer, and for how long. |
| [Extension points](doc/extension-points.md) | The ports to implement, the templates to override, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and the servers its integration tests read. |
| [Upgrade](UPGRADE.md) | What changes from one minor version to the next, and what to do. |
| [Reference](doc/reference.md) | Every class, service, route and template of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\CommerceStorefrontBundle\PhilCommerceStorefrontBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_commerce_storefront.yaml
phil_commerce_storefront:
    payment_methods: [card]
    tax_zones: { CA-QC: QC, CA-ON: ON }

# config/routes/phil_commerce_storefront.yaml
phil_commerce_storefront:
    resource: '@PhilCommerceStorefrontBundle/config/routes.php'
    prefix: /shop
```

## Requirements

PHP 8.5 or later, Symfony 8.2 or later, Twig 3.32.1 or later, Symfony UX LiveComponent 3.8.1 or later,
`phil/commerce-bundle` 0.5 and `phil/commerce-catalog-bundle` 0.1.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
