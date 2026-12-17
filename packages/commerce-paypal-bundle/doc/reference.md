# Reference

| Type | Role |
|---|---|
| `PhilCommercePaypalBundle` | The bundle and its configuration `phil_commerce_paypal`. |
| `Infrastructure\Payment\PayPalPaymentGateway` | The `CapturingGateway` and `DeclaresCapabilities` of phil/commerce-bundle; `complete()` for the return page. |
| `Infrastructure\Payment\PayPalOrders` | Completing an approved order, finding its authorization or capture, the order of a capture. |
| `Infrastructure\Payment\ReturnPages` | The return and cancel pages, the description and the brand PayPal shows. |
| `Infrastructure\PayPal\PayPalApi` | PayPal's REST API over phil/safe-http, with its OAuth 2.0 token. |
| `Infrastructure\PayPal\PayPalEnvironment` | `Sandbox` or `Live`, and their hosts. |
| `Infrastructure\PayPal\WebhookVerification` | The transmission headers checked, and the event verified by PayPal. |
| `Infrastructure\PayPal\PayPalEvent` | A webhook event: its id, its type and its resource. |
| `Infrastructure\PayPal\PayPalNotifications` | The events read, and what each one says happened to which order. |
| `Infrastructure\PayPal\PayPalReading` | An event interpreted, or ignored. |
| `Infrastructure\PayPal\PayPalAmount` | Amounts as PayPal writes them. |
| `Infrastructure\PayPal\PayPalObject`, `PayPalIds` | PayPal's JSON read field by field, and its ids. |
| `Infrastructure\PayPal\Exception\PayPalException` | Every exception of a call: `PayPalUnreachable`, `PayPalRequestFailed`. |

Every type is under `Phil\CommercePaypalBundle\`.
