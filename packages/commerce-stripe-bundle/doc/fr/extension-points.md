<!-- phil-dev source-sha256=18e1f5636c35b8773cebc75ba5379f91007ae09eabfa46c0b3530abf8f564af1 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Appeler Stripe par un autre transport | Réglez `http_client` sur un service de client HTTP de Symfony ; phil/safe-http l'enveloppe toujours |
| Journaliser ailleurs | Configurez le canal `payment` de Monolog, sur lequel `StripeApi` journalise |
| Prendre un autre mode de paiement en ligne | Ajoutez le type de mode de paiement de Stripe à `online.methods` |
| Utiliser une page Checkout hébergée | Activez `online.checkout`, avec ses pages |
| Demander à Stripe ce que le bundle ne demande pas | Injectez `StripeApi` et appelez `post()` ou `get()` : la même clé, la même version, les mêmes limites et les mêmes journaux |
| Lire les événements de Stripe à une autre fin | Construisez `StripeNotifications` avec le `WebhookSignature` du point de terminaison, et lisez les types dont vous avez besoin |

## Ce qui reste fermé

Le bundle prend un seul compte Stripe par application, pour les paiements en ligne comme pour ceux des lecteurs.

Les événements lus, leur sens et les vérifications d'une notification appartiennent au bundle : ils suivent ce que
phil/commerce-bundle et phil/commerce-pos-bundle attendent d'une notification. Les classes sont `final`.
