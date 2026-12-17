<!-- phil-dev source-sha256=c6010cecc15e45ddee4c206edec270e7de5c9275b4b2c158439627ecef2b025a -->
# Points d'extension

| Service | Ce qu'une application en fait |
|---|---|
| `Phil\CommercePaypalBundle\Infrastructure\Payment\PayPalPaymentGateway` | Appelle `complete()` depuis sa page de retour ; le décore, étiqueté `phil_commerce.payment_gateway`, pour ajouter à une commande. |
| `Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalApi` | Appelle d'autres opérations de l'API REST de PayPal avec le même jeton, le même hôte et les mêmes limites. |
| `phil_commerce_paypal.http` | Le client phil/safe-http des requêtes ; son propre client est donné par `http_client`. |

Les notifications de la passerelle arrivent à `Payments::notify()` de phil/commerce-bundle, dont une application écoute
les événements.
