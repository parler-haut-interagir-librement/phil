<!-- phil-dev source-sha256=de0abd1b73990879eefaa95375259794e227643903dfdaf492892b43fd995ded -->
# Référence

| Type | Rôle |
|---|---|
| `PhilCommercePaypalBundle` | Le bundle et sa configuration `phil_commerce_paypal`. |
| `Infrastructure\Payment\PayPalPaymentGateway` | Le `CapturingGateway` et `DeclaresCapabilities` de phil/commerce-bundle ; `complete()` pour la page de retour. |
| `Infrastructure\Payment\PayPalOrders` | Compléter une commande approuvée, trouver son autorisation ou sa capture, la commande d'une capture. |
| `Infrastructure\Payment\ReturnPages` | Les pages de retour et d'abandon, la description et la marque que montre PayPal. |
| `Infrastructure\PayPal\PayPalApi` | L'API REST de PayPal par phil/safe-http, avec son jeton OAuth 2.0. |
| `Infrastructure\PayPal\PayPalEnvironment` | `Sandbox` ou `Live`, et leurs hôtes. |
| `Infrastructure\PayPal\WebhookVerification` | Les en-têtes de transmission vérifiés, et l'événement vérifié par PayPal. |
| `Infrastructure\PayPal\PayPalEvent` | Un événement de webhook : son identifiant, son type et sa ressource. |
| `Infrastructure\PayPal\PayPalNotifications` | Les événements lus, et ce que chacun dit être arrivé à quelle commande. |
| `Infrastructure\PayPal\PayPalReading` | Un événement interprété, ou ignoré. |
| `Infrastructure\PayPal\PayPalAmount` | Les montants comme PayPal les écrit. |
| `Infrastructure\PayPal\PayPalObject`, `PayPalIds` | Le JSON de PayPal lu champ par champ, et ses identifiants. |
| `Infrastructure\PayPal\Exception\PayPalException` | Chaque exception d'un appel : `PayPalUnreachable`, `PayPalRequestFailed`. |

Chaque type est sous `Phil\CommercePaypalBundle\`.
