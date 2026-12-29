<!-- phil-dev source-sha256=10061198d2af787567fd2d95930cc48b53c7d07bb16fe34aa0b3d3e8e3191a6d -->
# Utilisation

Chaque méthode reçoit le moment où elle agit : aucune classe ne lit l'horloge.

## Offrir un plan

À la caisse, `PaymentPlans::offers($order, $now)` donne les conditions offertes pour la commande : dans sa devise, son
total au moins égal à leur minimum, avec deux versements ou plus avant leur date butoir. `preview($order, $terms, $now)`
donne l'échéancier que l'acheteur accepte : chaque `Instalment` avec sa position, son montant et son échéance. Le plan
n'est pas offert pour un total trop petit pour mettre au moins un cent dans chaque versement.

Pour 100,00 $ CA en trois versements mensuels, l'échéancier est de 33,34, 33,33 et 33,33 : les cents restants vont aux
premiers versements, et le même total donne toujours le même échéancier. Ouverts le 31 janvier, les versements tombent
le 31 janvier, le dernier jour de février et le 31 mars.

## L'ouvrir

`open($order, $terms, $now)` ouvre le plan sur une commande passée et une vente différée de `phil/commerce-bundle` :
son dépôt est le premier versement, son stock est engagé dès la commande, et ses biens ne partent qu'une fois la vente
soldée. L'application prend ensuite le premier versement comme tout paiement de la commande, puis lui rend la commande.

L'acheteur accepte dans une requête et le plan s'ouvre dans une autre : près d'une date butoir, l'échéancier peut perdre
un versement entre les deux. Gardez les montants montrés et donnez-les en `$accepted`, une liste de `Money` ; si
l'échéancier a changé, `open()` lance `PaymentPlanRefused`, rien n'est ouvert, et le nouvel échéancier est montré à
l'acheteur :

```php
$entityManager->wrapInTransaction(static function () use ($paymentPlans, $order, $now, $accepted): void {
    $paymentPlans->open($order, 'three_months', $now, $accepted);
});
// the buyer pays $paymentPlans->amountToCharge($order, $now) at checkout, then:
$entityManager->wrapInTransaction(static fn () => $paymentPlans->recordPayments($order, $now));
```

**Chaque appel qui change un plan se fait dans une transaction** qui vide aussi l'unité de travail de l'ORM, comme
ci-dessus : `open()`, `recordPayments()`, `lapse()` et `cancel()`. Le plan est écrit tout de suite et sa vente différée au
`flush()` ; séparés, un `flush()` raté laisserait un plan sans la vente qui retient ses biens. Le magasin refuse une
écriture hors transaction, et `phil_commerce_payment_plans.connection` est la connexion de l'entity manager.

Les événements sont diffusés dans cette transaction : envoyez les courriels par un message asynchrone, ou une fois
qu'elle est validée.

Un plan changé par une autre requête depuis sa lecture donne `PaymentPlanChanged` : la transaction est annulée, et
l'appel se refait.

Une commande a une seule vente différée : une commande déjà différée autrement — une précommande — est refusée.

## Prélever les versements

Une tâche planifiée prélève les plans dus sur le moyen de paiement enregistré de l'acheteur, une fois par jour au plus,
puisqu'un plan refusé reste dû :

```php
foreach ($charges->awaiting() as $paymentId) {
    $charges->finish($paymentId); // a charge the last run left without an answer
}

foreach ($paymentPlans->due($now) as $plan) {
    $order = $orders->find($plan->orderNumber);
    $amount = $paymentPlans->amountToCharge($order, $now);

    if ($amount->isPositive()) {
        $charges->charge($order->number, $savedMethod, 'plan-'.$now->format('Y-m-d'), $now, $amount);
    }
}
```

`$charges` est `OffSessionCharges` de phil/commerce-bundle, qui valide chaque paiement en base avant l'appel au
processeur, et prélève une fois par clé. `amountToCharge()` retranche les paiements que le processeur n'a pas encore
réglés, dont celui dont la réponse s'est perdue : une tâche relancée ne prélève rien deux fois, et le passage suivant
reprend ce prélèvement. Exécutez la tâche hors de toute transaction. Une exception ferme le gestionnaire d'entités :
confiez chaque commande à un message à elle, pour qu'une seule ne retienne pas les autres.

Le résultat arrive avec la notification du processeur : appelez `recordPayments($order, $now)` quand le paiement est
encaissé, `recordDecline($order->number, $now)` quand il a échoué, ou quand `charge()` ou `finish()` le rend échoué. Ne
prélevez pas un plan dont un paiement est contesté auprès de la banque avant qu'une personne l'ait regardé.

`recordPayments()` lit ce que contiennent les paiements de la commande : chaque versement qu'ils couvrent désormais est
payé, et le plan prend fin quand ils couvrent le total, soldant la vente différée pour que `DeferredSales::mayFulfil()`
laisse partir les biens. Un paiement plus grand que demandé paie d'avance les versements suivants ; un remboursement
rend de nouveau dus les versements qu'il découvre ; celui dont la date est passée a alors un délai de correction entier, à
partir du moment où le remboursement est inscrit.

## Refus et défauts

`recordDecline()` diffuse `InstalmentDeclined` avec la fin du délai de correction : l'échéance du versement plus les
jours de grâce du plan. Un refus ne la déplace pas. La même tâche appelle `lapse()`, un plan par transaction :

```php
do {
    $lapsed = $entityManager->wrapInTransaction(static fn (): array => $paymentPlans->lapse($now, 1));
} while ([] !== $lapsed);
```

Chaque plan toujours impayé après son délai de correction tombe en défaut, sa vente différée est annulée et ses biens
libérés. Un plan dont un paiement est en cours attend son résultat : abandonnez les paiements restés à la page du
processeur par `Payments::abandonStale()` du commerce. Ce qui a été payé
revient à l'application, qui le rembourse ou le garde selon ses conditions de vente.

## Annuler et figer

`cancel($orderNumber, $now)` abandonne le plan et sa vente différée.

La commande d'un plan est gelée : l'échéancier a été calculé sur son total. Le gel commence quand `open()` enregistre le
plan, avant le paiement du premier versement, et finit quand le plan prend fin, tombe en défaut ou est annulé. Entre les
deux, `isFrozen()` est vrai, et `phil/commerce-bundle` refuse de rouvrir la commande ou de la changer : `OrderLocked`,
ou `OrderChangeRefused` pour un changement préparé avant. Payer la commande et l'annuler restent permis. Un
remboursement qui découvre un versement d'un plan terminé ne gèle pas de nouveau la commande. Une commande a un seul
plan : pour la changer, annulez d'abord le plan ; un autre ne peut pas y être ouvert.

## Mises de côté et dépôts

La mise de côté au comptoir est un plan dont le premier versement est le dépôt, avec ses propres conditions ; le dépôt
d'un revendeur avec le solde demandé plus tard est un plan de deux versements.
