<!-- phil-dev source-sha256=cac538b081e159304d5b4e63dac57693b884e1ec201b5088aefa7984b6cc3390 -->
# Paiements

Une commande passée est payée par un ou plusieurs paiements, chacun par un mode dont la passerelle parle à un
processeur. **Le montant appartient au serveur, et l'état au processeur** : un paiement n'avance que lorsqu'une
notification vérifiée par sa passerelle le dit, jamais quand l'acheteur revient à la boutique.

| Type | Rôle |
|---|---|
| `Domain\Model\Payment` | Un paiement : la commande, le mode, le montant, le montant autorisé, le montant remboursé, l'état, la référence du processeur |
| `Domain\Payment\PaymentState` | `New`, `Processing`, `Authorized`, `Completed`, `Failed`, `Cancelled`, `Abandoned`, `Refunded`, `Disputed`, `ChargedBack` |
| `Domain\Payment\PaymentEvent` | Ce que dit une notification : `Processing`, `Authorized`, `Captured`, `Failed`, `Cancelled`, `Refunded`, `DisputeOpened`, `DisputeWon`, `DisputeLost`, et `Ignored` pour un événement sur lequel la boutique n'agit pas |
| `Domain\ValueObject\PaymentNotification` | Une notification vérifiée : son identifiant, la référence du processeur, l'événement, le montant d'un remboursement ou d'une capture ; ou, faite par `ignored()`, son identifiant et le type du processeur d'un événement sur lequel la boutique n'agit pas |
| `Domain\ValueObject\PaymentStart` | Ce avec quoi l'acheteur continue : la référence du processeur, une page ou un secret client |
| `Domain\ValueObject\OrderPayments` | Les paiements d'une commande additionnés : capturé, rendu, net, à payer, état |
| `Domain\Payment\OrderPaymentState` | `Unpaid`, `PartiallyPaid`, `Paid`, `PartiallyRefunded`, `Refunded` |
| `Application\Payments` | Commence les paiements, prépare et demande les prélèvements sans l'acheteur, abandonne ceux que l'acheteur a laissés, applique les notifications, demande les captures et les remboursements, additionne une commande |
| `Application\Port\PaymentGateway` | Port : un processeur, implémenté par l'application ou par un paquet par processeur |
| `Application\Port\CapturingGateway` | Port : un processeur dont les paiements sont autorisés d'abord et capturés plus tard, en partie ou en entier |
| `Application\Port\OffSessionGateway` | Port : un processeur qui prélève un moyen de paiement que l'acheteur a enregistré, sans lui |
| `Application\Port\DeclaresCapabilities` | Port : ce que peut faire le processeur d'une passerelle, tel qu'il est configuré |
| `Domain\ValueObject\SavedPaymentMethod` | Un moyen enregistré chez le processeur : le moyen et les références du processeur pour le client et pour le moyen de paiement |
| `Domain\ValueObject\GatewayCapabilities` | Les cas de `GatewayCapability` que déclare une passerelle : `Refund`, `PartialRefund`, `DelayedCapture`, `PartialCapture`, `OffSessionCharge` |
| `Infrastructure\Doctrine\OffSessionCharges` | Prélève sans l'acheteur un moyen enregistré, une fois par clé, et reprend un prélèvement interrompu |
| `Infrastructure\Http\PaymentWebhookController` | Reçoit les notifications des processeurs |

## Payer une commande

```php
use Phil\CommerceBundle\Application\Payments;

// $payments: Payments, from the container; $order: a placed order
[$payment, $start] = $payments->start($order, 'card', $clock->now());          // all that is left to pay
[$deposit] = $payments->start($order, 'card', $clock->now(), $depositAmount);  // or part of it

$orders->add($order);    // nothing is committed by Payments
$entityManager->flush(); // the application commits its unit of work

// The buyer goes on with $start->redirectUrl, or the processor's script with $start->clientSecret.
```

- **Seule une commande passée est payée** ; un panier lève `PaymentRefused`.
- **Seulement par un moyen que son canal accepte** : un canal qui nomme ses moyens de paiement refuse tout autre par
  `PaymentRefused::notAcceptedThere()`, avant qu'un paiement soit créé
  ([channels.md](channels.md#moyens-de-paiement-et-modes-de-livraison)).
- **Le montant vaut par défaut ce qui reste à payer** (`OrderPayments::payable()`) : le total moins chaque paiement
  qui tient ou peut encore tenir de l'argent — nouveau, en cours, autorisé, complété ou contesté, moins ce qui en a été
  remboursé. Un paiement échoué, annulé ou abandonné libère sa part. Un montant supérieur à zéro et au plus égal à ce
  reste est accepté, ce qui fait des **paiements fractionnés** une suite d'appels à `start()` ; tout autre montant
  lève `PaymentRefused`, et une autre devise lève `CurrencyMismatch`.
- **La passerelle du mode** remet le paiement à son processeur et répond avec un `PaymentStart` ; le paiement garde
  la référence du processeur et devient `Processing`.
- **Deux paiements commencés en même temps ne peuvent pas prendre tous deux la même part.** Chaque début est compté
  sur la commande (`Order::countPaymentStart()`, colonne `payments_started`), ce qui fait avancer sa version. Quand
  deux requêtes commencent un paiement sur la même copie de la commande, le second commit échoue avec
  l'`OptimisticLockException` de Doctrine et son paiement n'est pas stocké. L'application y répond comme à un
  conflit, et l'acheteur recommence sur la commande à jour. Le processeur peut avoir créé un paiement pour le début
  refusé ; aucune notification ne nommera jamais un paiement stocké pour lui, et le *webhook* répond 404 à toute
  notification qui arrive.

## Un paiement que l'acheteur a abandonné

Un paiement nouveau ou en cours tient sa part de la commande jusqu'à ce que son processeur dise qu'il a échoué ou a
été annulé. Un acheteur qui quitte la page du processeur ne fait souvent venir aucune notification ; l'application
l'abandonne donc :

```php
$payments->abandon($payment);                                       // the buyer came back without paying
$payments->abandonStale($order, $clock->now()->modify('-1 hour'));  // every new or processing payment older than that
```

- **Un paiement abandonné libère sa part** : `payable()` ne le compte plus, et une nouvelle tentative peut prendre le
  solde. `abandonStale()` retourne les paiements qu'il a abandonnés ; l'appeler avant chaque nouvelle tentative, ou
  selon un horaire, évite qu'un passage à la caisse laissé par l'acheteur bloque la commande pour toujours.
- **Seul un paiement nouveau ou en cours est abandonné** ; tout autre lève `PaymentRefused`.
- **Une notification tardive s'applique quand même.** Si le processeur capture finalement un paiement abandonné, la
  capture est enregistrée et le paiement compte de nouveau ; quand la commande a été payée autrement entre-temps,
  `OrderPayments::overpaid()` montre l'excédent à rembourser. Choisissez un délai d'`abandonStale()` plus long que
  l'expiration d'un passage à la caisse chez le processeur, pour que cela reste rare.

## Notifications

`Payments::notify(string $method, string $payload, array $headers)` demande à la passerelle du mode de vérifier et
de lire la notification, trouve le paiement par la référence du processeur, et applique l'événement. Elle retourne l'issue, le paiement, si
un a été trouvé, et la notification telle que la passerelle l'a lue.

| Issue | Quand |
|---|---|
| `Applied` | Le paiement a avancé |
| `AlreadyApplied` | L'identifiant de la notification a déjà été appliqué : une répétition ne change rien |
| `Refused` | L'événement ne s'applique pas au paiement dans son état actuel ; rien ne change |
| `UnknownPayment` | Aucun paiement du mode sous cette référence, pas encore ou pas du tout |
| `Ignored` | La passerelle a lu un événement sur lequel la boutique n'agit pas : aucun paiement n'est cherché, rien ne change |

Une passerelle qui ne peut pas vérifier ou lire une notification lève `InvalidNotification`. Une passerelle qui
vérifie la notification d'un événement sur lequel la boutique n'agit pas — un client créé, un virement envoyé —
retourne `PaymentNotification::ignored($id, $type)`, pour que le processeur sache qu'elle a été reçue et cesse de
l'envoyer.

| Événement | De | Vers |
|---|---|---|
| `Processing` | `New` | `Processing` |
| `Authorized` | `New`, `Processing`, `Abandoned` | `Authorized` |
| `Captured` (avec le montant capturé, ou sans pour le paiement entier) | `New`, `Processing`, `Authorized`, `Abandoned` | `Completed` |
| `Failed`, `Cancelled` | `New`, `Processing`, `Authorized`, `Abandoned` | `Failed`, `Cancelled` |
| `Refunded` (avec son montant) | `Completed` | `Completed`, ou `Refunded` quand il ne reste rien |
| `DisputeOpened` | `Completed` | `Disputed` |
| `DisputeWon` | `Disputed` | `Completed` |
| `DisputeLost` | `Disputed` | `ChargedBack` |
| `Ignored` | aucun : `Payment::apply()` la refuse | |

Un remboursement de plus que ce qui reste, de zéro, d'un montant négatif ou dans une autre devise que celle du
paiement est refusé comme un passage que la table ne liste pas : l'issue est `Refused`, et le *webhook* répond 204.
Une capture de plus que le montant du paiement, de zéro ou dans une autre devise l'est aussi.

## Le point de terminaison des webhooks

Avec DoctrineBundle, le bundle enregistre `PaymentWebhookController`, que l'application route avec un attribut
`method` :

```yaml
# config/routes/phil_commerce.yaml
phil_commerce_payment_webhook:
    path: /commerce/webhooks/{method}
    controller: Phil\CommerceBundle\Infrastructure\Http\PaymentWebhookController
    methods: [POST]
    requirements: { method: '[a-z][a-z0-9_]{0,31}' }
```

| Réponse | Quand | Ce que fait un processeur |
|---|---|---|
| 204 | Appliquée, déjà appliquée, refusée par l'état du paiement, ou ignorée | Cesse de l'envoyer |
| 400 | La passerelle ne la vérifie pas ou ne la lit pas | Réessaie, puis abandonne |
| 404 | Aucune passerelle pour le mode, ou pas encore de paiement sous la référence du processeur | Réessaie |
| 413 | Un corps de plus de 1 Mio (`PaymentWebhookController::MAX_BYTES`), lu jusqu'à un octet au-delà et pas plus loin, ou annoncé tel par son `Content-Length` et refusé sans être lu | Abandonne |

Le changement est validé avant le 204 : une notification dont la réception est confirmée n'est jamais perdue. Une notification ignorée
ne valide rien et est journalisée au niveau `info` du service `logger`, s'il y en a un, avec son identifiant, le type
de l'événement chez le processeur et le mode : rien de la charge utile, donc aucun renseignement personnel. Excluez
la route de la protection CSRF et de l'authentification : la vérification de la signature par la passerelle est ce
qui admet une notification.

## Remboursements

`Payments::refund(Payment $payment, Money $amount, string $idempotencyKey)` demande à la passerelle du paiement de
rembourser une partie ou la totalité de ce qui reste d'un paiement complété, avec une clé qui reste la même pour chaque
tentative d'un même remboursement. **Le remboursement est enregistré quand la notification du
processeur le confirme**, pas quand il est demandé : le processeur peut le refuser, ou prendre du temps. Un
remboursement dont le paiement a déjà appliqué la clé, comme le fait aussitôt une passerelle qui est son propre
processeur, a été fait : redemandé, il ne fait rien et ne refuse rien, même quand ce qui reste ne le couvre plus. Un
remboursement accordé par une personne et exécuté par une autre passe par `Refunds` ([refunds.md](refunds.md)).

## Capturer plus tard

Un processeur peut autoriser un paiement d'abord et le capturer plus tard — une fois la commande emballée, pesée ou
expédiée en partie — pour une partie ou la totalité de ce qu'il a autorisé, et libérer le reste en faveur de
l'acheteur. Sa passerelle implémente `CapturingGateway`, une `PaymentGateway` avec une méthode de plus.

`Payments::capture(Payment $payment, Money $amount)` demande à la passerelle d'un paiement `Authorized` de capturer un
montant au-dessus de zéro et d'au plus celui du paiement. Elle refuse, par `PaymentRefused`, un paiement dans tout
autre état, un montant hors de ces bornes et une passerelle qui n'est pas une `CapturingGateway` ; un montant dans une
autre devise lève `CurrencyMismatch`. **Rien ne change avant que la notification du processeur dise qu'il a
capturé** : une notification `Captured` avec le montant capturé complète le paiement.

Un paiement **capturé pour moins que ce qui a été autorisé ne retient que ce qui a été capturé** : `Payment::$amount`
y est ramené, `Payment::$authorized` garde ce qui a été autorisé, et le reste, libéré par le processeur, redevient à
payer sur la commande (`OrderPayments::payable()`) et n'est plus remboursable. Une notification de capture sans
montant, ou pour le montant entier, capture le paiement entier.

```php
$payments->capture($payment, Money::of(4_250, Currency::of('CAD'))); // 42.50 of the 50.00 authorized
$entityManager->flush();
```

## Prélever un moyen enregistré sans l'acheteur

Une campagne de sociofinancement prélève son solde quand elle se termine ; un plan de versements prélève chaque
versement à sa date : l'acheteur a enregistré un moyen de paiement chez le processeur, a accepté ces prélèvements, et
n'est pas là quand ils sont faits. La passerelle d'un tel processeur implémente `OffSessionGateway`, une
`PaymentGateway` avec une méthode de plus.

**`OffSessionCharges::charge()` le prélève une seule fois, même appelée plusieurs fois.** Elle valide en base un
paiement de la commande passée, pour ce qui reste à payer ou une part, puis demande à la passerelle du moyen enregistré
de le prélever. Elle refuse, par `PaymentRefused` et avant de rien stocker, une commande qui n'est pas passée, un moyen
que son canal n'accepte pas, un montant hors de ce qui reste, une passerelle qui n'est pas une `OffSessionGateway` et
une qui ne déclare pas `OffSessionCharge`. Le paiement est ensuite en traitement, **son état venant des notifications du
processeur** comme pour tout autre : une carte que la banque refuse, ou qui demande à l'acheteur de s'authentifier, fait
échouer le paiement et libère sa part de la commande. Quand le processeur refuse aussitôt le prélèvement sans rien
prendre — un client inconnu —, le paiement revient `Failed`, et aucune notification ne suit.

Un `SavedPaymentMethod` tient le moyen et les références du processeur pour le client et pour le moyen de paiement —
jamais un numéro de carte. L'application le garde avec le consentement de l'acheteur : ce qui est prélevé, quand, et
comment le retirer.

```php
use Phil\CommerceBundle\Domain\Exception\ChargeNotConfirmed;
use Phil\CommerceBundle\Infrastructure\Doctrine\OffSessionCharges;

// $charges: OffSessionCharges, from the container
$saved = SavedPaymentMethod::of('card', $buyer->stripeCustomer, $buyer->stripePaymentMethod);

try {
    $payment = $charges->charge($order->number, $saved, 'balance', $clock->now());
} catch (ChargeNotConfirmed $notConfirmed) {
    // stored, its outcome unknown; later, the same call, or:
    $payment = $charges->finish($notConfirmed->paymentId);
}
```

### La clé d'un prélèvement

`'balance'` est la clé du prélèvement dans sa commande, de 1 à 255 caractères ASCII visibles : `instalment-3`,
`renewal-2027-01`. **Donnez la même clé à chaque essai**, jamais une clé faite de l'heure de l'essai. Une clé déjà
employée rend le paiement qu'elle a nommé, quel que soit son état, et ne prélève rien de plus ; pour un autre moyen ou
un autre montant, elle est refusée. Après un refus de la banque, une nouvelle clé fait un nouveau prélèvement. Tant
qu'un prélèvement attend, c'est le moyen enregistré donné en premier qui est prélevé.

### Après un échec

- **Rappelez `charge()` avec la même clé, ou `finish()`**, après une exception, un commit raté ou un processus arrêté :
  Messenger peut reprendre le message. La passerelle lit d'abord ce que le processeur tient déjà pour ce paiement, et ne
  prélève que s'il n'y a rien, même une fois que le processeur a oublié sa clé d'idempotence.
- **Une notification qui arrive entre-temps s'applique** : la passerelle y lit l'identifiant du paiement, quand le
  processeur le répète, si bien qu'un prélèvement dont la réponse s'est perdue se termine quand même.
- **Planifiez le reste** : `awaiting()` donne les paiements dont le résultat est inconnu, du plus ancien au plus récent,
  à remettre à `finish()`. D'ici là, ils tiennent leur part de la commande, `abandon()` les refuse et `abandonStale()`
  n'y touche pas.
- **Une commande annulée entre-temps n'est pas prélevée** : `finish()` fait échouer son paiement, sauf si le processeur
  l'a déjà prélevé ; remboursez-le alors.
- **Deux workers en même temps prélèvent une seule fois** : le second attend le verrou du premier, puis trouve son
  paiement.
- **Appelez les deux méthodes hors de toute transaction** : elles lèvent une `LogicException` dans une transaction, qui
  pourrait annuler le paiement avec sa clé. Un échec ferme le gestionnaire d'entités, comme le fait Doctrine : continuez
  dans un autre message, ou après `ManagerRegistry::resetManager()`.
- **`OptimisticLockException` dit que la commande a changé** depuis que le gestionnaire d'entités l'a lue : rien n'a été
  stocké ni prélevé, rappelez.

`Payments::prepareOffSessionCharge()` et `chargeOffSession()` sont les deux étapes, pour une application sans
`OffSessionCharges` : la première doit être validée en base avant la seconde.

## Ce que peut faire une passerelle

Les processeurs ne remboursent pas tous en partie, ne capturent pas tous plus tard ni ne prélèvent tous sans
l'acheteur, et un même processeur le fait ou non selon sa configuration. Une passerelle dit ce qu'elle fait en
implémentant `DeclaresCapabilities`, dont `capabilities()` répond une `GatewayCapabilities` de cas de
`GatewayCapability` :

| Capacité | Ce que `Payments` permet alors |
|---|---|
| `Refund` | `refund()` |
| `PartialRefund` | `refund()` de moins que le paiement, ou plusieurs remboursements d'un paiement |
| `DelayedCapture` | `capture()` |
| `PartialCapture` | `capture()` de moins que l'autorisé |
| `OffSessionCharge` | `prepareOffSessionCharge()` et `chargeOffSession()`, qu'appelle `OffSessionCharges` |

**Ce qu'une passerelle ne déclare pas est refusé avant de lui être demandé**, par `PaymentRefused::notDeclared()`. Une
passerelle qui ne déclare rien est lue par ses ports : un remboursement, entier ou partiel, pour toutes ; une capture
plus tard, entière ou partielle, pour une `CapturingGateway` ; un prélèvement sans l'acheteur pour une
`OffSessionGateway`. `Payments::capabilities(string $method)` donne à une application ce que fait la passerelle d'un
moyen, pour n'offrir que cela — un remboursement partiel dans l'administration, un choix « payer plus tard » au
passage en caisse.

## Paiements hors ligne

Un mode de `phil_commerce.offline_payments` — un chèque, un virement bancaire, de l'argent comptant remis plus
tard — se paie sans passerelle :

```php
$payment = $payments->declareOffline($order, 'cheque', $now);          // all of what is left, or part of it
$payments->confirmOffline($order, $payment, $now);                       // the money came in
$payments->cancelOffline($payment);                                      // or it never came
```

- **Un paiement déclaré retient sa part** de la commande en traitement, nommé `offline:<id>`, jusqu'à ce qu'une
  personne de la boutique le confirme ou l'annule ; `abandonStale()` ne l'abandonne jamais.
- **Seul un mode déclaré se paie hors ligne**, un mode que le canal de la commande accepte, pour un montant de ce qui
  reste, jamais plus.
- **Ses remboursements sont enregistrés aussitôt** par `Payments::refund()`, puisqu'aucun processeur ne les notifiera.
  La clé d'un remboursement hors ligne est gardée avec le paiement : demandé de nouveau, il ne change rien.
- **Confirmer annonce la commande** une fois payée en entier, comme la notification d'un processeur.

La colonne `offline` de `phil_commerce_payment` indique un paiement hors ligne.

## Une commande payée en entier

Quand le paiement qui complète une commande est appliqué — la notification d'un processeur, ou un paiement hors ligne
confirmé —, `Payments` envoie `OrderPurchased`, par sa classe, une seule fois : le numéro de la commande, son canal,
l'identifiant stable de son client, son total et le moment. Un programme de fidélité, un fil d'activité ou une liste de
souhaits l'écoute sans que le commerce les connaisse ; `WishLists` le fait ([gifts.md](gifts.md#listes-de-souhaits)).
L'événement ne porte que des identifiants et le montant ; un écouteur lit ce dont il a besoin d'autre dans son propre
stockage, et un écouteur qui le confie à Messenger n'envoie que ces identifiants.

Une passerelle qui est son propre processeur — une carte-cadeau, un crédit en magasin, un paiement sur compte — complète
elle-même son paiement. Elle le fait par `Payments`, jamais par `Payment::apply()`, qui n'annonce rien :

```php
[$payment] = $payments->start($order, 'store_credit', $now, $amount);
$payments->complete($order, $payment, PaymentNotification::of($movementId, $payment->id, PaymentEvent::Captured), $now);
```

Les deux appels tiennent dans une transaction : un paiement ajouté et pas encore validé compte parmi ceux de la commande.

`Payments` n'annonce que s'il peut lire la commande (`OrderRepository`, câblé par le bundle) et a un répartiteur
d'événements.

## Les paiements d'une commande

`Payments::summary(Order)` retourne `OrderPayments` :

| Membre | Contient |
|---|---|
| `total` | Le total de la commande |
| `captured()` | Ce que les processeurs ont capturé, quoi qu'il lui soit arrivé depuis |
| `returned()` | Ce qui est revenu : les remboursements, et les contestations perdues |
| `net()` | Le capturé moins le rendu |
| `payable()` | Ce qu'un nouveau paiement peut encore demander, jamais sous zéro |
| `overpaid()` | Ce que les paiements qui comptent tiennent au-delà du total : une commande modifiée à la baisse après avoir été payée |
| `state()` | `Unpaid` quand rien n'a été capturé ; `PartiallyPaid` ou `Paid` tant que rien n'est revenu ; `PartiallyRefunded` ou `Refunded` une fois que quelque chose est revenu |

## Stockage

Avec DoctrineBundle, un paiement est une rangée de `phil_commerce_payment`, avec l'alias `PaymentRepository` vers
`DoctrinePaymentRepository`.

| Colonne | Type | Contient |
|---|---|---|
| `id` | `CHAR(36)`, clé primaire | Un UUID ordonné dans le temps (v7) |
| `order_number` | `VARCHAR(64)`, indexé | La commande payée |
| `method` | `VARCHAR(32)` | Le mode, tel que le nomme sa passerelle |
| `amount`, `refunded` | `BIGINT` | En unités mineures ; `amount` est ce qui a été capturé, une fois qu'une capture a pris moins que ce qui a été autorisé |
| `authorized` | `BIGINT`, nullable | En unités mineures : ce qui a été autorisé, une fois qu'une capture a dit ce qu'elle a pris |
| `currency` | `CHAR(3)` | La devise de la commande |
| `state` | `VARCHAR(16)` | L'état du paiement |
| `external_reference` | `VARCHAR(255)`, nullable ; unique avec `method` | La référence du processeur |
| `applied_notifications` | JSON | Les identifiants des notifications appliquées |
| `offline` | `BOOLEAN`, `false` par défaut | Si le paiement se fait hors ligne |
| `charge_key` | `VARCHAR(255)`, nullable ; unique avec `order_number` | La clé que l'application donne à un prélèvement sans l'acheteur |
| `saved_customer`, `saved_method` | `VARCHAR(255)`, nullable | Les références du moyen enregistré chez le processeur, seulement tant que son prélèvement attend |
| `created_at` | `DATETIME` | Quand le paiement a été créé |
| `version` | `INTEGER` | Avancée par chaque écriture ; deux notifications appliquées en même temps ne peuvent pas l'emporter toutes les deux |

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare. Une notification d'un fournisseur retrouve son
paiement par la méthode et la référence du fournisseur, qui mêle les casses : une notification à propos de `pi_3AbC` ne
s'applique jamais au paiement `pi_3abc`. La commande `A-1` n'est jamais trouvée pour `a-1`, ni ses paiements, son reçu
ou son devis. Les commandes d'un client et les listes de souhaits d'un propriétaire sont listées par l'identifiant de la
personne : celles de `Ann` ne sont jamais listées pour `ann`. `BinaryKeysListener` donne à ces champs la collation
binaire quand l'ORM charge leurs métadonnées sur MySQL ou MariaDB ; le mappage lui-même reste le même sur toutes les
plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_commerce_order` | `number`, `customer` |
| `phil_commerce_deferred_sale` | `order_number` |
| `phil_commerce_order_change` | `order_number`, `prepared_by`, `confirmed_by` |
| `phil_commerce_order_state_change` | `order_number`, `actor` |
| `phil_commerce_payment_link` | `order_number` |
| `phil_commerce_quote` | `order_number`, `customer` |
| `phil_commerce_receipt` | `order_number` |
| `phil_commerce_refund` | `order_number`, `granted_by`, `executed_by` |
| `phil_commerce_payment` | `method`, `external_reference`, `order_number`, `charge_key` |
| `phil_commerce_wish_list` | `id`, `owner` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`, selon la
plateforme de la connexion : la collation par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents.
Les collations par défaut de PostgreSQL sont déterministes, égales seulement quand les octets le sont, et SQLite compare
les octets : leurs colonnes gardent la valeur par défaut.

#### Mise à niveau depuis 0.2

Les tables d'une installation 0.2 sur MySQL ou MariaDB gardaient la collation de la connexion.
`doctrine:migrations:diff` écrit la migration qui amène les colonnes ci-dessus à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Le changement ne fait que distinguer davantage les valeurs : aucune ligne existante ne
brise une clé. Les lignes qu'une collation insensible à la casse avait déjà fusionnées restent fusionnées ; les valeurs
écrites à partir de la migration sont gardées distinctes. Sur PostgreSQL et SQLite, le diff est vide.

#### Mise à niveau depuis 0.7

Avant la 0.8, les numéros de commande et les clients gardaient la collation par défaut de la connexion sur MySQL et
MariaDB : `a-1` trouvait la commande `A-1`, une commande numérotée `a-1` était refusée comme un doublon, et une requête
sur les commandes de `ann` rendait aussi celles de `Ann`. `doctrine:migrations:diff`
écrit la migration qui amène les colonnes ci-dessus à `utf8mb4_bin` ; exécutez-la avec `doctrine:migrations:migrate`. Le
serveur réécrit les tables et retient les écritures pendant ce temps : choisissez un moment calme pour les grandes.
Chaque ligne est gardée. Sur toutes les plateformes, la migration ajoute aussi un index à `phil_commerce_order`, sur
`customer` et `placed_at`, et les colonnes `charge_key`, `saved_customer` et `saved_method` à `phil_commerce_payment`,
avec un index unique. Sur une grande table PostgreSQL, écrivez les index `CREATE INDEX CONCURRENTLY`, dans une migration
dont `isTransactional()` donne `false`.

**Remplacez chaque appel à `Payments::chargeOffSession($order, $saved, $now, $amount)`** et le flush qui suivait par
`OffSessionCharges::charge($order->number, $saved, $key, $now, $amount)`, hors de toute transaction. Une passerelle à
vous qui prélève sans l'acheteur implémente `findOffSessionCharge()`, lève `ChargeRefused` quand le processeur n'a
certainement rien pris, et donne à `PaymentNotification::of()` l'identifiant du paiement quand le processeur le répète.

La migration couvre aussi `phil/commerce-storefront-bundle` 0.4, dont les passages à la caisse sont joints aux commandes
: exécutez les deux ensemble, puisqu'une comparaison entre deux collations renonce à l'index. Les modules qui gardent
des numéros de commande ou des clients dans leurs propres tables font de même dans `phil/commerce-returns-bundle` 0.6,
`phil/commerce-stored-value-bundle` 0.4, `phil/commerce-pos-bundle` 0.6, `phil/commerce-wholesale-bundle` 0.3,
`phil/commerce-logistics-bundle` 0.7, `phil/commerce-subscription-bundle` 0.6, `phil/commerce-syndication-bundle` 0.4,
`phil/commerce-promotions-bundle` 0.4 et `phil/commerce-catalog-bundle` 0.4, dans la même migration ; leurs notes de
mise à niveau disent quoi lister avant.

**Ce que la collation avait déjà confondu.** Deux commandes n'ont jamais partagé une ligne : le deuxième numéro était
refusé, et rien n'était écrit pour lui. Un paiement, un reçu ou un devis écrit sous une autre casse que sa commande
était trouvé avec elle, et ne l'est plus après la migration. Listez ces lignes **avant** la migration, pendant que les
deux numéros sont encore égaux :

```sql
SELECT 'deferred_sale' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_deferred_sale x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'order_change' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_order_change x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'order_state_change' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_order_state_change x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'payment' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_payment x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'payment_link' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_payment_link x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'quote' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_quote x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'receipt' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_receipt x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'refund' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_commerce_refund x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

Rien de listé, rien à faire. Pour chaque ligne listée, lisez le paiement ou le document, décidez à qui il appartient, et
écrivez le numéro exact de la commande dans `order_number`. Un reçu déjà envoyé garde son numéro et son contenu.

Un numéro de commande ne contient que des caractères ASCII visibles, jamais d'espace : les espaces finales que
`utf8mb4_bin` ignore ne peuvent pas confondre deux commandes.

**Les clients écrits de deux façons.** Une application qui écrivait la même personne `Ann` et `ann` lisait toutes ses
commandes ensemble ; à partir de la 0.8, chaque graphie a les siennes. Listez-les **avant** la migration :

```sql
SELECT customer, COUNT(*) AS orders, GROUP_CONCAT(DISTINCT CONVERT(customer USING utf8mb4) COLLATE utf8mb4_bin) AS spellings
FROM phil_commerce_order WHERE customer IS NOT NULL
GROUP BY customer HAVING COUNT(DISTINCT CONVERT(customer USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

Rien de listé, rien à faire. Si les graphies sont deux personnes, il n'y a rien à faire non plus : chacune voit
maintenant ses propres commandes. Si elles n'en sont qu'une, écrivez dans `customer` l'identifiant que l'application
emploie aujourd'hui. Le client d'une commande ne contient pas d'espace : les espaces finales que `utf8mb4_bin` ignore
ne peuvent pas confondre deux clients.

Une requête de l'application qui joint `customer` à sa table de membres ne garde l'index de cette table que si
l'identifiant du membre prend lui aussi `utf8mb4_bin`.

## Le limiteur des tentatives de paiement

`Payments::start()` n'appelle pas le limiteur : l'application décide de la tentative avec `PaymentAttemptLimiter`
avant de commencer un paiement, et l'enregistre après ([payment-attempts.md](payment-attempts.md)).
