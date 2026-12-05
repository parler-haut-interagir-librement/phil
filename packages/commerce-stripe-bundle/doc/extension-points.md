# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Call Stripe through another transport | Set `http_client` to a Symfony HTTP client service; phil/safe-http still wraps it |
| Log elsewhere | Configure Monolog's channel `payment`, on which `StripeApi` logs |
| Take another payment method online | Add Stripe's payment method type to `online.methods` |
| Use a hosted Checkout page | Turn on `online.checkout`, with its pages |
| Drive the readers of several Stripe accounts | Register another `StripeTerminal`, with its own `StripeApi`, name and secrets, tagged `phil_commerce_pos.payment_terminal` |
| Ask Stripe for something the bundle does not | Inject `StripeApi` and call `post()` or `get()`: the same key, version, limits and logs |
| Read Stripe's events for another purpose | Build `StripeNotifications` with the endpoint's `WebhookSignature`, and read the types you need |

## A second account

```yaml
services:
    app.backstore_stripe.http:
        class: Phil\SafeHttp\SafeHttpClient
        arguments: [null, !service { class: Phil\SafeHttp\Limits, factory: ['Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi', 'limits'] }]
        tags: [{ name: kernel.reset, method: reset }]

    app.backstore_stripe.api:
        class: Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi
        arguments: ['@app.backstore_stripe.http', '%env(BACKSTORE_STRIPE_SECRET_KEY)%']

    app.backstore_stripe.terminal:
        class: Phil\CommerceStripeBundle\Infrastructure\Terminal\StripeTerminal
        arguments:
            - '@app.backstore_stripe.api'
            - !service
                class: Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeNotifications
                arguments:
                    - !service
                        class: Phil\CommerceStripeBundle\Infrastructure\Stripe\WebhookSignature
                        arguments: [['%env(BACKSTORE_STRIPE_WEBHOOK_SECRET)%'], '@clock']
                    - '@app.backstore_stripe.api'
            - stripe_backstore
        tags: [phil_commerce_pos.payment_terminal]
```

The terminals of that account then give the adapter name `stripe_backstore`.

## What stays closed

The events read, their meaning and the checks of a notification are the bundle's: they follow what phil/commerce-bundle
and phil/commerce-pos-bundle expect of a notification. The classes are final.
