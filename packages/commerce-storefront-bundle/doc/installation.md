# Installation

```sh
composer require phil/commerce-storefront-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_commerce_storefront.yaml` and imports the routes
under `/shop`. Without Flex, register the bundle in `config/bundles.php`:

```php
Phil\CommerceStorefrontBundle\PhilCommerceStorefrontBundle::class => ['all' => true],
```

and import the routes under the prefix of your choice:

```yaml
# config/routes/phil_commerce_storefront.yaml
phil_commerce_storefront:
    resource: '@PhilCommerceStorefrontBundle/config/routes.php'
    prefix: /shop
```

The package needs PHP 8.5 or later, Symfony 8.2 or later, Twig 3.31.1 or later, Symfony UX LiveComponent 3.8.1 or
later, `phil/commerce-bundle` 0.5 and `phil/commerce-catalog-bundle` 0.1, both configured, with at least one open
channel and one `PaymentGateway`.

## What the application provides

| Piece | Why |
|---|---|
| FrameworkBundle with `csrf_protection: true` | Every form is checked with Symfony's stateless CSRF token `phil_commerce_storefront`; the container stops with a message when the protection is off. |
| TwigBundle and `twig/extra-bundle` (or `twig/intl-extra`) | The templates use `format_currency` and `format_date`. |
| TwigComponentBundle and LiveComponentBundle, with the Live Component routes | The cart's component, `PhilStorefrontCart`. |
| DoctrineBundle | The tables `phil_storefront_cart` and `phil_storefront_checkout`, mapped from the bundle's entities: create them with a migration (`doctrine:migrations:diff`). |
| SecurityBundle | The account pages and the claim of a guest's order; without it, they answer 404. |
| `phil/access-links` and Symfony Mailer | Only with `claims.enabled`: the claim links and their email. Create the tables of `Phil\AccessLinks\Dbal\DbalInvitationStore` with its `configureSchema()`. |
| Symfony Messenger | Only with `claims.bus`: the link is then sent by the worker that handles `SendClaimLink`. |

## The stylesheet

The templates use the classes of the PHIL UX stylesheet (`isCard`, `isButton`, `isPrimary`, `isBadge`…), which the
kit installs with `ux:install --kit`. The bundle adds the layout of its own pages, one column on a phone, served by
AssetMapper as `phil-commerce-storefront/storefront.css`:

```twig
<link rel="stylesheet" href="{{ asset('phil-commerce-storefront/storefront.css') }}">
```

The default layout loads no stylesheet and no script; set `layout` to your own, which extends your site's page.

## The daily task

Run `phil:storefront:sweep` once a day, from a cron or a Scheduler task: it lets idle carts go and forgets the
details given at checkout once their retention is over (see [Privacy](privacy.md)).
