# Installation

## Requirements

- PHP 8.5 or later, Symfony 8.2;
- phil/commerce-bundle 0.5, with DoctrineBundle for its webhook route;
- phil/commerce-pos-bundle 0.1 for Stripe Terminal readers, installed by the application: the bundle suggests it and
  asks for it only when `terminal.enabled` is `true`;
- a Stripe account, its secret key — or a restricted key with the permissions [security.md](security.md#keys)
  lists — and a webhook endpoint for each side used.

## Installing

```sh
composer require phil/commerce-stripe-bundle
```

Symfony Flex registers the bundle and writes `config/packages/phil_commerce_stripe.yaml`. Without Flex, register it in
`config/bundles.php`:

```php
Phil\CommerceStripeBundle\PhilCommerceStripeBundle::class => ['all' => true],
```

## The keys

The keys go in Symfony secrets, never in a committed file:

```sh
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

A test key (`sk_test_…`) reads only test events and a live key (`sk_live_…`) only live ones: a test event sent to a
live site is refused.

## The webhook routes

The online payments are notified at phil/commerce-bundle's route, with the method of the payments as its `method`
attribute; the readers at phil/commerce-pos-bundle's route:

```yaml
# config/routes/phil_commerce.yaml
phil_commerce_payment_webhook:
    path: /commerce/webhooks/{method}
    controller: Phil\CommerceBundle\Infrastructure\Http\PaymentWebhookController
    methods: [POST]
    requirements: { method: '[a-z][a-z0-9_]{0,31}' }

# config/routes/pos.yaml, with the readers
pos_terminal_notifications:
    path: /register/terminal-notifications
    methods: [POST]
    controller: Phil\CommercePosBundle\Infrastructure\Http\TerminalNotificationController
```

Both stay outside any login and CSRF protection: the signature admits a notification. Create the endpoints at
Stripe as [webhooks.md](webhooks.md) says, at the API version the configuration pins.
