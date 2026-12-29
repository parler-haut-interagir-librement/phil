<!-- phil-dev source-sha256=78e85fcf0fca6ffb5aeadaa6dda0e86618907a6c4258ed09aa03d2e9092f3b36 -->
<!-- phil-dev source-sha256=0000 -->
# Webhooks

Stripe informe l'application de ce qui est arrivé à un paiement par ses webhooks. Le bundle vérifie chacun, ne lit que
les événements dont il a besoin, et remet à phil/commerce-bundle ou à phil/commerce-pos-bundle une
`PaymentNotification` ; les bundles l'appliquent une seule fois, quel que soit le nombre de fois que Stripe l'envoie.

## Les points de terminaison à créer chez Stripe

Créez un point de terminaison par côté, à la version d'API de `api_version`. Le tableau de bord, sous Developers ›
Webhooks, ne crée un point de terminaison qu'à la dernière version ; à toute autre version, comme la `2025-03-31.basil`
par défaut, créez-le par l'API ou la CLI de Stripe, avec son paramètre `api_version`. Un point de terminaison garde la
version à laquelle il a été créé : pour la changer, créez-en un nouveau et retirez l'ancien.

Abonnez chaque point de terminaison aux seuls événements de son tableau :

| Côté | Adresse | Événements |
|---|---|---|
| En ligne, PaymentIntent | `https://shop.example/commerce/webhooks/card` | `payment_intent.processing`, `payment_intent.amount_capturable_updated`, `payment_intent.succeeded`, `payment_intent.canceled`, `payment_intent.payment_failed`, `refund.created`, `refund.updated`, `charge.dispute.created`, `charge.dispute.closed` |
| En ligne, Checkout | `https://shop.example/commerce/webhooks/card` | `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `checkout.session.expired`, `refund.created`, `refund.updated`, `charge.dispute.created`, `charge.dispute.closed` |
| Lecteurs | `https://shop.example/register/terminal-notifications` | `payment_intent.processing`, `payment_intent.succeeded`, `payment_intent.canceled`, `refund.created`, `refund.updated`, `charge.dispute.created`, `charge.dispute.closed` |

Chaque point de terminaison a son propre secret de signature, `whsec_…` : mettez-le dans les secrets de Symfony et dans
les `webhook_secrets` du côté. Stripe écrit les événements d'un point de terminaison à la version d'API à laquelle il a
été créé ; un point de terminaison d'une autre version peut envoyer des objets que le bundle ne lit pas.

## Ce que fait chaque événement

| Événement | Notification |
|---|---|
| `payment_intent.processing` | en traitement |
| `payment_intent.amount_capturable_updated` | autorisé |
| `payment_intent.succeeded` | saisi, pour son `amount_received` : moins que le montant une fois qu'une capture en a pris une partie |
| `payment_intent.canceled` | annulé |
| `payment_intent.payment_failed` | échoué, pour un prélèvement sans l'acheteur (métadonnée `phil_off_session`) ; ignoré sinon |
| `checkout.session.completed` | saisi lorsque payé ; en traitement tant qu'un paiement asynchrone est en route |
| `checkout.session.async_payment_succeeded` | saisi |
| `checkout.session.async_payment_failed` | échoué |
| `checkout.session.expired` | annulé |
| `refund.created`, `refund.updated` | remboursé, du montant du remboursement, une fois le remboursement réussi ; ignoré avant |
| `charge.dispute.created` | litige ouvert |
| `charge.dispute.closed` | litige gagné — ou fermé comme avertissement, une demande de renseignements qui n'est pas devenue une rétrofacturation — ou perdu |

L'identifiant de la notification est celui de l'événement, de sorte qu'un événement envoyé deux fois s'applique une
seule fois. Celui d'un remboursement est l'identifiant propre du remboursement : Stripe peut annoncer un remboursement
par `refund.created` puis de nouveau par `refund.updated`, et il est compté une seule fois.

L'essai raté d'un acheteur, `payment_intent.payment_failed` sans `phil_off_session`, est ignoré : il peut essayer une
autre carte sur le même PaymentIntent, qui réussit alors ou est annulé. Un prélèvement sans l'acheteur n'a personne
pour essayer de nouveau : son échec fait échouer le paiement. Un paiement jamais réglé est abandonné par `Payments::abandonStale()` de
phil/commerce-bundle.

Tout autre événement vérifié est ignoré : un événement d'un type hors du tableau du côté, un remboursement pas encore
réussi, un événement concernant un paiement de l'autre côté, un remboursement ou un litige d'un PaymentIntent qu'aucune
Checkout Session de la passerelle ne contient. L'adaptateur le lit comme `PaymentNotification::ignored()`, avec
l'identifiant et le type de l'événement ; la route de phil/commerce-bundle répond `204` et ne journalise que
l'identifiant et le type, et Stripe cesse de l'envoyer, là où un `400` le ferait réessayer pendant trois jours.

## Comment une notification est vérifiée

1. **La signature.** L'en-tête `Stripe-Signature` contient un horodatage `t` et une ou plusieurs signatures `v1` :
   chacune est un HMAC-SHA256, en hexadécimal, de `<t>.<body>` sous le secret du point de terminaison. Le corps est
   vérifié octet par octet tel qu'il est arrivé, avant que quoi que ce soit le lise, et chaque signature est comparée à
   chaque secret configuré en temps constant.
2. **Le temps.** Un horodatage à plus de `webhook_tolerance` secondes avant ou après l'horloge est refusé : une
   notification enregistrée ne peut être renvoyée plus tard.
3. **Le mode.** Un événement de test qui atteint le point de terminaison d'une clé de production, ou l'inverse, est
   refusé.
4. **Le type.** Seuls les événements du tableau du côté sont lus ; tout autre est ignoré.
5. **L'objet.** L'objet de l'événement doit être ce que dit son type, avec des identifiants de Stripe du genre attendu ;
   un remboursement pas encore réussi est ignoré, et un remboursement réussi doit porter un montant positif dans une
   devise connue.
6. **Le paiement.** En ligne, la notification nomme le PaymentIntent ou la Checkout Session ; à la caisse, l'identifiant
   du paiement que le PaymentIntent porte dans ses métadonnées. Un remboursement ou un litige qui ne nomme ni l'un ni
   l'autre — fait depuis le tableau de bord — est retracé par une requête à Stripe : la Checkout Session qui contient le
   PaymentIntent, ou les métadonnées du PaymentIntent. Un événement qui ne nomme aucun paiement du côté est ignoré.

Une notification refusée à n'importe quelle étape lève `InvalidNotification`, et la route répond `400`. La signature,
le temps et le mode ne sont jamais ignorés : un événement forgé, rejoué ou mal dirigé est toujours refusé. Une requête à
Stripe qui échoue à l'étape 6 lève une `StripeException`, la route échoue, et Stripe renvoie la notification plus tard.

## Plusieurs modes

phil/commerce-bundle lit une notification à la route de son mode : `/commerce/webhooks/card` lit les paiements de
`card`. Chaque point de terminaison chez Stripe envoie tous les événements auxquels il est abonné, quel que soit le mode
du paiement, de sorte qu'un point de terminaison par mode reçoit aussi les événements des autres ; la route répond `404`
pour un paiement qu'elle ne connaît pas, et Stripe réessaie un tel événement pendant trois jours au plus. Gardez un seul
mode lorsque c'est possible : le bundle prend un seul compte Stripe par application.

## En ligne et lecteurs sur un même compte

Un événement concernant un paiement de l'autre côté — un PaymentIntent de lecteur sur le point de terminaison en ligne,
un PaymentIntent en ligne sur celui des lecteurs — est ignoré par sa métadonnée `phil_channel`, ou parce qu'aucun
paiement du côté ne le contient : la route l'accuse et Stripe ne le réessaie pas. Abonner chaque point de
terminaison à son seul tableau limite ces cas aux événements de PaymentIntent et de remboursement que les deux côtés
partagent.

## Renouveler un secret

Renouvelez le secret du point de terminaison dans le tableau de bord, en gardant l'ancien valide quelque temps : durant
ce temps, Stripe signe avec les deux. Ajoutez le nouveau secret à `webhook_secrets` avant que l'ancien n'expire, puis
retirez l'ancien :

```yaml
phil_commerce_stripe:
    online:
        webhook_secrets:
            - '%env(STRIPE_WEBHOOK_SECRET)%'
            - '%env(default::STRIPE_WEBHOOK_SECRET_NEXT)%'
```

Une valeur vide ou nulle, une variable d'environnement laissée non définie avec `default::`, est écartée.
