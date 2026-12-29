# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Call Stripe through another transport | Set `http_client` to a Symfony HTTP client service; phil/safe-http still wraps it |
| Log elsewhere | Configure Monolog's channel `payment`, on which `StripeApi` logs |
| Take another payment method online | Add Stripe's payment method type to `online.methods` |
| Use a hosted Checkout page | Turn on `online.checkout`, with its pages |
| Ask Stripe for something the bundle does not | Inject `StripeApi` and call `post()` or `get()`: the same key, version, limits and logs |
| Read Stripe's events for another purpose | Build `StripeNotifications` with the endpoint's `WebhookSignature`, and read the types you need |

## What stays closed

The bundle takes one Stripe account per application, for the payments online and at the readers alike.

The events read, their meaning and the checks of a notification are the bundle's: they follow what phil/commerce-bundle
and phil/commerce-pos-bundle expect of a notification. The classes are final.
