<!-- phil-dev source-sha256=13493da7e2c77b9cc38367d30330264e241ca8c6ec401800d6314868bf054bb9 -->
# Webhooks

## Le webhook à créer

Dans le tableau de bord de développeur, l'app de l'environnement reçoit un webhook pour l'adresse de la route de
phil/commerce-bundle avec la méthode `paypal`, comme `https://shop.example/commerce/webhooks/paypal`, abonné à ces
événements :

- `CHECKOUT.ORDER.APPROVED`
- `PAYMENT.AUTHORIZATION.CREATED`
- `PAYMENT.AUTHORIZATION.VOIDED`
- `PAYMENT.CAPTURE.PENDING`
- `PAYMENT.CAPTURE.COMPLETED`
- `PAYMENT.CAPTURE.DENIED`
- `PAYMENT.CAPTURE.DECLINED`
- `PAYMENT.CAPTURE.REFUNDED`

Son identifiant va dans `webhook_id`. `PayPalNotifications::EVENTS` donne les mêmes événements.

## La vérification

Chaque livraison est vérifiée avant d'être lue : les cinq en-têtes de transmission — `PayPal-Auth-Algo`,
`PayPal-Cert-Url`, `PayPal-Transmission-Id`, `PayPal-Transmission-Sig`, `PayPal-Transmission-Time` — sont vérifiés
pour leur forme, l'adresse du certificat doit être celle de PayPal, et le corps doit être un événement ; puis on
demande à PayPal, avec l'identifiant du webhook et l'événement tel qu'il est arrivé, s'il l'a envoyé. Seul `SUCCESS`
l'admet.

Une livraison refusée reçoit `400`. PayPal injoignable ou en échec fait échouer le webhook, et PayPal renvoie
l'événement.

## Les événements lus

| Événement | Se lit comme |
|---|---|
| `CHECKOUT.ORDER.APPROVED` | La commande est complétée, puis en cours ; échouée quand PayPal refuse de la compléter |
| `PAYMENT.AUTHORIZATION.CREATED` | Autorisé |
| `PAYMENT.AUTHORIZATION.VOIDED` | Annulé |
| `PAYMENT.CAPTURE.PENDING` | En cours |
| `PAYMENT.CAPTURE.COMPLETED` | Capturé, pour le montant capturé |
| `PAYMENT.CAPTURE.DENIED`, `PAYMENT.CAPTURE.DECLINED` | Échoué |
| `PAYMENT.CAPTURE.REFUNDED` | Remboursé, pour le montant remboursé, une fois le remboursement complété |

Une autorisation ou une capture nomme sa commande dans `supplementary_data.related_ids.order_id`. Un remboursement
demandé par la passerelle la nomme dans son `custom_id` ; un remboursement fait dans le tableau de bord de PayPal nomme
sa capture, dont la passerelle demande la commande à PayPal.

Tout autre événement — un litige, une contrepassation, un événement d'un autre produit —, un remboursement non
complété et un événement dont la commande ne se lit pas sont accusés comme ignorés : phil/commerce-bundle répond `204`
et les journalise. Les litiges ne sont pas encore lus : un litige et son issue se suivent dans le centre de résolution
de PayPal.
