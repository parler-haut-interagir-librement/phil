<!-- phil-dev source-sha256=201558298fbd562f763e4d7921739ff754a924c924443d7acf5db3b1c6d936f8 -->
# Précommandes

Une sortie, c'est ce qui paraît plus tard : un livre, un paquet de cartes, la deuxième édition d'un jeu. D'ici là, on
la précommande ; à sa sortie, ses précommandes sont facturées.

## Une sortie

```php
$preorders->announce('deck-2', new DateTimeImmutable('2027-03-01'), locksAt: new DateTimeImmutable('2027-02-15'));
```

La clé compte 1 à 64 lettres minuscules, chiffres, points, traits d'union ou soulignés. La date prévue est une
estimation montrée aux acheteurs ; `postpone()` la déplace et envoie `ReleasePostponed`, pour que l'application prévienne
les acheteurs, qui peuvent se retirer. Une heure de verrouillage après la date prévue est refusée ; repousser à une date
d'avant le verrouillage ramène le verrouillage à cette date.

Une fois verrouillée, à son heure de verrouillage ou par `lock()`, la sortie ne prend plus de nouvelle précommande et
ses précommandes ne changent plus. Elles peuvent encore être retirées jusqu'à leur facturation, même après l'avis de sortie.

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

`mayDeliver($orderNumber, $reference)` dit au code d'expédition ou de téléchargement si une ligne peut partir. Une
commande qui n'est pas une précommande n'est jamais retenue.

| Étape | Quand | Ce qui se passe |
|---|---|---|
| `change($order, $deliveredOnPurchase)` | Ouverte, avant le verrouillage | Les lignes suivent la commande telle que l'acheteur l'a changée |
| `withdraw($orderNumber)` | Ouverte, même verrouillée ou avisée | La vente différée est abandonnée ; `PreorderWithdrawn` |
| `release($key)` | Une fois sortie | Avisée, puis facturée, ou expirée quand l'acompte n'a jamais été payé |
| `cancel($key)` | La sortie abandonnée | Annulée ; `PreorderCancelled` |

## La sortie

```sh
bin/console phil:preorders:release deck-2 --batch=200
```

`Preorders::release()` fait sortir la sortie, une seule fois, puis traite jusqu'à `$limit` de ses précommandes
ouvertes, les plus anciennes d'abord, et rend leurs numéros de commande ; chaque appel traite les suivantes et rend une
liste vide quand aucune n'est prête. La commande l'appelle jusque-là, et reprend là où elle s'est arrêtée quand on la
relance.

D'abord, chaque acheteur est avisé : chaque précommande ouverte est marquée avisée et `ReleaseNoticeDue` est envoyé,
pour que l'application envoie l'avis de sortie, par phil/notifications-bundle par exemple. Aucun solde n'est appelé
tant qu'un acheteur de la sortie reste à aviser, et une précommande n'est jamais facturée sans son avis. Ensuite, les
précommandes avisées depuis au moins `notice_period` sont facturées ; les autres attendent, et la commande, relancée
par une tâche planifiée une fois le délai passé, les facture. L'acheteur peut se retirer entre-temps. Pour chaque
précommande facturée :

- le solde est appelé dans le noyau (`BalanceCalled`), ou il ne restait rien à payer : la précommande est facturée et
  ses lignes en attente peuvent partir (`PreorderBilled`) ;
- l'acompte n'a jamais été payé : la vente différée est abandonnée et la précommande expire (`PreorderLapsed`).

Débiter le moyen de paiement gardé quand le solde est appelé, et rembourser une précommande retirée ou annulée,
reviennent à l'application, par les événements du noyau et de ce bundle. `--cancel` abandonne la sortie et annule ses
précommandes ouvertes de la même façon. Une précommande facturée le reste si sa sortie est abandonnée ensuite : son
remboursement passe par les remboursements du noyau.

Deux processus qui font sortir la même clé en même temps appellent chaque solde une seule fois, le noyau refusant un
second appel, mais peuvent tous deux envoyer `PreorderBilled` : lancez la commande une fois par sortie, ou sous un verrou
de symfony/lock.

## La garantie de prix

Le total de la commande quand elle est passée est le total annoncé, gardé avec la précommande comme prix garanti
(`announcedTotal()`). **Le plus bas total ne vaut que pour ce qui était déjà commandé** : un changement fait par
l'acheteur avant le verrouillage baisse le prix garanti quand ce qu'il avait commandé coûte maintenant moins, et ce qu'il
ajoute, une nouvelle ligne ou plus d'unités d'une ligne, s'y ajoute à son prix d'alors.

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
