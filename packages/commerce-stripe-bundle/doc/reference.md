# Reference

Every public type of the package, with its role.

| Type | Kind | Role |
|---|---|---|
| `Phil\CommerceStripeBundle\PhilCommerceStripeBundle` | `final class` | The bundle: its configuration `phil_commerce_stripe` and its services. |
| `Infrastructure\Payment\StripePaymentGateway` | `final readonly class`, `CapturingGateway`, `OffSessionGateway`, `DeclaresCapabilities` | The gateway of phil/commerce-bundle: PaymentIntent or Checkout Session, capture later, charge without the buyer, refunds, notifications, its capabilities. |
| `Infrastructure\Payment\StripeSavedMethods` | `final readonly class` | Saves a card for off-session charges: `customer()`, `setUp()`, `saved()`. |
| `Infrastructure\Payment\CheckoutPages` | `final readonly class` | The pages of a hosted Checkout and the name it shows. |
| `Infrastructure\Terminal\StripeTerminal` | `final readonly class`, `PaymentTerminal` | The adapter of phil/commerce-pos-bundle for server-driven Stripe Terminal readers. |
| `Infrastructure\Stripe\StripeApi` | `final readonly class` | Stripe's REST API over phil/safe-http: `post()`, `get()`, `livemode()`, `apiVersion()`, `limits()`. |
| `Infrastructure\Stripe\StripeObject` | `final readonly class` | An object of the API, read field by field. |
| `Infrastructure\Stripe\StripeIds` | `final readonly class` | The ids of Stripe's objects, checked. |
| `Infrastructure\Stripe\StripeAmount` | `final readonly class` | Amounts as Stripe writes them; the currencies refused. |
| `Infrastructure\Stripe\WebhookSignature` | `final readonly class` | The `Stripe-Signature` check: HMAC-SHA256, tolerance, several secrets. |
| `Infrastructure\Stripe\StripeEvent` | `final readonly class` | An event of a webhook: id, type, mode, object. |
| `Infrastructure\Stripe\StripeNotifications` | `final readonly class` | Verifies, reads and interprets the events a side asks for; any other verified event is ignored. |
| `Infrastructure\Stripe\StripeReading` | `final readonly class` | A verified event once read; `ignored()` and `isIgnored()` for an event the side does not act on. |
| `Infrastructure\Stripe\Exception\StripeException` | interface | Every exception of a call to Stripe. |
| `Infrastructure\Stripe\Exception\StripeRequestFailed` | `final class` | Stripe refused the request, or answered something else: status, type, code, request id. |
| `Infrastructure\Stripe\Exception\StripeUnreachable` | `final class` | Stripe did not answer within the limits. |
| `Infrastructure\DependencyInjection\StripeServices` | `final readonly class` | The services, from the configuration. |

## Services and tags

| Service | Tag |
|---|---|
| `Infrastructure\Stripe\StripeApi` | `monolog.logger` (channel `payment`) |
| `phil_commerce_stripe.http` | `kernel.reset` |
| `Infrastructure\Payment\StripePaymentGateway` | `phil_commerce.payment_gateway` |
| `Infrastructure\Payment\StripeSavedMethods` | none |
| `Infrastructure\Terminal\StripeTerminal` | `phil_commerce_pos.payment_terminal` |
