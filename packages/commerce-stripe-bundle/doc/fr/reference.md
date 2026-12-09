<!-- phil-dev source-sha256=3dac73a02b1b645691e3423c63b32fcd1f1f8cc332ae962274fe22229dbc53b5 -->
<!-- phil-dev source-sha256=0000 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Genre | Rôle |
|---|---|---|
| `Phil\CommerceStripeBundle\PhilCommerceStripeBundle` | `final class` | Le bundle : sa configuration `phil_commerce_stripe` et ses services. |
| `Infrastructure\Payment\StripePaymentGateway` | `final readonly class`, `CapturingGateway` | La passerelle de phil/commerce-bundle : PaymentIntent ou Checkout Session, capture plus tard, remboursements, notifications. |
| `Infrastructure\Payment\CheckoutPages` | `final readonly class` | Les pages d'un Checkout hébergé et le nom qu'il affiche. |
| `Infrastructure\Terminal\StripeTerminal` | `final readonly class`, `PaymentTerminal` | L'adaptateur de phil/commerce-pos-bundle pour les lecteurs Stripe Terminal pilotés depuis le serveur. |
| `Infrastructure\Stripe\StripeApi` | `final readonly class` | L'API REST de Stripe par phil/safe-http : `post()`, `get()`, `livemode()`, `apiVersion()`, `limits()`. |
| `Infrastructure\Stripe\StripeObject` | `final readonly class` | Un objet de l'API, lu champ par champ. |
| `Infrastructure\Stripe\StripeIds` | `final readonly class` | Les identifiants des objets de Stripe, vérifiés. |
| `Infrastructure\Stripe\StripeAmount` | `final readonly class` | Les montants tels que Stripe les écrit ; les devises refusées. |
| `Infrastructure\Stripe\WebhookSignature` | `final readonly class` | La vérification de `Stripe-Signature` : HMAC-SHA256, tolérance, plusieurs secrets. |
| `Infrastructure\Stripe\StripeEvent` | `final readonly class` | Un événement de webhook : identifiant, type, mode, objet. |
| `Infrastructure\Stripe\StripeNotifications` | `final readonly class` | Vérifie, lit et interprète les événements que demande un côté ; tout autre événement vérifié est ignoré. |
| `Infrastructure\Stripe\StripeReading` | `final readonly class` | Un événement vérifié, une fois lu ; `ignored()` et `isIgnored()` pour un événement dont le côté ne fait rien. |
| `Infrastructure\Stripe\Exception\StripeException` | interface | Chaque exception d'un appel à Stripe. |
| `Infrastructure\Stripe\Exception\StripeRequestFailed` | `final class` | Stripe a refusé la requête, ou répondu autre chose : statut, type, code, identifiant de requête. |
| `Infrastructure\Stripe\Exception\StripeUnreachable` | `final class` | Stripe n'a pas répondu dans les limites. |
| `Infrastructure\DependencyInjection\StripeServices` | `final readonly class` | Les services, à partir de la configuration. |

## Services et étiquettes

| Service | Étiquette |
|---|---|
| `Infrastructure\Stripe\StripeApi` | `monolog.logger` (canal `payment`) |
| `phil_commerce_stripe.http` | `kernel.reset` |
| `Infrastructure\Payment\StripePaymentGateway` | `phil_commerce.payment_gateway` |
| `Infrastructure\Terminal\StripeTerminal` | `phil_commerce_pos.payment_terminal` |
