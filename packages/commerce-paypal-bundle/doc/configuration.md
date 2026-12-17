# Configuration

```yaml
phil_commerce_paypal:
    enabled: true
    client_id: '%env(PAYPAL_CLIENT_ID)%'
    client_secret: '%env(PAYPAL_CLIENT_SECRET)%'
    environment: sandbox
    webhook_id: '%env(PAYPAL_WEBHOOK_ID)%'
    methods: ['paypal']
    manual_capture: false
    return_url: 'https://shop.example/orders/{order}/paid'
    cancel_url: 'https://shop.example/orders/{order}'
    description: 'Order {order}'
    brand_name: ~
    http_client: ~
    clock: clock
```

| Option | Default | Meaning |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services. |
| `client_id` | required | The client id of the REST app, from Symfony secrets. |
| `client_secret` | required | The secret of the REST app, from Symfony secrets. |
| `environment` | `sandbox` | `sandbox` for PayPal's sandbox and its made-up accounts, `live` for real money. |
| `webhook_id` | required | The id PayPal gave the webhook of the app, which verifies its deliveries. |
| `methods` | `['paypal']` | The payment method names the gateway answers for, as the payments name their method. |
| `manual_capture` | `false` | Whether an approved order is only authorized, for `Payments::capture()` to take part or all of it later. |
| `return_url` | required | Where PayPal sends the buyer once they approved; `{order}` is the order number. An absolute `https` address. |
| `cancel_url` | required | Where PayPal sends the buyer back without paying; `{order}` is the order number. |
| `description` | `Order {order}` | What PayPal's page says the buyer pays for, cut to 127 characters. |
| `brand_name` | none | The name of the shop PayPal's page shows; the PayPal account's own by default. |
| `http_client` | none | The service id of the HTTP client PayPal is called with, wrapped by phil/safe-http. |
| `clock` | `clock` | The PSR-20 clock that ages the access token. |

The client id and the secret are 16 to 128 letters, digits, `_` or `-`; the webhook id is a PayPal id. A value of
another shape stops the container from building, rather than a payment from starting.
