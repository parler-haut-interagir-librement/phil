<!-- phil-dev source-sha256=3550df949eaca464e20dcd6ef9f5d2120b05afeeae6682d6fde1a86c1fd935dd -->
<!-- phil-dev source-sha256=0000 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Genre | Rôle |
|---|---|---|
| `Phil\CommerceStripeBundle\PhilCommerceStripeBundle` | `final class` | Le bundle : sa configuration `phil_commerce_stripe` et ses services. |
| `Infrastructure\Payment\StripePaymentGateway` | `final readonly class`, `CapturingGateway`, `OffSessionGateway`, `DeclaresCapabilities` | La passerelle de phil/commerce-bundle : PaymentIntent ou Checkout Session, capture plus tard, prélèvement sans l'acheteur, remboursements, notifications, ses capacités. |
| `Infrastructure\Payment\StripeSavedMethods` | `final readonly class` | Enregistre une carte pour les prélèvements hors session : `customer()`, `setUp()`, `saved()`. |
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
| `Infrastructure\Payment\StripeSavedMethods` | aucune |
| `Infrastructure\Terminal\StripeTerminal` | `phil_commerce_pos.payment_terminal` |
