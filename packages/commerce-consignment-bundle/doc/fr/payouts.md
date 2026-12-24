<!-- phil-dev source-sha256=7d3bdfce9896dcadbe0487492fe18a29c9b6ce3bc8981ae0aebc0ea090cb0a06 -->
# Versements

Le bundle **ne déplace aucun argent**. L'application paie ses consignataires — un virement, un chèque, de l'argent
comptant, un crédit en magasin — et écrit ici ce qu'elle a versé ; le bundle garde ce qui est dû, ce qui a été versé et
le solde entre les deux.

```php
use Phil\CommerceConsignmentBundle\Application\ConsignorPayouts;

$payout = $payouts->record(
    idempotencyKey: $transfer->id,
    consignor: Owner::consignor('author-17'),
    amount: $statement->share(),
    paidAt: $transfer->sentAt,
    method: 'transfer',
    reference: $transfer->reference,
    at: $clock->now(),
);
$entityManager->flush();
```

| Champ | Ce qu'il contient |
|---|---|
| `idempotencyKey` | Une clé que l'application donne au versement — l'identifiant du virement, du chèque, du formulaire qui l'a envoyé —, de 1 à 64 caractères, unique. |
| `amount` | Ce qui a été versé, plus que zéro, en `Money` : au plus le solde dû dans sa devise. |
| `paidAt` | Quand il a été versé, en UTC. |
| `method` | Comment il a été versé, comme l'application le nomme : de 1 à 32 lettres minuscules, chiffres, points, tirets ou traits de soulignement — `transfer`, `cheque`, `cash`, `store_credit`. |
| `reference` | Une référence libre, jusqu'à 64 caractères : celle du virement, le numéro du chèque ; ou `null`. |

Un versement peut être partiel : le solde garde le reste.

## Le même versement deux fois

Un versement dont la clé est déjà écrite est refusé : le même versement écrit deux fois par erreur, un formulaire
renvoyé. La clé est aussi unique dans la table, si bien que deux requêtes qui écrivent le même versement en même temps
ne peuvent pas toutes les deux valider : le second `flush` lève l'`UniqueConstraintViolationException` de Doctrine, et
rien n'en est écrit.

## Deux versements en même temps

Deux versements différents à un même consignataire, dans une même devise, écrits en même temps liraient chacun le même
solde, et verseraient ensemble plus que lui. `record()` prend le verrou du consignataire et de la devise avant de lire le
solde : le second `flush` lève l'`OptimisticLockException` de Doctrine — ou, pour le tout premier versement à ce
consignataire, l'`UniqueConstraintViolationException` —, et rien n'en est écrit. Recommencez avec un gestionnaire
d'entités neuf : le versement est alors tenu à ce qui reste. Écrivez le versement avant que l'argent parte, sinon un
versement refusé ici est déjà payé.

## Corrections

Un versement n'est jamais modifié ni supprimé. Un versement écrit par erreur est annulé par sa **contrepassation** :

```php
$payouts->reverse($payout->id, idempotencyKey: $payout->idempotencyKey.'-reversal', at: $clock->now());
```

La contrepassation est un versement du montant opposé, par la même méthode et la même référence, qui nomme le versement
qu'elle annule. Un versement n'est contrepassé qu'une fois — la table refuse une seconde contrepassation, même de deux
requêtes en même temps —, et une contrepassation n'est jamais contrepassée : on écrit plutôt de nouveau le bon
versement.

## Une commission corrigée après un versement

La commission d'une vente peut se révéler fausse une fois le consignataire payé : un taux mal saisi, une part
convenue de nouveau. Le versement et le relevé qu'il a réglé restent tels quels ; la correction est une écriture à
part :

```php
// ORD-1 sold a mug at 40.00 on a commission of 30 %: 28.00 were owed, and paid. The whole 40.00 was the artisan's.
$difference = $payouts->correctShare(
    reference: 'ORD-1',
    sku: 'MUG-7',
    consignor: Owner::consignor('artisan-bo'),
    share: Money::of(4000, Currency::of('CAD')),
    at: $clock->now(),
);
$entityManager->flush();

$difference->toDecimal(); // "12.00": the shop owes 12.00 more, and its commission is 12.00 less
```

- **`share` est ce que la vente doit au consignataire en tout**, dans la devise où elle a été faite, ses retours et
  les corrections antérieures comptés ; l'écriture tient la différence. Une seconde demande avec la même part est
  refusée, puisqu'il ne reste rien à corriger : la même correction envoyée deux fois n'est jamais écrite deux fois.
- **L'écriture nomme la vente** : sa référence, son SKU, le consignataire et la couche d'où la vente a pris des unités.
  Elle ne déplace aucune unité, ne rapporte rien, et sa commission est l'opposé de sa part.
- **Elle va au relevé de la période où elle est écrite** ; le relevé qui donnait la vente ne change pas et, émis de
  nouveau pour sa période, donne les mêmes lignes.
- **Le solde suit** : une correction à la hausse est due — payée au versement suivant —, une à la baisse fait que le
  consignataire doit à la boutique, comme un retour.
- **Un retour rend sa part** : quand des unités d'une vente corrigée reviennent, la correction les suit en proportion
  — un tiers des unités, un tiers de la correction, arrondi de sorte que la dernière unité prenne le reste —, dans une
  écriture à elle à côté de celle du retour.

La correction d'une vente qui ne doit rien au consignataire dans cette devise, des unités de la boutique ou vers une
part négative est refusée, et rien n'est écrit.

## Le solde

```php
$balance = $payouts->balance(Owner::consignor('author-17'), Currency::of('CAD'));

$balance->owed;     // from the ledger: the shares of the units sold and bought out, less those brought back, corrections counted
$balance->paid;     // the payouts, reversals deducted
$balance->balance;  // owed less paid
$balance->state;    // PayoutState::Due, PartlyPaid or Paid
```

| État | Quand |
|---|---|
| `Due` | Quelque chose est dû et rien n'a été versé. |
| `PartlyPaid` | Quelque chose a été versé, et quelque chose est encore dû. |
| `Paid` | Rien n'est dû : tout a été versé, ou rien n'a jamais été dû. |

Ce qui est dû est lu dans tout le grand livre, dans une devise, comme les relevés ; il n'attend pas un relevé. Le retour
d'un client après un versement peut rendre le solde négatif : le consignataire doit alors de l'argent à la boutique, et
l'état est `Paid`. Le bundle ne décide pas comment cela se règle — déduit du versement suivant, remboursé — : les
versements suivants sont plus petits, ou l'application écrit ce qui a été remboursé comme elle l'entend.

Les sommes comptent les écritures et les versements que cette requête a écrits et n'a pas encore validés par `flush` :
une vente et un versement d'une même requête se voient.
