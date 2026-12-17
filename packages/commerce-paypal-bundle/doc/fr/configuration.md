<!-- phil-dev source-sha256=630aa11996463a92957239c649a99074d4313ad96e2e23372aae47bbf6e7b538 -->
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

| Option | Par défaut | Sens |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle. |
| `client_id` | requis | L'identifiant client de l'app REST, tiré des secrets de Symfony. |
| `client_secret` | requis | Le secret de l'app REST, tiré des secrets de Symfony. |
| `environment` | `sandbox` | `sandbox` pour le bac à sable de PayPal et ses comptes fictifs, `live` pour de l'argent réel. |
| `webhook_id` | requis | L'identifiant que PayPal a donné au webhook de l'app, qui vérifie ses livraisons. |
| `methods` | `['paypal']` | Les noms de méthode de paiement auxquels la passerelle répond, comme les paiements nomment leur méthode. |
| `manual_capture` | `false` | Si une commande approuvée est seulement autorisée, pour que `Payments::capture()` en prenne une partie ou le tout plus tard. |
| `return_url` | requis | Où PayPal renvoie l'acheteur une fois qu'il a approuvé ; `{order}` est le numéro de commande. Une adresse `https` absolue. |
| `cancel_url` | requis | Où PayPal renvoie l'acheteur sans payer ; `{order}` est le numéro de commande. |
| `description` | `Order {order}` | Ce que la page de PayPal dit que l'acheteur paie, coupé à 127 caractères. |
| `brand_name` | aucun | Le nom de la boutique que montre la page de PayPal ; celui du compte PayPal par défaut. |
| `http_client` | aucun | L'identifiant de service du client HTTP par lequel PayPal est appelé, enveloppé par phil/safe-http. |
| `clock` | `clock` | L'horloge PSR-20 qui fait vieillir le jeton d'accès. |

L'identifiant client et le secret font de 16 à 128 lettres, chiffres, `_` ou `-` ; l'identifiant du webhook est un
identifiant PayPal. Une valeur d'une autre forme empêche le conteneur de se construire, plutôt qu'un paiement de
commencer.
