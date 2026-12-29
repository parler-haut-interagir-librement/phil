<!-- phil-dev source-sha256=8e11959c95ee0e06975bdad76e7311204d2fd1cb6397a137be3da46e5c44bb25 -->
# Abonnements

Un abonnement lie un abonné à une offre. **Chaque période est payée par une commande du noyau** : le module passe la
commande, l'application l'enregistre et prend son paiement par le noyau, puis dit à l'abonnement comment le paiement
s'est passé.

## États

| État | Accès | Atteint par |
|---|---|---|
| `Pending` | Non | L'abonnement à une offre payante sans essai |
| `Trialing` | Oui | L'abonnement à une offre avec essai |
| `Active` | Oui | L'abonnement à une offre gratuite ; une période payée |
| `PastDue` | Comme le disent les étapes de relance de son offre : toutes les fonctionnalités par défaut ([dunning.md](dunning.md)) | Le paiement d'un renouvellement a échoué, ou n'est jamais venu pendant `unpaid_after_days` ; il est retenté |
| `Ended` | Non | Annulé et sa période terminée ; la dernière tentative a échoué ; en souffrance depuis plus de `end_past_due_after_days` ; annulé alors qu'il était en attente ou en souffrance ; en attente depuis plus de `abandon_pending_after_days` |

## La boucle que tient l'application

```php
use Phil\CommerceSubscriptionBundle\Application\Subscriptions;
use Phil\CommerceSubscriptionBundle\Domain\Exception\SubscriptionRefused;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;

// When the subscriber subscribes
$subscription = $subscriptions->subscribe($accountId, 'pro', $clock->now());

// Once in a while, from a scheduled command
$refused = static fn (Subscription $subscription, SubscriptionRefused $refusal) => $logger->error($refusal->getMessage(), ['subscription' => $subscription->id]);

foreach ($subscriptions->sweep($clock->now(), $refused) as $due) {
    $order = $subscriptions->order($due, $orderNumbers->next(), $taxZoneOf($due->subscriber), $clock->now());
    $orders->add($order);                                  // the core's OrderRepository
    [$payment, $start] = $payments->start($order, 'card', $clock->now());
}
$entityManager->flush();

// When the core applied the payment's notification
$subscriptions->paid($subscription, $order->number, $clock->now());          // or
$subscriptions->paymentFailed($subscription, $order->number, $clock->now());
```

- **`sweep(at, refused, limit)`** met fin aux abonnements en attente plus vieux que
  `phil_commerce_subscription.abandon_pending_after_days` (7 par défaut) — inscrits et jamais payés —, met fin à ceux
  annulés à la fin d'une période maintenant terminée, abandonne les commandes
  [laissées sans paiement](#une-commande-laissée-sans-paiement), renouvelle les gratuits sans commande — y compris un essai dont
  l'abonné est passé à un palier gratuit —, et retourne ceux dont la période doit être commandée : ceux en attente qui
  n'attendent encore aucune commande, et les essais ou les périodes terminés.
  - Chaque sorte est lue par sa propre requête ; un abonnement en attente qui attend déjà son premier paiement n'est
    pas lu du tout tant qu'il n'est pas payé, qu'il n'échoue pas pour de bon ou qu'il n'est pas abandonné.
  - **Un abonnement que le balayage ne peut pas traiter n'arrête jamais les autres** : son `SubscriptionRefused` — son
    offre disparue, un état qu'il refuse — est passé à la fonction `refused`, si elle est donnée, et le balayage
    continue.
  - `limit` plafonne chacune des quatre sortes, pour un balayage exécuté par lots ; ce qui reste est lu à l'exécution
    suivante.
- **`order(subscription, number, taxZone, at)`** passe une commande du noyau avec une ligne `subscription:<id>` — la
  période suivante de cet abonnement à son palier de renouvellement, le palier choisi s'il y en a un — au prix actuel
  du palier, taxée par le noyau dans la zone donnée, et l'enregistre comme attendue. La ligne vend le palier même une
  fois retiré de la vente, et seulement tant que l'abonnement n'attend aucune commande. Un abonnement qui n'est pas dû
  est refusé avant que quoi que ce soit soit passé.
- **`paid(subscription, orderNumber, at)`** démarre la première période, ou ajoute la suivante ; un changement de
  palier prend effet. Le paiement d'une autre commande que celle attendue est refusé.
- **`paymentFailed(subscription, orderNumber, at)`** garde un abonnement en attente pour un autre essai ; un essai ou
  un renouvellement passe en souffrance, et se termine après `phil_commerce_subscription.payment_attempts` échecs (3
  par défaut), ou sur-le-champ quand l'abonné a annulé pendant que le paiement était en cours. Chaque nouvelle
  tentative est un nouveau paiement de la même commande, par le noyau.
- `Subscriptions` ne valide rien : l'application valide son unité de travail.

## Une commande laissée sans paiement

Un abonné qui quitte la page de paiement ne produit souvent aucune notification : `paymentFailed()` n'est jamais
appelée. Le balayage borne cette attente ; planifiez-le donc au moins une fois par jour.

| Attendu | Après `unpaid_after_days` (7 par défaut) | Ensuite |
|---|---|---|
| Un renouvellement, ou la première période après un essai | Compte comme un paiement échoué : en souffrance, `SubscriptionPaymentFailed` réparti | Se termine après `end_past_due_after_days` (30 par défaut) en souffrance, avec `SubscriptionEnded` pour `PaymentFailed` |
| Le même, une fois annulé ou avec `payment_attempts` à 1 | Se termine sur-le-champ | — |
| Un changement de palier | Le changement est abandonné, sans événement ; l'abonnement garde son palier | Son renouvellement vient à échéance comme d'habitude, ou il se termine s'il était annulé |

- **Ce que voit l'abonné** : jusqu'au premier délai, rien ne change. En souffrance, il garde ce que lui laissent les
  [étapes de relance](dunning.md) de son offre, toutes les fonctionnalités par défaut. Une fois l'abonnement terminé, il
  n'en a plus aucune.
- **Prévenir l'abonné revient à l'application** : un écouteur de `SubscriptionPaymentFailed` lui écrit que le
  renouvellement est impayé, comment le payer et quand l'accès se termine, `end_past_due_after_days` après
  `occurredAt()` ; un écouteur de `SubscriptionEnded` lui dit que c'est terminé.
- **Un paiement tardif compte encore** tant que l'abonnement est en souffrance : sa commande est toujours attendue, et
  `paid()` accorde la période. L'`OrderExpiry` du noyau, si elle est planifiée, annule une commande impayée
  après 24 heures, et une commande annulée ne se paie plus : augmentez `phil_commerce.order_expiry.unpaid_hours`, ou le
  délai du canal, pour laisser le temps de payer.
- **Un virement suit les mêmes délais.** Celui qui arrive après l'abandon de son changement de palier, ou après la fin
  de l'abonnement, est refusé par `paid()` : remboursez-le par le noyau.
- **De l'argent prélevé ou retenu n'est jamais abandonné** : le balayage laisse l'abonnement tel quel et passe un
  `SubscriptionRefused` à `refused`, puisque l'application n'a jamais appelé `paid()`. La première période d'un
  abonnement suit la même règle.
- **Un prélèvement sans l'acheteur est attendu** jusqu'à ce que son résultat soit connu : la banque le règle encore, ou
  sa réponse s'est perdue. D'ici là, le balayage passe un `SubscriptionRefused` à `refused` ;
  `OffSessionCharges::finish()` reprend celui dont la réponse s'est perdue.

## Périodes

- **Un essai payé tôt** démarre sa première période à la fin de l'essai ; payé plus tard, à l'arrivée du paiement.
- **Un renouvellement payé quelques jours en retard** ne déplace pas la fin suivante : les périodes sont comptées à
  partir du point d'ancrage ([offers.md](offers.md#périodes)).
- **Un palier d'une autre période** — du mensuel à l'annuel — démarre là où se termine la dernière période payée.

## Annuler et changer de palier

| Appel | Effet |
|---|---|
| `cancel(subscription, at)` | Actif ou à l'essai : se termine à la fin de la période payée, et n'est plus dû. En attente ou en souffrance : se termine maintenant. Terminé : refusé |
| `resume(subscription)` | Reprend une annulation avant la fin de la période |
| `changeTo(subscription, offerCode)` | Le palier auquel la période suivante est commandée, dans la famille ; le palier actuel annule un changement. Refusé pour une autre famille, une autre devise, un palier retiré, un abonnement terminé ou un abonnement qui attend un paiement |
| `changeNow(subscription, offerCode, number, taxZone, at)` | Le palier changé maintenant, sur une commande à part, la partie inutilisée de la période créditée ; refusé avant la dernière de plusieurs périodes payées — voir [Changer de palier sur-le-champ](proration.md) |

**Annuler pendant que la commande de la période suivante attend son paiement** laisse l'issue à ce paiement, pour
qu'aucun argent ne soit prélevé pour rien : payé, la période est accordée — l'abonné garde ce qu'il a payé — et
l'abonnement se termine à sa fin ; échoué, il se termine sur-le-champ. Le balayage ne met pas fin à un abonnement
annulé tant qu'une commande est attendue, jusqu'à ce qu'elle soit
[sans paiement](#une-commande-laissée-sans-paiement) depuis trop longtemps. Une application qui ne veut aucun
prélèvement annule le paiement de la commande par le noyau (`Payments::abandon()`, ou le processeur), puis appelle
`paymentFailed()`. Un prélèvement sans l'acheteur dont la réponse s'est perdue se reprend d'abord, par
`OffSessionCharges::finish()` : `abandon()` le refuse, puisqu'il a peut-être pris l'argent.

## Événements

Avec un répartiteur d'événements — `event_dispatcher`, quand l'application en a un —, `Subscriptions`, `Gifts` et
`PriceIncreases` répartissent un `Domain\Event\SubscriptionEvent` pour chacun de ces faits, par sa classe. Chacun
porte l'identifiant de l'abonnement, l'abonné, le palier où il est et le moment ; un écouteur — un fil d'activité, un
envoi de courriels, un programme de fidélité — lit ce qu'il lui faut d'autre dans son propre stockage.

| Événement | Quand | Porte aussi |
|---|---|---|
| `SubscriptionStarted` | `subscribe()`, ou un cadeau échangé | `state` : en attente, à l'essai, ou actif quand il est gratuit ou offert |
| `SubscriptionRenewed` | Une période ajoutée : payée par sa commande — la première aussi —, ou gratuite au balayage ; un changement de palier vers une autre période | `periodsPaid`, `periodEnd`, `orderNumber` (`null` quand elle est gratuite) |
| `SubscriptionPaymentFailed` | Un paiement de période échoué, ou jamais venu ; pas celui d'un changement de palier, qui abandonne seulement le changement | `orderNumber`, `failedPayments` depuis le dernier paiement |
| `SubscriptionEnded` | Annulé sur-le-champ, ou au balayage une fois la période payée finie ; paiements épuisés ; jamais payé | `reason` : `SubscriptionEnding::Cancelled`, `PaymentFailed` ou `Abandoned` |

**Ils sont répartis avant que l'application vide son unité de travail** : un écouteur qui ne doit agir qu'une fois le
changement stocké — envoyer un courriel — remet son travail à après la validation par l'application, par un message
Messenger par exemple. Une étape que le balayage refuse ne répartit rien. Un abonnement ne peut pas encore être mis en
pause : aucun événement ne dit une pause.

## Stockage

Avec DoctrineBundle, un abonnement est une rangée de `phil_commerce_subscription`.

| Colonne | Type | Contient |
|---|---|---|
| `id` | `CHAR(36)`, clé primaire | Un UUID ordonné dans le temps (v7) |
| `subscriber` | `VARCHAR(255)`, indexée | L'identifiant de l'abonné dans l'application |
| `payer` | `VARCHAR(255)`, nullable | Qui paie les renouvellements quand ce n'est pas l'abonné : l'acheteur d'un cadeau |
| `family`, `offer`, `next_offer` | `VARCHAR(64)` | La famille, le palier actuel, le palier choisi |
| `state` | `VARCHAR(16)`, indexée avec `period_end` | L'état |
| `anchor`, `period_end` | `DATETIME`, nullable | Le point d'ancrage des périodes, la fin de l'essai ou de la dernière période payée |
| `periods_paid`, `periods_since_anchor` | `INTEGER` | Les périodes payées en tout, et depuis le point d'ancrage |
| `period_unit`, `period_count` | `VARCHAR(8)`, `SMALLINT` | La dernière période payée |
| `cancel_at_period_end` | `BOOLEAN` | Annulé, se termine à la fin de la période |
| `awaited_order` | `VARCHAR(64)`, nullable | La commande du noyau dont le paiement est attendu |
| `failed_payments` | `SMALLINT` | Les échecs depuis le dernier paiement |
| `unpaid_since` | `DATETIME`, nullable | Depuis quand la commande attendue est impayée ; vide une fois payée ou son paiement échoué |
| `past_due_since` | `DATETIME`, nullable | Le premier échec du renouvellement en souffrance, à partir duquel comptent les étapes de relance de son offre |
| `created_at`, `ended_at` | `DATETIME` | Le moment où il a commencé, et celui où il s'est terminé |
| `version` | `INTEGER` | Avancée à chaque écriture |

Les colonnes d'un changement sur-le-champ et du crédit sont décrites dans
[Changer de palier sur-le-champ](proration.md#stockage), celles d'un prix gardé à travers une hausse dans
[Hausses de prix](price-increases.md#stockage).
