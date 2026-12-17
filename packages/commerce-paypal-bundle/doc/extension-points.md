# Extension points

| Service | What an application does with it |
|---|---|
| `Phil\CommercePaypalBundle\Infrastructure\Payment\PayPalPaymentGateway` | Calls `complete()` from its return page; decorates it, tagged `phil_commerce.payment_gateway`, to add to an order. |
| `Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalApi` | Calls other operations of PayPal's REST API with the same token, host and limits. |
| `phil_commerce_paypal.http` | The phil/safe-http client of the requests; its own client is given by `http_client`. |

The gateway's notifications reach phil/commerce-bundle's `Payments::notify()`, whose events an application listens to.
