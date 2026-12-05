<!-- phil-dev source-sha256=a2fcbe3d751ff5daf385a7f8060a95fc54ab3b242e3c2c0e923df56c2419bd2f -->
<!-- phil-dev source-sha256=0000 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Appeler Stripe par un autre transport | Réglez `http_client` sur un service de client HTTP de Symfony ; phil/safe-http l'enveloppe toujours |
| Journaliser ailleurs | Configurez le canal `payment` de Monolog, sur lequel `StripeApi` journalise |
| Prendre un autre mode de paiement en ligne | Ajoutez le type de mode de paiement de Stripe à `online.methods` |
| Utiliser une page Checkout hébergée | Activez `online.checkout`, avec ses pages |
| Piloter les lecteurs de plusieurs comptes Stripe | Enregistrez un autre `StripeTerminal`, avec son propre `StripeApi`, son nom et ses secrets, étiqueté `phil_commerce_pos.payment_terminal` |
| Demander à Stripe ce que le bundle ne demande pas | Injectez `StripeApi` et appelez `post()` ou `get()` : la même clé, la même version, les mêmes limites et les mêmes journaux |
| Lire les événements de Stripe à une autre fin | Construisez `StripeNotifications` avec le `WebhookSignature` du point de terminaison, et lisez les types dont vous avez besoin |

## Un deuxième compte

```yaml
services:
    app.backstore_stripe.http:
        class: Phil\SafeHttp\SafeHttpClient
        arguments: [null, !service { class: Phil\SafeHttp\Limits, factory: ['Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi', 'limits'] }]
        tags: [{ name: kernel.reset, method: reset }]

    app.backstore_stripe.api:
        class: Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi
        arguments: ['@app.backstore_stripe.http', '%env(BACKSTORE_STRIPE_SECRET_KEY)%']

    app.backstore_stripe.terminal:
        class: Phil\CommerceStripeBundle\Infrastructure\Terminal\StripeTerminal
        arguments:
            - '@app.backstore_stripe.api'
            - !service
                class: Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeNotifications
                arguments:
                    - !service
                        class: Phil\CommerceStripeBundle\Infrastructure\Stripe\WebhookSignature
                        arguments: [['%env(BACKSTORE_STRIPE_WEBHOOK_SECRET)%'], '@clock']
                    - '@app.backstore_stripe.api'
            - stripe_backstore
        tags: [phil_commerce_pos.payment_terminal]
```

Les terminaux de ce compte donnent alors le nom d'adaptateur `stripe_backstore`.

## Ce qui reste fermé

Les événements lus, leur sens et les vérifications d'une notification appartiennent au bundle : ils suivent ce que
phil/commerce-bundle et phil/commerce-pos-bundle attendent d'une notification. Les classes sont `final`.
