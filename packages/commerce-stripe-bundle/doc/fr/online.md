<!-- phil-dev source-sha256=bc516cac0cef3fe184d8c698b92f68107891c3501a93433da063fe4c189a4b51 -->
<!-- phil-dev source-sha256=0000 -->
# Paiements en ligne

`StripePaymentGateway` est la `CapturingGateway` de phil/commerce-bundle pour Stripe. `Payments::start()` crée le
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

## Capturer plus tard

Avec `online.manual_capture`, le PaymentIntent ne fait qu'autoriser : il est créé avec `capture_method=manual`, et le
paiement devient `Authorized` quand la notification `payment_intent.amount_capturable_updated` de Stripe le dit. Une
fois la commande emballée ou expédiée, `Payments::capture()` en capture une partie ou la totalité :

```yaml
phil_commerce_stripe:
    online:
        manual_capture: true
```

```php
$payments->capture($payment, Money::of(4_250, Currency::of('CAD')));
```

| Requête | Valeur |
|---|---|
| `POST /v1/payment_intents/<id>/capture` | Le PaymentIntent du paiement |
| `amount_to_capture` | Le montant capturé, au plus le montant autorisé |
| En-tête `Idempotency-Key` | `phil-capture-<payment id>` : Stripe ne capture un PaymentIntent qu'une fois, et une capture redemandée après un délai dépassé reçoit la même réponse |

Stripe libère le reste de l'autorisation en faveur de l'acheteur. Sa notification `payment_intent.succeeded` porte le
montant reçu, que la passerelle lit comme le montant capturé : le paiement est complété pour ce montant, et le reste
redevient à payer sur la commande. Stripe garde l'autorisation d'une carte environ sept jours, après quoi il l'annule,
et `payment_intent.canceled` annule le paiement. Une page Checkout hébergée capture aussitôt : `manual_capture` avec
`checkout` échoue à la construction du conteneur.

## Prélever une carte enregistrée sans l'acheteur

Le solde d'une campagne, un versement : l'acheteur a enregistré une carte une fois, et accepté d'être prélevé plus tard
sans être là. `StripeSavedMethods`, enregistré avec la passerelle en ligne, l'enregistre en trois étapes :

```php
$customer = $savedMethods->customer($buyer->id);              // once per buyer: cus_…, to keep
[$setupIntent, $clientSecret] = $savedMethods->setUp($customer, 'card', $consent->id);
// The page confirms the SetupIntent with the Payment Element and $clientSecret, stating what will be charged.
$saved = $savedMethods->saved($setupIntent);                  // a SavedPaymentMethod once it succeeded, null before
```

`customer()` donne à Stripe la référence propre à l'application pour l'acheteur dans la métadonnée `phil_customer`, et
rien d'autre ; elle refuse un courriel ou tout ce qui n'est pas 1 à 64 lettres, chiffres, `_`, `.`, `:` ou `-`. Puis
`OffSessionCharges::charge($order->number, $saved, $key, $now)` de phil/commerce-bundle la prélève :

| Requête | Valeur |
|---|---|
| `POST /v1/payment_intents` | `customer`, `payment_method`, `off_session=true`, `confirm=true`, et `capture_method=manual` avec `online.manual_capture` |
| `metadata` | `phil_payment`, `phil_order`, `phil_channel` et `phil_off_session=true` |
| En-tête `Idempotency-Key` | `phil-payment-<id du paiement>` : Stripe prélève ce paiement une seule fois |

**Une carte que la banque refuse, ou qui demande à l'acheteur de s'authentifier**, reçoit de Stripe un 402 et le
PaymentIntent qu'il a créé : le paiement est nommé par lui, et son `payment_intent.payment_failed` fait échouer le
paiement, ce qui libère sa part de la commande. L'application demande alors à l'acheteur de revenir payer. Un refus
sans PaymentIntent — un client inconnu — ne prend rien : le paiement revient échoué aussitôt.

**Après tout autre échec, dont `StripeUnreachable`, rappelez `charge()` avec la même clé**, ou `finish()` : Stripe a
peut-être débité la carte. La passerelle liste d'abord les PaymentIntent du client (`GET
/v1/payment_intents?customer=…`), et prend celui dont la métadonnée `phil_payment` est le paiement ; elle ne prélève,
sous la même `Idempotency-Key`, que s'il n'y en a pas. Stripe oublie une clé après 24 heures, jamais un PaymentIntent.
Le `payment_intent.succeeded` d'un prélèvement dont la réponse s'est perdue termine aussi son paiement, par la même
métadonnée.

Un Checkout hébergé lit les notifications des sessions, pas des PaymentIntent : avec `checkout`, la passerelle ne
déclare pas le prélèvement, et `Payments` le refuse.

## Ce que déclare la passerelle

`StripePaymentGateway` implémente `DeclaresCapabilities` selon sa configuration :

| Configuration | Capacités |
|---|---|
| Toute | `Refund`, `PartialRefund` |
| `online.manual_capture` | `DelayedCapture`, `PartialCapture` |
| Sans `checkout` | `OffSessionCharge` |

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
| `InvalidArgumentException` | Un paiement en `ISK` ou `UGX`, un remboursement ou une capture dans une autre devise, une référence de l'autre mode, une capture manuelle avec une page Checkout hébergée |
| `LogicException` | Un remboursement ou une capture d'un paiement que Stripe n'a jamais pris |
| `Stripe\Exception\StripeRequestFailed` | Stripe a refusé la requête — une carte refusée, une clé d'idempotence réutilisée avec d'autres paramètres — ou répondu autre chose ; son statut, son type, son code et l'identifiant de la requête |
| `Stripe\Exception\StripeUnreachable` | Stripe n'a pas répondu en 30 secondes de silence ou en une minute au total ; on ne sait pas si la requête a été appliquée. Un remboursement ou une capture redemandés dans les 24 heures gardent leur clé et sont faits une fois ; un prélèvement sans l'acheteur aussi, redemandé avec sa clé ou repris par `finish()` |
