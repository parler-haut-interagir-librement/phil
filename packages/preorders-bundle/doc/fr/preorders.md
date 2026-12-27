<!-- phil-dev source-sha256=d2e1a5e31dc8883cc687df2208b0caa5e5bf955cd3bb8351b37821e4064960d9 -->
# Précommandes

Une sortie, c'est ce qui paraît plus tard : un livre, un paquet de cartes, la deuxième édition d'un jeu. D'ici là, on
la précommande ; à sa sortie, ses précommandes sont facturées.

## Une sortie

```php
$preorders->announce('deck-2', new DateTimeImmutable('2027-03-01'), locksAt: new DateTimeImmutable('2027-02-15'));
```

La clé compte 1 à 64 lettres minuscules, chiffres, points, traits d'union ou soulignés. La date prévue est une
estimation montrée aux acheteurs ; `postpone()` la déplace et envoie `ReleasePostponed`, pour que l'application
prévienne les acheteurs, qui peuvent se retirer. Une heure de verrouillage après la date prévue est refusée ; repousser
à une date d'avant le verrouillage ramène le verrouillage à cette date.

Une fois verrouillée, à son heure de verrouillage ou par `lock()`, la sortie ne prend plus de nouvelle précommande et
ses précommandes ne changent plus. Elles peuvent encore être retirées jusqu'à leur facturation, même après l'avis de
sortie.

## La fermeture douce

Le verrouillage est une fermeture douce, montrée aux acheteurs et réversible jusqu'à la sortie :

```php
$preorders->scheduleLock('deck-2', new DateTimeImmutable('2027-02-20'));
$preorders->reopen('deck-2', locksAt: new DateTimeImmutable('2027-02-25'));
```

`scheduleLock()` fixe, déplace, ou retire avec null, l'heure de verrouillage d'une sortie encore ouverte et envoie
`ReleaseLockMoved`, avec l'heure de verrouillage précédente ; `reopen()` défait le verrouillage d'une sortie
verrouillée, à la main ou à l'heure, reprend les précommandes et les changements jusqu'à la nouvelle heure de
verrouillage, ou jusqu'à un verrouillage à la main si elle est nulle, et envoie `ReleaseReopened`. Une nouvelle heure de
verrouillage tombe après maintenant et au plus tard à la date prévue. Une sortie parue ou abandonnée n'est ni déplacée
ni rouverte.

## Les rappels

```sh
bin/console phil:preorders:remind deck-2
```

À partir de `reminder_lead` avant l'heure de verrouillage, deux semaines par défaut, `Preorders::remind()` envoie
`LockReminderDue` pour chaque précommande ouverte de la sortie, pour que l'application rappelle à l'acheteur que sa
précommande peut encore changer d'ici là. Un acheteur reçoit au plus un rappel par `reminder_interval`, une semaine par
défaut, compté depuis la commande : un acheteur qui a commandé pendant cet intervalle n'est pas encore relancé.
`stopReminders($orderNumber)` désabonne l'acheteur de la précommande ; le lien du rappel y mène. Une sortie sans heure
de verrouillage, ou verrouillée, ne rappelle personne.

La commande rappelle par lots jusqu'à ce qu'aucun rappel ne soit dû : lancez-la chaque jour, par cron ou
phil/scheduler-bundle.

## Une précommande

```php
$preorder = $preorders->place($order, 'deck-2', Deposit::share(2_000), deliveredOnPurchase: ['product:deck-2-pdf']);
```

La commande est une commande passée de phil/commerce-bundle. Chacune de ses lignes devient une ligne de la précommande :
celles que nomme `deliveredOnPurchase` peuvent partir tout de suite, les autres une fois la sortie faite et la commande
facturée. Au moins une ligne attend la sortie, une commande n'attend qu'une sortie (un seul solde différé par commande),
et une commande compte 100 lignes au plus. `place()` ouvre la vente différée de la commande dans le noyau avec sa
politique de précommande : l'acompte est dû tout de suite, le solde à la sortie, les biens partent une fois tout payé.

`place()`, `change()` et `withdraw()` changent la vente différée dans le gestionnaire d'entités et écrivent la
précommande tout de suite. Appelez-les dans une transaction de ce gestionnaire, pour que les deux soient gardées, ou
aucune :

```php
$entityManager->wrapInTransaction(
    fn () => $preorders->place($order, 'deck-2', Deposit::share(2_000)),
);
```

`mayDeliver($orderNumber, $reference)` dit au code d'expédition ou de téléchargement si une ligne peut partir. Une
commande qui n'est pas une précommande n'est jamais retenue.

| Étape | Quand | Ce qui se passe |
|---|---|---|
| `change($order, $deliveredOnPurchase)` | Ouverte, avant le verrouillage | Les lignes suivent la commande telle que l'acheteur l'a changée |
| `withdraw($orderNumber)` | Ouverte, même verrouillée ou avisée | La vente différée est abandonnée ; `PreorderWithdrawn` |
| `release($key)` | Une fois sortie | Son avis demandé, puis, une fois confirmé et le délai passé, facturée, ou expirée quand l'acompte n'a jamais été payé |
| `cancel($key)` | La sortie abandonnée | Annulée ; `PreorderCancelled`, jusqu'à sa confirmation |

## La sortie

```sh
bin/console phil:preorders:release deck-2 --batch=200
```

`Preorders::release()` fait sortir la sortie, une seule fois, puis traite jusqu'à `$limit` de ses précommandes
ouvertes, les plus anciennes d'abord, et rend leurs numéros de commande ; chaque appel traite les suivantes et rend une
liste vide quand aucune n'est prête. La commande l'appelle jusque-là, et reprend là où elle s'est arrêtée quand on la
relance.

**Une précommande qui échoue n'arrête pas les suivantes.** La commande inscrit chaque échec au journal, continue, puis
énumère ce qui a échoué et sort en erreur ; le passage suivant l'essaie de nouveau. Le code qui appelle lui-même
`release()` ou `cancel()` en boucle donne le même `PreorderFailures` à chaque appel d'un passage : rien n'est levé pour
une précommande, et celle qui a échoué n'est pas reprise pendant ce passage.

```php
use Phil\PreordersBundle\Application\PreorderFailures;

$failures = new PreorderFailures();

while ([] !== $preorders->release('deck-2', failures: $failures)) {
}

foreach ($failures->all() as $orderNumber => $failure) {
    // Each one is already in the log.
}
```

Sans lui, un appel traite tout son lot, puis lève la première erreur.

D'abord, l'avis de chaque acheteur est demandé : `ReleaseNoticeDue` est envoyé pour chaque précommande ouverte, et
l'application envoie l'avis de sortie, par phil/notifications-bundle par exemple, puis le confirme :

```php
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Event\ReleaseNoticeDue;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class TellTheRelease
{
    public function __construct(
        private Preorders $preorders,
        private ReleaseMailer $mailer,
    ) {
    }

    public function __invoke(ReleaseNoticeDue $event): void
    {
        if (null !== $this->preorders->find($event->orderNumber)?->noticedAt()) {
            return;
        }

        $this->mailer->send($event->orderNumber);
        $this->preorders->confirmNotice($event->orderNumber);
    }
}
```

**Un solde n'est appelé qu'une fois l'avis de son acheteur confirmé.** `confirmNotice()` fait partir le délai d'avis ;
les précommandes confirmées depuis au moins `notice_period` sont facturées, les autres attendent, et la commande,
relancée par une tâche planifiée une fois le délai passé, les facture. L'acheteur peut se retirer entre-temps. Un avis
non confirmé après `notice_retry`, une heure par défaut, est demandé de nouveau au passage suivant : l'écouteur envoie
un seul avis par numéro de commande, comme ci-dessus. Une seconde confirmation ne change rien.

Un écouteur qui lève une exception ne retient que le solde de sa précommande : le passage continue, la commande échoue à
la fin, et son passage suivant redemande les avis qui ont échoué.

Confirmez un avis une fois envoyé, et non une fois mis en file. Avec Messenger, c'est le gestionnaire du message qui
confirme. Avec phil/outbox-bundle, l'écouteur de `ReleaseNoticeDue` inscrit seulement un événement de l'application, qui
porte le numéro de commande, et l'écouteur que le relais avertit envoie l'avis et le confirme : un relais arrêté plus
longtemps que le délai d'avis retient alors les soldes, là où une confirmation dès l'inscription les laisserait partir
avant l'avis.

Pour chaque précommande facturée :

- le solde est appelé dans le noyau (`BalanceCalled`), ou il ne restait rien à payer : la précommande est facturée et
  ses lignes en attente peuvent partir (`PreorderBilled`) ;
- l'acompte n'a jamais été payé : la vente différée est abandonnée et la précommande expire (`PreorderLapsed`).

Chaque précommande facturée, expirée ou annulée est écrite avec sa vente différée dans une seule transaction de l'ORM,
que le bundle valide lui-même : les deux sont gardées, ou aucune, et l'application n'a rien à écrire après la commande.
Les événements de ce bundle partent après la validation. Ceux du noyau, `BalanceCalled` et `DeferredSaleCancelled`,
partent pendant la transaction : leurs écouteurs écrivent dans la même base, ou envoient un message par un transport qui
se joint à la transaction, et laissent à `PreorderBilled` et `PreorderCancelled` ce qui sort de l'application. Celui qui
lève une exception défait la précommande dont il était averti, qui reste ouverte pour le passage suivant, et la commande
continue avec la suivante.

Doctrine ferme un gestionnaire d'entités dont la transaction a échoué : le bundle le remet à neuf, pour que les
précommandes suivantes soient écrites. Les entités que vos écouteurs avaient chargées sont alors détachées, et ce qu'ils
n'avaient pas écrit est perdu : chargez-les de nouveau à chaque événement.

Débiter le moyen de paiement gardé quand le solde est appelé, comme [plus bas](#le-débit-du-solde), et rembourser
une précommande retirée ou annulée, reviennent à l'application, par les événements du noyau et de ce bundle. `--cancel`
abandonne la sortie et annule ses précommandes ouvertes : voir [Une sortie abandonnée](#une-sortie-abandonnée). Une
précommande facturée le reste si sa sortie est abandonnée ensuite : son remboursement passe par les remboursements du
noyau.

## Le débit du solde

L'application débite ce que demande `Preorders::amountDue()`, rien quand la commande est déjà payée, puis le confirme :

```php
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Event\PreorderBilled;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class ChargeTheBalance
{
    public function __construct(
        private Preorders $preorders,
        private BalanceCharges $charges,
    ) {
    }

    public function __invoke(PreorderBilled $event): void
    {
        $this->charges->chargeOnce($event->orderNumber, 'preorder-billed-'.$event->orderNumber);
        $this->preorders->confirmBilling($event->orderNumber);
    }
}
```

**Une précommande facturée ou expirée est annoncée jusqu'à sa confirmation.** Celle qui n'est pas confirmée après
`notice_retry`, une heure par défaut, est annoncée de nouveau au passage suivant, comme celle dont le processus s'est
arrêté avant le départ de l'événement. Un écouteur qui lève une exception n'arrête aucune autre précommande : la
commande échoue à la fin, et les passages suivants annoncent de nouveau celles qui ont échoué, une fois qu'aucune autre
n'est prête à être facturée. Confirmez aussi `PreorderLapsed`, même s'il n'y a rien à faire. Gardez
la commande planifiée : quand elle ne compte aucune précommande plus de `notice_retry` après le passage d'avant, toutes
sont confirmées.

La même précommande peut donc être annoncée deux fois : quand le processus s'arrête entre le débit et sa confirmation,
ou quand une file prend plus de temps que `notice_retry`. **Débitez une fois par paiement, et non une fois par
événement.** Une commande a un seul solde, donc son numéro désigne le paiement : `preorder-billed-` suivi du numéro de
commande est le même à chaque essai, contrairement à une clé tirée à chaque événement ou faite de l'heure.
`BalanceCharges`, une classe à vous, la remet au processeur comme clé d'idempotence.

`Payments::chargeOffSession()` de phil/commerce-bundle ne prend pas de telle clé : chaque appel crée un autre paiement,
sous une autre clé. Avant de l'appeler, validez en base une ligne à vous, unique par cette clé. Quand la ligne est déjà
là, ne débitez pas : cherchez chez le processeur le débit de cette commande, comme sa documentation le demande après un
échec, puis confirmez, ou débitez s'il n'y en a pas. Les processeurs oublient aussi leurs clés après un temps, 24 heures
pour certains : la ligne protège l'acheteur au-delà.

Une carte que la banque refuse n'est pas un écouteur qui échoue : confirmez la précommande, et demandez à l'acheteur un
autre moyen de payer. Avec Messenger, c'est le gestionnaire du message qui débite et confirme, et non l'écouteur qui le
met en file.

## Deux passages en même temps

Deux processus qui font sortir la même clé en même temps appellent chaque solde une seule fois : la précommande échoue
dans le second, sur la version de la vente différée, et ce passage échoue à la fin. Les deux peuvent quand même envoyer
`PreorderBilled`, si la vente était déjà payée en entier ou s'ils l'annoncent de nouveau : lancez la commande une fois
par sortie, ou sous un verrou de symfony/lock.

## Une sortie abandonnée

```sh
bin/console phil:preorders:release deck-2 --cancel
```

`Preorders::cancel()` abandonne la sortie, une seule fois, puis annule ses précommandes ouvertes par lots, et envoie
`PreorderCancelled` pour chacune une fois qu'elle est écrite. L'application rembourse ce qui a été payé, puis le
confirme :

```php
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Event\PreorderCancelled;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class RefundTheCancelled
{
    public function __construct(
        private Preorders $preorders,
        private DepositRefunds $refunds,
    ) {
    }

    public function __invoke(PreorderCancelled $event): void
    {
        $this->refunds->refundOnce($event->orderNumber);
        $this->preorders->confirmCancellation($event->orderNumber);
    }
}
```

**Une annulation est annoncée jusqu'à sa confirmation.** Celle qui n'est pas confirmée après `notice_retry`, une heure
par défaut, est annoncée de nouveau au passage suivant avec `--cancel`, comme celle dont le processus s'est arrêté avant
le départ de l'événement. Un écouteur qui lève une exception n'arrête aucune autre précommande : la commande
échoue à la fin, et les passages suivants annoncent de nouveau les annulations qui ont échoué,
une fois toutes les précommandes ouvertes annulées. Relancez la commande, par une tâche planifiée par exemple :
quand elle ne compte aucune précommande plus de `notice_retry` après le passage d'avant, toutes les annulations sont
confirmées.

La même annulation peut donc être annoncée deux fois : quand le processus s'arrête entre le remboursement et sa
confirmation, ou quand une file prend plus de temps que `notice_retry`. **Remboursez une fois par paiement, et non une
fois par événement** : appelez `Payments::refund()` de phil/commerce-bundle avec une clé commune à tous les essais de ce
remboursement, comme `preorder-cancelled-` suivi de l'identifiant du paiement, que la passerelle remet au processeur
comme clé d'idempotence. Sans une telle clé, gardez une ligne à vous, unique par numéro de commande, dans la transaction
qui inscrit le remboursement. Avec Messenger, c'est le gestionnaire du message qui rembourse et confirme, et non
l'écouteur qui le met en file.

`PreorderWithdrawn` n'est pas annoncé de nouveau : appelez `withdraw()` dans une transaction, comme
[plus haut](#une-précommande), et un écouteur qui lève une exception laisse la précommande ouverte, pour que l'acheteur
essaie de nouveau.

## La garantie de prix

Le total de la commande quand elle est passée est le total annoncé, gardé avec la précommande comme prix garanti
(`announcedTotal()`). **Le plus bas total ne vaut que pour ce qui était déjà commandé** : un changement fait par
l'acheteur avant le verrouillage baisse le prix garanti quand ce qu'il avait commandé coûte maintenant moins, et ce
qu'il ajoute, une nouvelle ligne ou plus d'unités d'une ligne, s'y ajoute à son prix d'alors.

Ce qu'un changement ajoute est sa part du nouveau total, taxes et autres ajustements compris : le total de la commande
multiplié par la part des unités ajoutées dans le total des articles, arrondi vers le bas. Une garantie de 20,00 pour
deux boîtes à 10,00, montées à 12,00 avant l'ajout d'une troisième, devient 20,00 + 12,00 = 32,00, et non 36,00 ; si le
prix était descendu à 9,00, elle deviendrait 27,00.
Retirer une ligne ou des unités ne baisse la garantie que si la commande coûte alors moins qu'elle.

La garantie est confiée à la vente différée du noyau (`DeferredSales::guaranteePrice()`), qui l'applique elle-même,
comme une remise sur la commande déjà passée : `DeferredSales::amountDue()` ne demande jamais plus que le prix garanti
moins ce qui est payé, quoi que coûte la commande plus tard (livraison ou taxes recalculées, prix monté après le
verrouillage), et la vente est réglée dès que ses paiements atteignent ce prix.
`DeferredSale::guaranteeDiscount($total)` donne ce que la garantie retranche, pour le reçu.
`Preorders::amountDue($order)` demande ce que demande le noyau ; une commande qui coûte moins demande moins. L'acompte
est fixé quand la précommande est passée, et jamais au-dessus du prix garanti.
