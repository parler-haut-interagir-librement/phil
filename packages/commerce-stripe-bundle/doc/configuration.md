# Configuration

```yaml
# config/packages/phil_commerce_stripe.yaml
phil_commerce_stripe:
    enabled: true
    secret_key: '%env(STRIPE_SECRET_KEY)%'
    api_version: '2025-03-31.basil'
    webhook_tolerance: 300
    http_client: null
    clock: clock
    online:
        enabled: true
        methods: ['card']
        webhook_secrets: ['%env(STRIPE_WEBHOOK_SECRET)%', '%env(default::STRIPE_WEBHOOK_SECRET_NEXT)%']
        manual_capture: false
        checkout:
            enabled: false
            success_url: null
            cancel_url: null
            product_name: 'Order {order}'
    terminal:
        enabled: false
        name: stripe
        payment_method_types: ['card_present']
        webhook_secrets: []
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `secret_key` | required | The secret key (`sk_…`) or restricted key (`rk_…`) of the account; its mode, test or live, is the mode of the events read. |
| `api_version` | `2025-03-31.basil` | The version of Stripe's API sent in `Stripe-Version`. Create the webhook endpoints at the same version, since Stripe writes their events at it ([webhooks.md](webhooks.md)). The requests carry `payment_method_types`, which Stripe refuses from `2026-09-30.endive` on: keep a version before it. |
| `webhook_tolerance` | `300` | The seconds, 1 to 3600, a webhook's timestamp may be away from the clock. |
| `http_client` | `null` | A Symfony HTTP client service Stripe is called with; phil/safe-http wraps it. Its own client by default. |
| `clock` | `clock` | The PSR-20 clock the timestamps are checked against. |
| `online.enabled` | `true` | Registers the gateway of phil/commerce-bundle, tagged `phil_commerce.payment_gateway`. |
| `online.methods` | `['card']` | The payment methods the gateway answers for: Stripe's payment method types, such as `card`, `link` or `acss_debit`. |
| `online.webhook_secrets` | `[]` | The signing secrets of the online endpoint, `whsec_…`: one, or two while it is rolled; an empty or null value is left out. |
| `online.manual_capture` | `false` | A PaymentIntent that only authorizes, for `Payments::capture()` to take part or all of it later ([online.md](online.md#capturing-later)); not with `online.checkout`. |
| `online.checkout.enabled` | `false` | A hosted Checkout page instead of a PaymentIntent the page confirms. |
| `online.checkout.success_url` | `null` | Required with Checkout: where the buyer goes once paid, an `https` address; `{order}` is the order number, `{CHECKOUT_SESSION_ID}` is left to Stripe. |
| `online.checkout.cancel_url` | `null` | Required with Checkout: where the buyer goes back without paying; `{order}` is the order number. |
| `online.checkout.product_name` | `Order {order}` | What the Checkout page shows the buyer pays for, 1 to 200 printable characters. |
| `terminal.enabled` | `false` | Registers the adapter of phil/commerce-pos-bundle, tagged `phil_commerce_pos.payment_terminal`. |
| `terminal.name` | `stripe` | The adapter name the till's terminals give. |
| `terminal.payment_method_types` | `['card_present']` | The card-present types the readers take: `card_present`, and `interac_present` in Canada. |
| `terminal.webhook_secrets` | `[]` | The signing secrets of the readers' endpoint. |

A webhook is verified with one to four secrets: a side turned on with none fails when its service is built.

## Services

| Service | What it is |
|---|---|
| `Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi` | Stripe's REST API, on the logger channel `payment` |
| `phil_commerce_stripe.http` | The phil/safe-http client of the API, reset between two requests of a worker |
| `Phil\CommerceStripeBundle\Infrastructure\Payment\StripePaymentGateway` | The gateway, with `online.enabled` |
| `Phil\CommerceStripeBundle\Infrastructure\Payment\StripeSavedMethods` | Saves cards for charges without the buyer, with `online.enabled` |
| `Phil\CommerceStripeBundle\Infrastructure\Terminal\StripeTerminal` | The terminal adapter, with `terminal.enabled` |
