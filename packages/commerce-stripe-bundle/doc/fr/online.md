<!-- phil-dev source-sha256=bdb3ef6e926fe2748f9e9655f36f2e19b5e0e430ee843c382e68bb42b7f154dc -->
<!-- phil-dev source-sha256=0000 -->
# Paiements en ligne

`StripePaymentGateway` est le `PaymentGateway` de phil/commerce-bundle pour Stripe. `Payments::start()` crée le
paiement et le remet à la passerelle ; la passerelle demande à Stripe le montant du paiement et répond comment
l'acheteur poursuit.

## Les modes de paiement

Les noms de mode de phil/commerce-bundle sont les types de mode de paiement de Stripe. La passerelle répond pour ceux de
`online.methods`, et ne demande à Stripe que le mode du paiement :

```yaml
phil_commerce_stripe:
    online:
        methods: ['card', 'link']
```

Un paiement du mode `link` demande alors à Stripe un paiement Link, et phil/commerce-bundle lit ses notifications à
`/commerce/webhooks/link`. Un seul mode suffit d'ordinaire : `card` prend aussi les portefeuilles de cartes, Apple Pay
et Google Pay. Avec plusieurs, voir [webhooks.md](webhooks.md#plusieurs-modes).

## Un PaymentIntent

Par défaut, `start()` crée un PaymentIntent :

| Champ envoyé | Valeur |
|---|---|
| `amount`, `currency` | Le montant du paiement, dans la plus petite unité de la devise, et sa devise en minuscules |
| `payment_method_types[]` | Le mode du paiement |
| `metadata` | `phil_payment` (l'identifiant du paiement), `phil_order` (le numéro de commande) et `phil_channel` (`online`) |
| En-tête `Idempotency-Key` | `phil-payment-<payment id>` : un deuxième démarrage du même paiement donne le même PaymentIntent |

Elle répond un `PaymentStart` nommé par l'identifiant du PaymentIntent, avec son secret client, que la page remet au
Payment Element de Stripe pour confirmer le paiement. La page n'envoie jamais de montant : ce qui est prélevé est celui
du paiement.

## Une Checkout Session

Avec `online.checkout.enabled`, `start()` crée plutôt une Checkout Session hébergée en mode `payment` : une ligne du
montant du paiement, nommée par `product_name`, les mêmes métadonnées sur la session et sur son PaymentIntent,
l'identifiant du paiement comme `client_reference_id`, et les pages de retour. Elle répond un `PaymentStart` nommé par
l'identifiant de la session, avec la page où envoyer l'acheteur.

```yaml
phil_commerce_stripe:
    online:
        checkout:
            enabled: true
            success_url: 'https://shop.example/orders/{order}/paid?session={CHECKOUT_SESSION_ID}'
            cancel_url: 'https://shop.example/orders/{order}'
```

## Les montants

Stripe compte la plupart des devises dans les unités mineures de l'ISO 4217, ce qui est la façon dont phil/money les
compte. La couronne islandaise (`ISK`) et le shilling ougandais (`UGX`) sont comptés autrement par Stripe : un paiement
dans l'une ou l'autre est refusé avant toute requête, plutôt que prélevé cent fois trop peu ou trop.

## Les remboursements

`Payments::refund()` remet à la passerelle le paiement, le montant et une clé qui reste la même à chaque tentative d'un
même remboursement. La passerelle crée un remboursement Stripe du PaymentIntent du paiement — retrouvé à partir de la
session pour un paiement Checkout — avec cette clé dans l'en-tête `Idempotency-Key` : un remboursement redemandé après
un délai dépassé, une panne ou par un deuxième worker est fait une seule fois. Le remboursement porte `phil_payment`,
`phil_reference` et `phil_channel` dans ses métadonnées. Il est enregistré lorsque la notification `refund.created` ou
`refund.updated` de Stripe dit qu'il a réussi, non lorsqu'il est demandé.

## Les erreurs

| Exception | Quand |
|---|---|
| `InvalidArgumentException` | Un paiement en `ISK` ou `UGX`, un remboursement dans une autre devise, une référence de l'autre mode |
| `LogicException` | Un remboursement d'un paiement que Stripe n'a jamais pris |
| `Stripe\Exception\StripeRequestFailed` | Stripe a refusé la requête — une carte refusée, une clé d'idempotence réutilisée avec d'autres paramètres — ou répondu autre chose ; son statut, son type, son code et l'identifiant de la requête |
| `Stripe\Exception\StripeUnreachable` | Stripe n'a pas répondu en 30 secondes de silence ou en une minute au total ; on ne sait pas si la requête a été appliquée, et redemander avec la même clé est sans risque |
