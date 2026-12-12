<!-- phil-dev source-sha256=9f7e656fda60b69785cf1e4630cc6b66eb5efbd9cac433b2722693e14a190cdc -->
<!-- phil-dev source-sha256=0000 -->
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

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `secret_key` | obligatoire | La clé secrète (`sk_…`) ou la clé restreinte (`rk_…`) du compte ; son mode, test ou production, est celui des événements lus. |
| `api_version` | `2025-03-31.basil` | La version de l'API de Stripe envoyée dans `Stripe-Version`. Créez les points de terminaison de webhook à la même version, puisque Stripe écrit leurs événements à celle-ci ([webhooks.md](webhooks.md)). Les requêtes portent `payment_method_types`, que Stripe refuse à partir de `2026-09-30.endive` : gardez une version antérieure. |
| `webhook_tolerance` | `300` | Les secondes, de 1 à 3600, dont l'horodatage d'un webhook peut s'écarter de l'horloge. |
| `http_client` | `null` | Un service de client HTTP de Symfony avec lequel Stripe est appelé ; phil/safe-http l'enveloppe. Son propre client par défaut. |
| `clock` | `clock` | L'horloge PSR-20 contre laquelle les horodatages sont vérifiés. |
| `online.enabled` | `true` | Enregistre la passerelle de phil/commerce-bundle, étiquetée `phil_commerce.payment_gateway`. |
| `online.methods` | `['card']` | Les modes de paiement dont la passerelle répond : les types de mode de paiement de Stripe, comme `card`, `link` ou `acss_debit`. |
| `online.webhook_secrets` | `[]` | Les secrets de signature du point de terminaison en ligne, `whsec_…` : un seul, ou deux pendant qu'il est renouvelé ; une valeur vide ou nulle est écartée. |
| `online.manual_capture` | `false` | Un PaymentIntent qui ne fait qu'autoriser, pour que `Payments::capture()` en prenne une partie ou la totalité plus tard ([online.md](online.md#capturer-plus-tard)) ; pas avec `online.checkout`. |
| `online.checkout.enabled` | `false` | Une page Checkout hébergée au lieu d'un PaymentIntent que la page confirme. |
| `online.checkout.success_url` | `null` | Obligatoire avec Checkout : où va l'acheteur une fois payé, une adresse `https` ; `{order}` est le numéro de commande, `{CHECKOUT_SESSION_ID}` est laissé à Stripe. |
| `online.checkout.cancel_url` | `null` | Obligatoire avec Checkout : où l'acheteur revient sans payer ; `{order}` est le numéro de commande. |
| `online.checkout.product_name` | `Order {order}` | Ce que la page Checkout montre à l'acheteur comme objet du paiement, de 1 à 200 caractères imprimables. |
| `terminal.enabled` | `false` | Enregistre l'adaptateur de phil/commerce-pos-bundle, étiqueté `phil_commerce_pos.payment_terminal`. |
| `terminal.name` | `stripe` | Le nom d'adaptateur que donnent les terminaux de la caisse. |
| `terminal.payment_method_types` | `['card_present']` | Les types de carte présente que prennent les lecteurs : `card_present`, et `interac_present` au Canada. |
| `terminal.webhook_secrets` | `[]` | Les secrets de signature du point de terminaison des lecteurs. |

Un webhook est vérifié avec un à quatre secrets : un côté activé sans aucun échoue à la construction de son service.

## Services

| Service | Ce que c'est |
|---|---|
| `Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi` | L'API REST de Stripe, sur le canal de journal `payment` |
| `phil_commerce_stripe.http` | Le client phil/safe-http de l'API, réinitialisé entre deux requêtes d'un worker |
| `Phil\CommerceStripeBundle\Infrastructure\Payment\StripePaymentGateway` | La passerelle, avec `online.enabled` |
| `Phil\CommerceStripeBundle\Infrastructure\Payment\StripeSavedMethods` | Enregistre les cartes pour les prélèvements sans l'acheteur, avec `online.enabled` |
| `Phil\CommerceStripeBundle\Infrastructure\Terminal\StripeTerminal` | L'adaptateur de terminal, avec `terminal.enabled` |
