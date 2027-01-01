<!-- phil-dev source-sha256=e0f80bcf202d66925aa8d568ffb522928f7561884b68c61a0779ffd1e700a740 -->
# Retours

## Le parcours d'un retour

```text
requested → authorized → received → resolved
requested, authorized → awaiting information → requested
requested, awaiting information, authorized → rejected, cancelled
authorized → expired
```

```php
$return = $returns->request($order, [
    ['line' => 'product:TEA-1', 'quantity' => 2, 'reason' => ReturnReason::Defective],
    ['line' => 'product:MUG', 'quantity' => 1, 'reason' => ReturnReason::ChangedMind],
], $clock->now());

$returns->authorize($return->id, $clock->now());          // or reject($id, 'Opened and used', $at), cancel($id, $at),
                                                          // askForInformation($id, 'A photo, please', $at)
$returns->receive($return->id, [
    'product:TEA-1' => ItemCondition::Resellable,
    'product:MUG' => ItemCondition::Damaged,
], $clock->now());
$settlement = $returns->refund($return->id, $clock->now());   // or credit($id, $customer, $at), exchange($id, $newOrder, $at)
```

Une ligne est nommée comme la commande la nomme, `type:id`. Une demande est refusée pour une commande qui n'est pas
passée, au-delà de `window_days`, pour une ligne que la commande n'a pas, pour une partie d'un de ses ensembles, ou
pour plus d'unités qu'il n'en reste une fois comptés les autres retours de la commande — sauf ceux qui sont refusés,
annulés ou expirés.

**Deux demandes d'une même commande faites en même temps ne retiennent jamais les mêmes unités.** Chacune prend le
verrou des retours de la commande avant de les lire, par `ReturnRepository::lockOrder()` : avec Doctrine, la ligne de
la commande dans `phil_commerce_return_order_lock`, sous une version. Le vidage de la seconde demande est refusé —
l'`OptimisticLockException` de Doctrine, ou `UniqueConstraintViolationException` quand les deux étaient les premières
de la commande —, et l'appelant reprend cette unité de travail dans un nouveau gestionnaire d'entités : la demande
compte alors le retour de la première, et elle est refusée au-delà de ce qui reste.

Au comptoir, les mêmes étapes se suivent d'un coup.

| Étape | Ce qu'elle fait |
|---|---|
| `request($order, $lines, $at, $requester)` | Évalue les lignes et retient leurs unités ; un demandeur — l'identifiant stable du client — est soumis à la limite de débit quand `rate_limiter` en nomme une |
| `askForInformation($id, $note, $at)` | Depuis demandé ou autorisé : la note dit ce dont la boutique a besoin, en 1 à 255 caractères ; `provideInformation($id, $at)` le remet à l'état demandé |
| `authorize()`, `reject()`, `cancel()` | Un refus dit pourquoi ; un retour en attente d'information peut être refusé ou annulé |
| `expire($now)` | Fait expirer les retours autorisés depuis plus de `expiry_days` dont la marchandise n'est jamais venue, et libère leurs unités ; une tâche planifiée l'appelle ; rien quand `expiry_days` est `null` |
| `label($id, $at, $replace)` | Demande à l'adaptateur `ReturnLabels` l'étiquette d'un transporteur pour un retour autorisé, et garde son transporteur, son numéro de suivi et son fichier |
| `receive()`, puis `refund()`, `credit()` ou `exchange()` | Voyez plus bas |
| `anonymize($id)` | Efface la note — un refus, une question —, en gardant ce dont les comptes ont besoin |

### Le délai

`window_days` compte depuis le passage de la commande ou, avec `window_from: shipped`, depuis sa dernière expédition,
que connaît `phil/commerce-logistics-bundle` ; une commande dont rien n'a encore été expédié compte depuis son passage.
Le dernier moment du délai est compris.

## Ce que vaut un retour

Chaque unité vaut sa part de ce qu'a coûté sa ligne de commande : le sous-total de la ligne, ses promotions et ses
taxes — sauf les ajustements neutres, déjà compris dans le prix —, divisé entre ses unités à l'unité mineure la plus
proche. Une ligne retournée en plusieurs retours est partagée de sorte que les parts s'additionnent pour donner la
ligne : ses unités sont numérotées, chacune a sa part, et un retour prend les premiers numéros qu'aucun autre retour ne
garde. Une ligne de 2,00 pour 3 unités, retournée une unité à la fois, donne 0,67, 0,66 et 0,67. Un retour annulé ou
refusé laisse ses numéros au suivant, avec leurs cents. Les
pourboires et tout ce qui n'est sur aucune ligne ne sont pas rendus ; la livraison suit [sa propre
règle](#la-livraison).

Les frais de remise en stock, `restocking_fee` parties par million, sont retenus sur les lignes dont la raison n'est pas
la faute de la boutique — `ChangedMind`, `Other` ; jamais sur `Defective`, `Damaged`, `WrongItem` ou `NotAsDescribed`.
Une unité reçue `Missing` ne vaut rien. Les frais sont arrondis à l'unité mineure la plus proche sur chaque ligne de
chaque retour : 3 unités valant 10,05 à 10 % rendent 9,04 en un seul retour, et 9,03 en trois.

### Les ensembles

Un ensemble — une boîte assemblée une fois et vendue comme un seul produit, un produit composé de
`phil/commerce-catalog-bundle` — est une seule ligne de la commande : ses unités reviennent en entier. Une demande qui
nomme une de ses parties est refusée :

```text
In the order A-1, product:DICE came in the set product:BOX: the set comes back whole, never a part of it.
```

Le port `SetParts` dit quelles lignes sont des ensembles ; `CatalogSetParts` lit le catalogue quand il est enregistré.

### Les promotions spéciales

Une promotion spéciale — un prix pour des produits achetés ensemble, un prix de lot de `phil/commerce-promotions-bundle`
— garde une ligne par produit, chacune avec sa part du rabais. Un produit retourné seul est rendu à sa valeur moins le
rabais de la promotion, qui disparaît : les produits gardés sont payés en entier.

| Commande | Retour | Rendu |
|---|---|---|
| Un livre à 30,00 et des dés à 20,00, 40,00 ensemble | Le livre | 30,00 − 10,00 = 20,00 ; les dés coûtent 20,00 |
| La même | Puis les dés | 20,00 ; 40,00 en tout, ce qui a été payé |
| Deux paires, 80,00 | Un livre | 30,00 − 10,00 : une promotion brisée, l'autre gardée |

- **La valeur de la ligne** est sa part de ce qu'a coûté la ligne de commande, le rabais de la promotion remis, plus la
  taxe que ce rabais a épargnée.
- **Le retour se voit imputer** la part du rabais de chaque promotion, taxes comprises, que brisent les unités revenues
  jusqu'ici : la part de la plus retournée de ses lignes, arrondie à la hausse, moins ce que les retours précédents
  qui retiennent encore leurs unités se sont vu imputer. Elle est gardée sur le retour, par l'origine de
  l'ajustement, `specialCharges()`.
- **Les imputations ne font jamais passer les lignes sous zéro** : un retour ne vaut jamais moins que rien à cause
  d'elles.

Le port `SpecialDiscounts` dit quels ajustements de promotion sont des promotions spéciales ; `PromotionSpecials` lit
les promotions quand elles sont enregistrées. Sans lui, chaque rabais reste sur sa ligne, comme dans la part décrite
plus haut.

### La livraison

Les frais de livraison — les ajustements de livraison de la commande qui ne sont sur aucune ligne, leurs exonérations
comprises, sauf des frais déjà compris dans les prix — sont rendus une fois par commande, avec le premier retour
retenant des unités que `delivery_refund` laisse les rendre :

| `delivery_refund` | Rendue avec |
|---|---|
| `never` | Aucun retour |
| `shops_fault`, la valeur par défaut | Un retour dont chaque ligne est la faute de la boutique, ou celui qui rapporte chaque unité restante de la commande |
| `whole_order` | Seulement le retour qui rapporte chaque unité restante de la commande |

Elle s'ajoute à la valeur du retour, `deliveryRefund()` ; un retour refusé, annulé ou expiré laisse le suivant la
rendre.

**Ses taxes sont rendues avec elle**, à part, `deliveryTaxes()` : les ajustements de taxe de la commande qui ne sont sur
aucune ligne et dont l'origine est `shipping`, que pose `ShippingTaxProcessor` de `phil/commerce-logistics-bundle` ; une
taxe déjà comprise dans les prix est dans les frais. Elles sont rendues telles que facturées, en entier : quand une
promotion a réduit la livraison, elles ont été calculées sur les frais réduits. Une application qui taxe elle-même la
livraison donne cette origine à ses ajustements.

| Commande | Rendu pour la livraison |
|---|---|
| Une livraison de 10,00, taxée 0,50 et 1,00 | 10,00 et 1,50 |
| La même, réduite à 8,00 par une promotion, taxée 0,40 et 0,80 | 8,00 et 1,20 |

## Remise en stock

À la réception, chaque service `Restocking` est appelé pour remettre en place les unités reçues `Resellable`. Le module
ne garde lui-même aucun stock. Il reçoit la référence de la ligne de commande, relue par
`SellableReference::fromValue()` : l'empreinte d'une ligne configurée y reste, et ce qui retourne sur la tablette est
son vendable `unconfigured()`.

Avec `phil/commerce-logistics-bundle`, `logistics_restocking` les remet dans son stock par `LogisticsRestocking` :

```yaml
phil_commerce_returns:
    logistics_restocking:
        location: returns   # or ~ for where each SKU left from
```

- **Une ligne de produit seulement.** Les unités du produit de la ligne retournent par `Stock::returnFromCustomer()`,
  sous la commande du retour ; un autre vendable, ou un *SKU* que le stock n'a jamais réservé pour la commande — un
  *SKU* qu'il ne suit pas —, ne remet rien en stock.
- **Où elles vont** : l'emplacement configuré — une zone de retours — ou, sans emplacement, celui d'où sont parties les
  unités de la commande pour ce *SKU* qui ne sont pas toutes revenues, la première de ces réservations d'abord.
- **Au coût auquel elles sont parties.** Avec le calcul des coûts du module de logistique activé, les unités reviennent à
  leur part de ce qu'ont coûté les sorties du *SKU* pour la commande, jamais au coût du jour, sous l'une ou l'autre
  méthode — voyez la documentation du calcul des coûts du module de logistique.
- Le stock refuse les unités au-delà de ce qui est parti et n'est pas encore revenu ; le refus fait échouer la
  réception, qui n'enregistre rien.
- L'activer sans `PhilCommerceLogisticsBundle` enregistré fait échouer la construction du conteneur.

## Règlement

| Règlement | Ce qui se passe |
|---|---|
| `refund()` | La valeur retourne aux paiements terminés de la commande, le plus récent d'abord, chacun jusqu'à ce qu'il peut encore rembourser — sauf les paiements de méthode `exchange` ; ce qu'aucun ne peut prendre devient le manque du règlement |
| `credit()` | La valeur devient le crédit en magasin du client, par `phil/commerce-stored-value-bundle` |
| `exchange()` | La valeur paie une commande passée dans la même devise, comme un paiement du noyau de méthode `exchange` ; ce que cette commande ne prend pas est remboursé |

`Settlement` donne la valeur, chaque remboursement et son paiement, le manque, le crédit, le paiement d'échange et les
remboursements qui ont échoué. L'échange qui paie la nouvelle commande en entier l'annonce, comme le paiement d'un
processeur : le noyau envoie `OrderPurchased` une fois. Les remboursements passent par `Payments::refund()` du noyau, chacun sous la clé
d'idempotence `<id du retour>:<id du paiement>`, la même à chaque essai, pour qu'un processeur sollicité de nouveau ne
rembourse qu'une fois : le remboursement d'un processeur est enregistré quand arrive sa notification.

- **Un paiement de méthode `exchange` n'est jamais remboursé en argent.** Sa valeur vient d'un retour précédent ; le
  rembourser ne déplacerait rien. Sa part reste dans le manque, que l'application rend comme elle le décide — en
  crédit en magasin, par exemple.
- **Un processeur qui échoue est sauté, sans retour arrière.** Les remboursements envoyés aux autres processeurs ne
  peuvent pas être rappelés : l'échec va donc dans `Settlement::$failures` — le paiement, le montant et l'exception —
  et sa part passe aux paiements suivants, ou au manque. Le retour est réglé avec les remboursements qui sont partis,
  et l'application retente elle-même la partie qui a échoué, avec `Payments::refund()` et une clé d'idempotence à
  elle.

La note de crédit d'un retour, partie de ligne comprise, est `ReturnCreditNotes::issue()` — voyez
[Notes de crédit et bordereaux](credit-notes-and-slips.md).

## Les raisons de la boutique

Les raisons du module — défectueux, endommagé, mauvais article, non conforme à la description, changement d'avis,
autre — disent si la boutique est fautive, ce qui décide des frais de remise en stock et du remboursement de la
livraison. Une boutique tient sous elles une liste plus fine, la sienne, dans `shop_reasons.reasons`, par code :
« disque rayé » sous `damaged`, « pièce manquante » sous `defective`.

```yaml
phil_commerce_returns:
    shop_reasons:
        required_from_staff: true
        reasons: { scratched_disc: damaged, missing_parts: defective }
```

Une ligne en nomme une par `shop_reason`, et reçoit la raison du module qui est sous elle ; une ligne qui nomme à la
fois une `shop_reason` et une autre `reason` est refusée. `ShopReasons::all()` les liste dans l'ordre de la boutique,
pour une liste où choisir, et `ShopReason::labelKey()` donne la clé du libellé de chacune,
`phil_commerce_returns.shop_reason.<code>`, que l'application traduit ; un bordereau imprime ce libellé, ou la raison
du module quand la boutique n'en a donné aucun.

```php
$returns->request($order, [['line' => 'product:CD', 'quantity' => 1, 'shop_reason' => 'scratched_disc']], $at, byStaff: true);
```

Avec `required_from_staff`, la valeur par défaut, un retour demandé avec `byStaff: true` — au comptoir, depuis
l'administration — nomme une des raisons de la boutique pour chaque ligne, ou est refusé. Une intégration, ou un client
depuis le site de la boutique, peut encore donner la raison du module seule.

## Retours sans reçu

Un retour nomme sa commande, pour que ce qu'il rend soit ce qui a été payé. Sans reçu (LS-11), rien ne dit ce qui a été
payé, ni que la marchandise a été achetée ici : elle est refusée sauf si `receiptless.mode` l'accepte.

```yaml
phil_commerce_returns:
    receiptless:
        mode: credit_or_exchange   # refused, credit_or_exchange or refund
        price_days: 30             # each unit at its lowest price over these days
        period_days: 30            # a customer's returns without a receipt counted over these days
        max_returns: 1             # how many per period; ~ for no bound
        max_value: 10000           # what they come to per period, in minor units; ~ for no bound
```

```php
$return = $returns->requestWithoutReceipt($customer, Currency::of('CAD'), [
    ['line' => 'product:DICE', 'quantity' => 2, 'reason' => ReturnReason::ChangedMind],
], $at, byStaff: true);
```

- **Chaque unité vaut le plus bas prix auquel elle s'est vendue** pendant `price_days`, que donne le `RecentPrices` de
  l'application : une unité achetée en solde ne revient jamais à son plein prix. Un article qui ne s'est pas vendu
  pendant ces jours, ou pas dans cette devise, est refusé. Les frais de remise en stock s'appliquent comme à tout
  retour.
- **Chaque client est borné** sur `period_days` : `max_returns` retours, un par défaut, et `max_value` dans la devise du
  retour ; un retour refusé, annulé ou expiré n'est pas compté. Les retours sans reçu du client sont verrouillés avant
  d'être comptés, comme ceux d'une commande, pour que deux demandés en même temps ne passent jamais tous deux la borne.
- **Aucun argent ne sort de la caisse par défaut** : en `credit_or_exchange`, `refund()` est refusé et le retour se
  règle par `credit()` ou `exchange()` ; en `refund`, `refund()` ne trouve aucun paiement pour le reprendre, et toute la
  valeur est le manque du règlement, que la caisse paie. Ce qu'un échange ne prend pas est aussi le manque : en
  `credit_or_exchange`, rendez-le en crédit en magasin, avec `StoreCredits::grant()`, jamais en argent.

Un tel retour est gardé sous le numéro de commande `no-receipt:` suivi de l'identifiant du client, de 1 à 53 caractères
visibles : `ReturnRepository::returnsOf('no-receipt:'.$customer)` les liste, et `ReturnRequest::isReceiptless()` les
reconnaît. Il n'a pas de note de crédit, qui demande un reçu.

## Retours sans compte

Une cliente qui a acheté sans compte n'a pas de compte pour ouvrir les retours de sa commande : `GuestReturns`,
enregistré avec `guest_returns`, les ouvre avec le numéro de commande et le courriel donné au paiement, que
l'application fournit par son `GuestContacts`.

1. `open($number, $email, $at)` compare le courriel, sans espaces autour et en minuscules, à celui au dossier, et
   donne le jeton d'un lien signé qui ouvre les retours de la commande pendant `link_minutes`, un jour par défaut.
   L'application envoie le lien au courriel au dossier et affiche seulement qu'un lien a été envoyé, si la commande
   correspond : qui connaît un numéro et un courriel ne tient pas la boîte aux lettres.
2. `order($token, $at)`, `returns($token, $at)` et `request($token, $lines, $at)` lisent ensuite la commande, listent
   ses retours — pour en reprendre un à partir du reçu — et en demandent un, comme `Returns::request()`, délai et
   quantités restantes compris.

Une commande inconnue, une commande achetée avec un compte, une commande sans courriel au dossier et un courriel qui ne
correspond pas reçoivent tous le même refus, `ReturnRefused::guestNotFound()`, après le même travail : le refus ne
distingue pas un mauvais courriel d'un mauvais numéro. Une commande achetée avec un compte passe par le compte ; son
lien est refusé lui aussi.

Avec `guest_returns.rate_limiter`, chaque numéro de commande est soumis au limiteur avant toute lecture, pour que la
recherche de courriels pour une commande s'arrête là ; une fabrique partagée avec `rate_limiter` compte les liens et
les demandes d'une commande sans compte dans un même budget, le demandeur de `Returns::request()` étant `guest:` et le
numéro.

Le jeton est `<numéro>.<expiration>.<courriel>.<signature>` : le numéro en base64url sans remplissage, une heure Unix,
le condensé du courriel, et un HMAC-SHA256 des trois sous une clé dérivée de `guest_returns.secret` par HKDF et
l'étiquette `phil_commerce_returns.guest_link`. Le condensé est le SHA-256 du courriel, sans espaces autour et en
minuscules, sous une clé à lui — l'étiquette `phil_commerce_returns.guest_link.email` —, pour qu'un lien trouvé dans un
journal ne confirme aucun courriel deviné.

**Un lien appartient au courriel pour lequel il a été demandé.** Chaque usage compare son condensé au courriel que
`GuestContacts` donne à ce moment-là : dès que le courriel de la commande est corrigé, ou effacé, les liens envoyés
avant n'ouvrent plus rien. `GuestContacts` n'est interrogé que pour un lien signé ici et non expiré.

Un lien d'une autre forme, d'un autre secret, d'un autre courriel ou expiré reçoit
`ReturnRefused::guestLinkInvalid()`. Changer le secret ferme tous les liens donnés.

## Étiquettes

`label()` demande à l'adaptateur `ReturnLabels` de l'application — celui d'un transporteur, qui connaît le compte de la
boutique et l'adresse du client — l'étiquette d'un retour autorisé. Le `ReturnLabel` qu'il rend — un transporteur et un
numéro de suivi en ASCII visible, et la référence propre à l'adaptateur vers le fichier de l'étiquette — est gardé sur
le retour, `label()`, et imprimé sur son bordereau. Sans adaptateur, `label()` est refusé.

Demandée de nouveau, `label()` rend la même étiquette ; `replace: true` en achète une autre, si elle est perdue ou
expirée. Deux demandes au même instant peuvent encore en acheter deux : faites envoyer à l'adaptateur l'identifiant du
retour comme clé d'idempotence — et, pour un remplacement, cet identifiant suivi du numéro de suivi de l'étiquette
remplacée.

## Données personnelles

Avec phil/privacy-bundle 0.6.4 ou plus récent, `ReturnsPrivacy` participe aux demandes d'un client en tant que module
`commerce.returns`, sans rien à configurer. La personne concernée est le `customer` des commandes, comparé octet par
octet : `ann` n'est pas `Ann`. La commande d'un invité, qui n'a pas de client, n'est trouvée par aucune demande.

L'export donne chaque retour : ses lignes et leurs raisons, son état, son règlement, sa valeur, sa note et le suivi de
son étiquette. L'effacement vide les notes et les étiquettes, et remplace le client par un même pseudonyme aléatoire
dans les retours sans reçu, leur verrou et leurs notes de crédit ; les numéros et les montants restent, pour la
comptabilité.

Les retours d'une commande sont trouvés par le client qu'elle nomme : une application qui retire le client de ses
commandes le fait une fois l'effacement de ce module déclaré fait. C'est aussi à l'application de supprimer le PDF d'une
étiquette, qu'elle garde.

## Événements

Avec un répartiteur d'événements, chaque étape est annoncée, avec des identifiants, des états et des montants
seulement ; un écouteur — le stock, une notification, les comptes — lit le reste dans son stockage.

| Événement | Quand |
|---|---|
| `ReturnStateChanged` | Chaque étape : demandé (depuis aucun état), autorisé, renvoyé pour information, demandé de nouveau, refusé, annulé, reçu, réglé, expiré — le retour, la commande, l'état avant et après, le moment |
| `ReturnSettled` | Après le `ReturnStateChanged` du règlement : le retour, la commande, le règlement, la valeur |
| `ReturnCreditNoteIssued` | Une note de crédit émise : son numéro, le retour, la commande, son total |
