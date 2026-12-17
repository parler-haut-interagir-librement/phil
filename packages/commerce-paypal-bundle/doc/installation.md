# Installation

## Requirements

- PHP 8.5 or later, Symfony 8.2;
- phil/commerce-bundle 0.5.7, with DoctrineBundle for its webhook route;
- a PayPal business account, a REST app of its developer dashboard — its client id and secret, of the sandbox first —
  and a webhook of that app, as [webhooks.md](webhooks.md) says.

## Installing

```sh
composer require phil/commerce-paypal-bundle
```

Symfony Flex registers the bundle and writes `config/packages/phil_commerce_paypal.yaml`. Without Flex, register it in
`config/bundles.php`:

```php
Phil\CommercePaypalBundle\PhilCommercePaypalBundle::class => ['all' => true],
```

## The credentials

The client id, the secret and the webhook's id go in Symfony secrets, never in a committed file:

```sh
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
    environment: sandbox
    return_url: 'https://shop.example/orders/{order}/paid'
    cancel_url: 'https://shop.example/orders/{order}'
```

The sandbox and the live service have their own apps, credentials and webhooks: `environment: live` takes the live
app's, and real money.

## The webhook route

The payments are notified at phil/commerce-bundle's route, with the method of the payments as its `method` attribute:

```yaml
# config/routes/phil_commerce.yaml
phil_commerce_payment_webhook:
    path: /commerce/webhooks/{method}
    controller: Phil\CommerceBundle\Infrastructure\Http\PaymentWebhookController
    methods: [POST]
    requirements: { method: '[a-z][a-z0-9_]{0,31}' }
```

It stays outside any login and CSRF protection: PayPal's verification admits a notification. Create the webhook at
PayPal, for `https://shop.example/commerce/webhooks/paypal`, as [webhooks.md](webhooks.md) says.
