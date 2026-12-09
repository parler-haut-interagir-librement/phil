<!-- phil-dev source-sha256=0258d3fcab727c732e1ad39f4aed67154384e9ba7c326a8a4685607f85c3c2cb -->
# Hausses de prix

Un prix haussé sur une offre s'applique tout de suite à quiconque s'abonne à partir de là. **Ses abonnés actuels
gardent le prix qu'ils paient tant qu'ils n'ont pas été avisés**, et la hausse ne s'applique à chacun d'eux pas plus tôt
que l'avis le permet ; ils peuvent la refuser, ce qui annule leur abonnement sans frais. Les valeurs par défaut suivent
l'article 11.2 de la Loi sur la protection du consommateur du Québec : un avis écrit au moins 30 et au plus 90 jours
avant la modification, et 30 jours après elle pour la refuser. Chaque boutique vérifie la loi là où elle vend, et règle
la [configuration](#configuration) en conséquence.

`Application\PriceIncreases` tient les étapes ; l'application envoie les avis.

## Annoncer une hausse

```php
use Phil\CommerceSubscriptionBundle\Application\PriceIncreases;
use Phil\Money\Currency;
use Phil\Money\Money;

$owed = $priceIncreases->announce('pro', Money::of(1_299, Currency::of('CAD')), new DateTimeImmutable('2027-03-01 00:00 UTC'), $clock->now());
$entityManager->flush();
```

- **Le moment où elle prend effet** tombe entre l'avis minimal et l'avis maximal à partir de maintenant, 30 et 90 jours
  par défaut ; sinon `announce()` lève `InvalidValue` et ne change rien.
- **Seul un prix plus élevé** dans la devise de l'offre est une hausse ; un prix plus bas se fixe avec
  `Offer::reprice()`, et s'applique à tous à leur prochaine commande.
- **L'offre change de prix tout de suite** : un nouvel abonné paie le nouveau prix dès le départ, puisque c'est le prix
  qu'il accepte.
- **Chaque abonnement qui se renouvelle à l'offre garde son prix** : ceux qui ne sont pas terminés et dont le palier
  actuel, ou le palier choisi pour le prochain renouvellement, est l'offre. Un prix plus bas gardé d'une hausse
  précédente reste. `announce()` rend le nombre d'abonnés à qui un avis est maintenant dû.

## Épargner les abonnés actuels

```php
$priceIncreases->spareCurrentSubscribers('pro', Money::of(1_299, Currency::of('CAD')));
```

L'offre change de prix pour les nouveaux abonnés seulement : chaque abonné actuel garde le prix qu'il paie **pour de
bon**, et aucun avis ne lui est dû. Une hausse ultérieure ne le touche pas.

## Envoyer les avis

```php
foreach ($priceIncreases->awaitingNotice(100) as $subscription) {
    $notice = $priceIncreases->noticeFor($subscription, $clock->now());
    $mailer->send(/* the notice, to $notice->payer ?? the subscriber's address */);
    $priceIncreases->noticeSent($subscription, $clock->now());
}

$entityManager->flush();
```

`noticeFor()` dit ce que l'avis annonce à l'abonné s'il est envoyé maintenant ; `noticeSent()` note qu'il l'a été. Un
avis s'envoie une fois par hausse : demandé de nouveau, ou pour un abonnement à qui aucun n'est dû, les deux lèvent
`SubscriptionRefused`.

| `PriceNotice` | Contient |
|---|---|
| `subscription`, `subscriber` | L'abonnement et son abonné, tels que l'application les a nommés |
| `payer` | Qui paie les renouvellements quand ce n'est pas l'abonné — l'acheteur d'un cadeau —, qui est avisé à sa place |
| `offerCode` | L'offre haussée |
| `currentPrice`, `newPrice` | Le prix que paie l'abonné, et le nouveau |
| `risesAt` | Le moment où le nouveau prix s'applique à lui |
| `refuseBy` | Jusqu'à quand il peut le refuser et annuler sans frais |

Selon l'article 11.2, l'avis est rédigé clairement et lisiblement, et ne contient que la nouvelle clause et l'ancienne
— ici les deux prix —, la date d'entrée en vigueur de la modification, et le droit de l'abonné de la refuser et
d'annuler sans frais jusqu'à `refuseBy`.

## Quand le nouveau prix s'applique

**Le nouveau prix s'applique une fois le moment annoncé venu et l'avis minimal écoulé depuis l'envoi de l'avis** :
avisé le 10 février d'une hausse annoncée pour le 1er mars, l'abonné paie l'ancien prix jusqu'au 12 mars. `risesAt` est
ce moment. La première commande que `Subscriptions::order()` passe à partir de là est au nouveau prix, et abandonne le
prix gardé. **Jamais avisé, un abonné ne paie jamais le nouveau prix**, quel que soit le moment annoncé.

Une seconde hausse annoncée avant que la première s'applique garde le prix le plus ancien, et doit un nouvel avis : la
première peut encore être refusée jusqu'à la fin de son propre délai.

## Refuser une hausse

```php
$priceIncreases->refuse($subscription, $clock->now());
```

De l'avis jusqu'à `refuseBy`, l'abonné peut refuser la hausse : l'abonnement est annulé à la fin de sa période payée —
tout de suite s'il est en souffrance — et n'est pas renouvelé, à moins d'être repris. Les fonctionnalités de l'abonné
sont relues. Après `refuseBy`, ou pour un abonnement qui n'a reçu aucun avis, `refuse()` lève `SubscriptionRefused`.
L'annulation reste ouverte en tout temps, hausse ou non.

## Ce qui abandonne aussi le prix gardé

- **Un changement vers un autre palier**, une fois en vigueur — au renouvellement, pendant un essai, ou payé
  sur-le-champ —, abandonne le prix gardé à l'ancien palier.
- **Un prix plus bas fixé depuis** avec `Offer::reprice()` est payé plutôt que le prix gardé.
- **Un abonnement terminé** ne garde rien, et aucun avis ne lui est dû.

## Configuration

```yaml
phil_commerce_subscription:
    price_increases:
        minimum_notice_days: 30   # the default
        maximum_notice_days: 90   # the default
        refusal_days: 30          # the default
```

| Clé | Type | Défaut | Effet |
|---|---|---|---|
| `price_increases.minimum_notice_days` | entier, de 0 à 365 | `30` | Combien de jours au moins séparent l'avis de la hausse |
| `price_increases.maximum_notice_days` | entier, de 0 à 365, pas moins que le minimum | `90` | Combien de jours au plus une hausse est annoncée d'avance |
| `price_increases.refusal_days` | entier, de 0 à 365 | `30` | Combien de jours après son entrée en vigueur l'abonné peut encore refuser la hausse |

## Stockage

Le prix gardé et l'avis vivent dans la ligne de l'abonnement de `phil_commerce_subscription`. Chaque colonne accepte
`NULL` ou a une valeur par défaut : la migration qui les ajoute à une table existante laisse ses lignes telles quelles.

| Colonne | Type | Contient |
|---|---|---|
| `kept_price` | `BIGINT`, nullable | Le prix gardé, en unités mineures de la devise de l'abonnement |
| `kept_price_offer` | `VARCHAR(64)`, nullable | L'offre à travers la hausse de laquelle il est gardé |
| `price_increase_at` | `DATETIME`, nullable | Le moment où la hausse prend effet au plus tôt ; `NULL` tant qu'il est gardé pour de bon |
| `price_notice_owed` | `BOOLEAN`, faux par défaut | Si l'abonné doit encore être avisé |
| `price_notice_at` | `DATETIME`, nullable | Le moment où l'abonné a été avisé de la dernière hausse |
| `price_rises_at` | `DATETIME`, nullable | Le moment où cette hausse s'applique à lui ; gardé ensuite, le temps qu'il peut la refuser |

`Application\Contract\PriceIncreaseRepository` lit les abonnements que concerne une hausse et ceux à qui un avis est
dû ; `Infrastructure\Doctrine\DoctrinePriceIncreaseRepository` est son adaptateur Doctrine.
