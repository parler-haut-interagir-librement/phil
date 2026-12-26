<!-- phil-dev source-sha256=8d6742f0c560cd6b9ac5d579a266e090e168765ef58e293fb9a6c61fc0d31aa1 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version de `phil/preorders-bundle` à la suivante, et ce qu'une application doit faire. Le
[journal des modifications](CHANGELOG.fr.md) liste tous les changements.

## De 0.4 à 0.5

### Surveiller le code de sortie de la commande

`phil:preorders:release` continue après une précommande qui échoue, puis énumère les échecs et sort avec 1. L'exception
d'un écouteur ne traverse plus la commande : une alerte qui l'attendait lit le code de sortie, ou le journal, où chaque
échec est une erreur du canal `phil_preorders`.

### Recharger vos entités dans les écouteurs

Après un solde qui n'a pas pu être écrit, le bundle remet à neuf le gestionnaire d'entités par défaut. Un écouteur appelé
pour les précommandes suivantes charge ses entités de nouveau, au lieu de les garder d'un événement à l'autre.

### Le code qui construit les services

- `DoctrineUnitOfWork` prend le `ManagerRegistry` en deuxième argument : sans lui, une transaction en échec laisse le
  gestionnaire d'entités fermé, et les précommandes suivantes du passage échouent aussi. Le troisième nomme le
  gestionnaire d'entités, quand ce n'est pas celui par défaut.
- `Preorders` prend un journal en dernier.
- Le code qui appelle `release()` ou `cancel()` en boucle leur donne un `PreorderFailures` : voir
  [La sortie](doc/fr/preorders.md#la-sortie).

## De 0.3 à 0.4

### Confirmer chaque avis de sortie

Un solde n'est plus appelé qu'une fois l'avis de son acheteur confirmé par l'application. L'écouteur de
`ReleaseNoticeDue`, ou le gestionnaire du message qu'il envoie, appelle `Preorders::confirmNotice($orderNumber)` une fois
l'avis envoyé. Sans cet appel, aucune précommande n'est facturée, et `ReleaseNoticeDue` part de nouveau une heure plus
tard au plus tôt (`notice_retry`) : envoyez un seul avis par numéro de commande. Voir
[La sortie](doc/fr/preorders.md#la-sortie).

### Une colonne pour l'avis demandé

Générez la migration avec `doctrine:migrations:diff` et passez-la avant que le nouveau code ne serve une requête. Elle
contient cette instruction ; sur MySQL et MariaDB, la colonne prend aussi la collation `utf8mb4_bin` :

```sql
ALTER TABLE phil_preorders_preorders ADD notice_requested_at VARCHAR(26) DEFAULT NULL;
```

Les précommandes déjà marquées avisées comptent comme confirmées. L'ancienne version les marquait avant la remise de
l'avis : si un écouteur a échoué pendant une sortie encore dans son délai d'avis, remettez `noticed_at` à null pour les
précommandes ouvertes dont l'acheteur n'a pas été avisé, et le passage suivant redemande leur avis.

### Confirmer chaque annulation

`PreorderCancelled` part de nouveau tant que l'application ne l'a pas confirmé. L'écouteur, ou le gestionnaire du
message qu'il envoie, appelle `Preorders::confirmCancellation($orderNumber)` une fois le remboursement fait. Sans cet
appel, chaque passage avec `--cancel` annonce de nouveau les mêmes annulations, une heure plus tard au plus tôt
(`notice_retry`) : remboursez une fois par paiement. Voir
[Une sortie abandonnée](doc/fr/preorders.md#une-sortie-abandonnée). Une application qui rembourse sur
`DeferredSaleCancelled` du noyau confirme aussi.

La même migration ajoute une seconde colonne :

```sql
ALTER TABLE phil_preorders_preorders ADD cancellation_due_at VARCHAR(26) DEFAULT NULL;
```

Les précommandes déjà annulées comptent comme confirmées. L'ancienne version perdait l'événement quand un écouteur
échouait : pour celles qui sont annulées et jamais remboursées, copiez `closed_at` dans `cancellation_due_at`, et le
passage suivant avec `--cancel` les annonce de nouveau. Comparez-les d'abord aux remboursements déjà faits :

```sql
UPDATE phil_preorders_preorders SET cancellation_due_at = closed_at
WHERE state = 'cancelled' AND order_number IN ('…');
```

### Confirmer chaque précommande facturée ou expirée

`PreorderBilled` et `PreorderLapsed` partent de nouveau tant que l'application ne les a pas confirmés. L'écouteur, ou le
gestionnaire du message qu'il envoie, appelle `Preorders::confirmBilling($orderNumber)` une fois le solde débité, ou tout
de suite quand il n'a rien à faire. Sans cet appel, chaque passage annonce de nouveau les mêmes précommandes, une heure
plus tard au plus tôt (`notice_retry`) : **débitez une fois par numéro de commande**, sinon l'acheteur paie deux fois.
Voir [Le débit du solde](doc/fr/preorders.md#le-débit-du-solde).

La même migration ajoute une troisième colonne :

```sql
ALTER TABLE phil_preorders_preorders ADD billing_due_at VARCHAR(26) DEFAULT NULL;
```

**La mise à niveau ne débite personne de nouveau** : les précommandes déjà facturées ou expirées gardent un
`billing_due_at` nul, comptent comme confirmées, et ne sont jamais annoncées de nouveau. Ne remplissez pas la colonne
pour toutes. L'ancienne version perdait l'événement quand un écouteur échouait : pour celles qui sont facturées et dont
l'acheteur n'a jamais été débité, comparées une à une aux paiements, copiez `closed_at` dans `billing_due_at`, et le
passage suivant de la sortie les annonce de nouveau :

```sql
UPDATE phil_preorders_preorders SET billing_due_at = closed_at
WHERE state IN ('billed', 'lapsed') AND order_number IN ('…');
```

### Trouver les soldes jamais appelés

`phil:preorders:release` n'écrivait pas les ventes différées qu'elle changeait, sauf si un écouteur validait le
gestionnaire d'entités. Cette requête liste les précommandes dont la vente n'a pas suivi :

```sql
SELECT p.order_number, p.state, s.state
FROM phil_preorders_preorders p
INNER JOIN phil_commerce_deferred_sale s ON s.order_number = p.order_number
WHERE (p.state = 'billed' AND s.state = 'awaiting_balance')
   OR (p.state IN ('lapsed', 'cancelled', 'withdrawn') AND s.state NOT IN ('settled', 'cancelled'));
```

Pour chaque précommande `billed`, appelez
`DeferredSales::callBalance($orderNumber, BalanceTrigger::Availability, $at)` ; pour chacune des autres,
`DeferredSales::cancel($orderNumber, $at)` ; puis validez le gestionnaire d'entités (`flush()`). Prévenez l'acheteur
avant de demander le solde : la demande peut arriver longtemps après la sortie. Une application qui débite sur
`PreorderBilled` remplit ensuite `billing_due_at` pour celles qui sont `billed`, comme ci-dessus.

### Le code qui construit ou remplace les services

- `Preorders` prend un `Phil\PreordersBundle\Application\Port\UnitOfWork` comme troisième argument.
- Un `PreorderStore` à vous prend `$requestedBy` dans `unnoticedPreorders()`, laisse de côté les avis demandés après,
  implémente `unconfirmedCancellations()` et `unconfirmedBillings()`, et garde `Preorder::noticeRequestedAt()`,
  `cancellationDueAt()` et `billingDueAt()`, que `Preorder::restore()` prend en dernier.
- La `connection` du bundle est celle du gestionnaire d'entités par défaut, sinon une précommande et sa vente ne
  s'écrivent pas ensemble.
