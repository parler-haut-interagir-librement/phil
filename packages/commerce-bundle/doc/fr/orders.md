<!-- phil-dev source-sha256=82ab7f28d31a312b8227273f15383c92f5626f3790486f8d393b9cd6042e56c2 -->
# Commandes

Une commande se construit ligne par ligne, puis ses ajustements sont recalculés par les processeurs de commande. Le
noyau tient la commande et les ports ; ce qui est vendu et à quel prix vient des modules et de l'application.

| Type | Rôle |
|---|---|
| `Domain\Model\Order` | La commande : numéro, devise, lignes, ajustements, zone de taxe, état ; totaux toujours calculés |
| `Domain\Order\OrderState` | `Cart`, `Quoted`, `Placed`, `Cancelled` |
| `Domain\Repository\OrderRepository` | Trouve et stocke les commandes ; `DoctrineOrderRepository` avec DoctrineBundle |
| `Domain\ValueObject\OrderLine` | Une ligne : ce qui est vendu, la quantité, le prix unitaire, la catégorie de taxe, la configuration ([options.md](options.md)) |
| `Domain\ValueObject\SellableReference` | Ce que vend une ligne : un type et un identifiant, `product:42`, et l'empreinte d'une ligne configurée |
| `Domain\ValueObject\Sellable` | Ce qu'un module dit d'une référence : la description, le prix unitaire de base, la catégorie de taxe, les options, le plus d'unités qu'une commande contient |
| `Domain\ValueObject\PricingContext` | Ce dont un prix peut dépendre : la quantité, le moment, le groupe de clients, le canal |
| `Domain\ValueObject\Adjustment` | Un montant sur la commande ou sur une ligne, avec son libellé ; neutre ou non ; son origine, telle que la nomme son processeur |
| `Domain\Adjustment\AdjustmentType` | `Option`, `Promotion`, `Proration`, `Tax`, `Shipping`, `Fee`, `Tip` |
| `Application\OrderModifier` | Change une commande par les ports et la recalcule ; revoit un panier avant de le passer |
| `Domain\ValueObject\CartIssue`, `Domain\Order\CartIssueKind` | Un problème gardé sur un panier jusqu'à sa résolution : `PriceChanged`, `Unavailable`, `PaymentMethodWithdrawn`, `DeliveryMethodWithdrawn`, `QuantityAboveLimit` |
| `Application\PaymentMethods` | Les moyens de paiement acceptés maintenant : celui d'une passerelle, ou payé hors ligne |

## Exemple

```php
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Currency;

$order = Order::open('2026-0001', Currency::of('CAD'));
$context = PricingContext::of(1, $clock->now(), customerGroup: 'wholesale', channel: 'web');

$modifier->add($order, SellableReference::of('product', 'dice'), 2, $context); // OrderModifier, from the container
$modifier->changeTaxZone($order, 'QC');

$order->itemsTotal();        // the lines, at the prices the resolvers gave
$order->adjustmentsTotal();  // promotions, taxes, shipping, fees, tips that are not neutral
$order->total();

$modifier->place($order, $clock->now());   // recomputed once more, then frozen
$orders->add($order);                       // OrderRepository; the application commits its unit of work
```

## `OrderModifier`

| Méthode | Comportement |
|---|---|
| `add(Order, SellableReference, int $quantity, PricingContext, ?LineConfiguration): OrderLine` | Résout l'article vendable et ses options, vérifie la configuration, donne un prix à la ligne pour toute sa nouvelle quantité, l'ajoute, recalcule ; retourne la ligne |
| `changeQuantity(Order, SellableReference, int $quantity, PricingContext)` | Redonne un prix à la ligne pour la nouvelle quantité, recalcule |
| `remove(Order, SellableReference)` | Retire la ligne et ses ajustements, recalcule |
| `changeTaxZone(Order, ?string $zone)` | Fixe la zone pour laquelle les taux de taxe sont lus, recalcule |
| `changeBillingAddress(Order, ?BillingAddress)` | Facture la commande à une autre adresse, ce qui retire son exonération de taxe, recalcule |
| `exemptFromTax(Order, ?TaxExemption)` | Donne au panier l'exonération vérifiée sur la pièce de l'acheteur, ou la retire, recalcule ([taxes.md](taxes.md#exonérations-vérifiées-sur-pièce)) |
| `changeAudience(Order, ?string $channel, ?string $customerGroup, PricingContext)` | Fixe par qui et à qui la commande est vendue, redonne un prix à chaque ligne pour eux, recalcule |
| `chooseDeliveryMethod(Order, ?string $method)` | Enregistre le mode de livraison que l'acheteur a choisi, recalcule ; `MethodNotOffered` pour un mode que le canal de la commande n'offre pas ([channels.md](channels.md#moyens-de-paiement-et-modes-de-livraison)) |
| `enterCode(Order, string $code)`, `removeCode(Order, string $code)` | Enregistre ou abandonne un code de promotion que l'acheteur a saisi, recalcule |
| `review(Order, DateTimeImmutable $at): list<CartIssue>` | Vérifie chaque ligne, pour le canal et le groupe de clients de la commande, et les moyens de paiement et de livraison contre ce qui est vendu maintenant, garde sur le panier les problèmes trouvés, recalcule ; rend les problèmes qui restent |
| `place(Order, DateTimeImmutable $at)` | Revoit le panier une dernière fois, puis le passe ; `OrderLocked` tant qu'il reste un problème |
| `recalculate(Order)` | Exécute de nouveau chaque processeur, après un changement que le modificateur n'a pas fait |

- **Les prix viennent des résolveurs, jamais de l'appelant.** Une requête nomme quoi acheter et en quelle quantité ;
  le serveur décide de ce que cela coûte.
- **Le canal de la commande doit le vendre** : chaque `SellableAvailability` est interrogée, à l'ajout d'une ligne et
  à `changeAudience()` ; un article vendable qu'aucune commande du canal ne peut contenir lève `NotSoldThere` avant que
  quoi que ce soit change, et celui que seul son lien direct atteint se vend comme tout ce qui est listé
  ([channels.md](channels.md)).
- **Le premier résolveur d'articles vendables qui prend en charge le type de la référence répond** ; s'il ne connaît
  rien sous cet identifiant, `UnknownSellable` est levée, et aucun autre résolveur n'est interrogé.
- **Le prix unitaire** est le premier que donne un `UnitPriceResolver`, dans l'ordre de leurs étiquettes, interrogé
  avec toute la quantité de la ligne et le canal et le groupe de clients de la commande — sauf si le
  `PricingContext` de l'appelant nomme les siens — ; sinon, le prix de base de l'article vendable.
- **Les options viennent du premier `SellableOptions` du type de la référence**, par `LineOptions`, et vérifient la
  configuration : `InvalidConfiguration` avant que quoi que ce soit change ([options.md](options.md)).
- **Les résolveurs, les prix et les sélections sont interrogés avec la référence `unconfigured()`** : ce qui est
  vendu, sans la configuration d'une ligne.
- **Chaque processeur s'exécute après chaque changement**, dans l'ordre de leurs étiquettes.

## `Order`

| Membre | Comportement |
|---|---|
| `static open(string $number, Currency $currency): self` | Le numéro : de 1 à 64 caractères ASCII visibles |
| `add(Sellable, int $quantity, Money $unitPrice, ?LineConfiguration): OrderLine` | Ajoute une ligne, ou ajoute à la ligne qui vend la même chose avec les mêmes valeurs d'options, au nouveau prix unitaire ; les options de l'article vendable vérifient la configuration |
| `changeQuantity(SellableReference, int $quantity, Money $unitPrice)` | `LineNotInOrder` quand la commande n'a pas cette ligne |
| `remove(SellableReference)` | Retire la ligne et ses ajustements |
| `recordDraws(SellableReference, string $option, list<string> $draws)` | Une commande passée seulement : les tirages d'une option laissée à tirer, un par unité |
| `line(SellableReference): ?OrderLine`, `lines(): list<OrderLine>`, `isEmpty()` | Les lignes, dans l'ordre où elles ont été ajoutées la première fois |
| `taxZone(): ?string`, `changeTaxZone(?string)` | La zone pour laquelle les taux de taxe sont lus ; `null` tant qu'elle n'est pas connue |
| `channel(): ?string`, `changeChannel(?string)` | Le canal qui vend — un site, un point de vente — ; de 1 à 64 caractères ASCII visibles |
| `customerGroup(): ?string`, `changeCustomerGroup(?string)` | Le groupe de clients de l'acheteur ; de 1 à 64 caractères ASCII visibles |
| `deliveryMethod(): ?string`, `chooseDeliveryMethod(?string)` | Le mode de livraison choisi, tel que le nomme le module de logistique ; en choisir un résout le problème d'un mode retiré |
| `paymentMethod(): ?string`, `choosePaymentMethod(?string)` | Le moyen de paiement choisi, tel que le nomme une passerelle ou `offline_payments` ; en choisir un résout le problème d'un moyen retiré |
| `issues(): list<CartIssue>`, `raise(CartIssue)`, `resolve(CartIssueKind, ?SellableReference)`, `acknowledgePriceChanges()` | Les problèmes gardés sur un panier — voir [Problèmes du panier](#problèmes-du-panier) |
| `codes(): list<string>`, `enterCode(string)`, `removeCode(string)` | Les codes de promotion saisis, chacun une fois ; ce que vaut un code est la décision des promotions |
| `replaceAdjustments(AdjustmentType, list<Adjustment>)` | Remplace chaque ajustement de ce type ; refusé, sans changement, quand l'un est d'un autre type, dans une autre devise ou sur une ligne absente de la commande |
| `adjustments(?AdjustmentType)`, `lineAdjustments(SellableReference, ?AdjustmentType)` | Les ajustements, tous ou d'un type, sur la commande ou sur une ligne |
| `adjustmentsByLine(?AdjustmentType)` | Les ajustements sur les lignes, tous ou d'un type, indexés par la valeur de la référence de la ligne, lus en une passe : ce qu'utilise un processeur qui visite chaque ligne au lieu d'un `lineAdjustments()` par ligne |
| `itemsTotal()`, `adjustmentsTotal(?AdjustmentType)`, `total()` | Calculés chaque fois ; les ajustements neutres sont exclus des sommes |
| `taxIncluded()`, `changeTaxIncluded(bool)` | Si les prix incluent les taxes ; un panier seulement |
| `billingAddress(): ?BillingAddress`, `changeBillingAddress(?BillingAddress)` | À qui la commande est facturée ; une autre adresse, ou aucune, retire l'exonération ; un panier seulement |
| `taxExemption(): ?TaxExemption`, `exemptFromTax(?TaxExemption)` | L'exonération vérifiée sur la pièce de l'acheteur ; `OrderLocked` sans adresse de facturation ; un panier seulement |
| `taxRatesDue(list<TaxRate>, DateTimeImmutable $at): list<TaxRate>` | Les taux encore dus à cet instant : tous, moins ceux que lève l'exonération tant qu'elle tient |
| `includedTax()` | Les ajustements de taxe neutres : les taxes que les prix incluent |
| `state()`, `placedAt()`, `cancelledAt()` | Où en est la commande, et quand elle a changé d'état |
| `quote()` | Un panier d'au moins une ligne, sans problème qui reste, devient une soumission : figé jusqu'à ce qu'il soit passé ou rouvert |
| `place(DateTimeImmutable $at)` | Un panier d'au moins une ligne sans problème qui reste, ou une soumission, devient passé |
| `reopen()` | Une soumission ou une commande passée redevient un panier, pour être modifiée ; une commande passée oublie son moment |
| `cancel(DateTimeImmutable $at)` | Un panier, une soumission ou une commande passée devient annulé |
| `version(): int` | La version stockée, que fait avancer chaque écriture |

- **Une devise par commande.** Un prix ou un ajustement dans une autre devise lève `CurrencyMismatch`.
- **Une ligne contient au moins une unité, à un prix unitaire de zéro ou plus.** Un rabais est un ajustement, jamais
  un prix négatif.
- **Un ajustement neutre est affiché mais pas additionné** : une taxe déjà incluse dans le prix, par exemple.
- **Un ajustement peut garder son origine**, ce qui l'a donné tel que le nomme son processeur
  (`promotion:black-friday`). Jamais affichée, elle permet à un module de lire après le passage de la commande ce
  qu'elle a obtenu, plutôt que de le recalculer à partir de règles qui peuvent avoir changé depuis.

## États

| De | Vers | Par |
|---|---|---|
| `Cart` | `Quoted` | `quote()`, quand le panier a une ligne |
| `Cart` | `Placed` | `place()`, quand le panier a une ligne |
| `Cart` | `Cancelled` | `cancel()` |
| `Quoted` | `Placed` | `place()` : la soumission acceptée, à ses prix |
| `Quoted` | `Cart` | `reopen()` : la soumission refusée |
| `Quoted` | `Cancelled` | `cancel()` |
| `Placed` | `Cart` | `reopen()` : la commande modifiée ; savoir si elle peut encore l'être — aucun reçu, rien d'expédié — relève de l'application |
| `Placed` | `Cancelled` | `cancel()` ; rembourser ce qui a été payé relève du paiement |

- **Seul un panier change**, sauf les tirages qu'une commande passée enregistre après le paiement
  ([options.md](options.md#les-tirages-après-le-paiement)). Ajouter, changer ou retirer une ligne, changer la zone de
  taxe, le canal, le groupe de clients, le mode de livraison ou les codes, ou remplacer les ajustements d'une commande
  en soumission, passée ou annulée lève `OrderLocked`, tout comme un passage que la table ne liste pas.
- **Ce que l'acheteur accepte est ce que donnent les résolveurs et les processeurs au passage de la commande** :
  `OrderModifier::place()` revoit le panier avant de le passer, et le refuse tant qu'il reste un problème.
- **Le workflow `phil_commerce_order` décrit ces passages**, les journalise, et laisse une personne autorisée en forcer
  un hors d'eux ; `Order::expire()` annule une commande passée que personne n'a payée à temps
  ([lifecycle.md](lifecycle.md), [expiry.md](expiry.md)).

## Problèmes du panier

Un panier change sous les pieds de l'acheteur : un livre de prix commence, un produit tombe en rupture, la boutique
cesse de prendre un moyen de paiement, un canal cesse d'offrir un mode de livraison. Plutôt qu'un changement muet ou un
refus à la dernière étape, la revue garde chaque problème sur le panier, avec ce que l'acheteur doit voir, et le panier
n'est ni soumis ni passé tant qu'il n'est pas résolu.

```php
$issues = $modifier->review($cart, $clock->now());
$entityManager->flush(); // the issues are stored with the cart, shown on every page until resolved

foreach ($issues as $issue) {
    // $issue->kind, ->line, ->seenPrice, ->newPrice, ->paymentMethod, ->deliveryMethod
}

$cart->acknowledgePriceChanges(); // the buyer saw the new prices
$modifier->place($cart, $clock->now());
```

| Sorte | Trouvé quand | Gardé jusqu'à ce que |
|---|---|---|
| `PriceChanged` | Le prix unitaire de la ligne, redemandé pour toute sa quantité, diffère de celui qu'elle porte : la ligne prend le nouveau prix | L'acheteur en prenne acte, `acknowledgePriceChanges()`, ou que le prix revienne à celui que l'acheteur a vu |
| `Unavailable` | Aucun résolveur ne vend le type de la ligne, le résolveur ne connaît plus son identifiant — retirée —, le canal de la commande ne laisse plus une commande la porter — hors de la sélection —, ou un `SellableStock` ne couvre plus les unités de toutes les lignes qui la vendent — en rupture | La ligne soit retirée, ou de nouveau vendue à la revue suivante |
| `PaymentMethodWithdrawn` | Le moyen choisi n'est ni celui d'une passerelle enregistrée ni l'un de `offline_payments`, ou le canal de la commande ne l'accepte pas | Un autre moyen soit choisi, ou que le moyen soit de nouveau accepté à la revue suivante |
| `DeliveryMethodWithdrawn` | Le canal de la commande n'offre plus le mode de livraison choisi | Un autre mode soit choisi, ou que le canal l'offre de nouveau à la revue suivante |
| `QuantityAboveLimit` | Les lignes qui le vendent portent plus d'unités que son `maxQuantity` | L'acheteur réduise la quantité, ou que la limite la couvre à la revue suivante |

- **Un article peut limiter ses unités** : `->withMaxQuantity(1)`, donné par son résolveur, pour ce qu'une commande
  contient une fois, comme une place dans un cours. `add()` et `changeQuantity()` comptent chaque ligne qui le vend,
  quelles que soient ses options, et lèvent `QuantityRefused`, qui porte la référence et la limite ; seule la revue
  d'un panier rempli avant la limite trouve le problème.
- **Le prix que l'acheteur a vu reste** : un prix qui change deux fois garde le premier comme `seenPrice`, si bien que
  l'acheteur compare le nouveau prix avec ce qu'il a accepté en dernier, jamais avec un prix qu'il n'a pas vu.
- **`place()` revoit d'abord** : les problèmes qu'elle trouve sont gardés sur le panier, et `OrderLocked` les nomme ;
  l'application enregistre le panier, pour qu'ils restent, et les montre.
- **Une ligne d'un type qu'aucun résolveur ne vend n'est plus vendue** : une ligne ajoutée directement par
  `Order::add()`, hors du modificateur, n'est passée qu'une fois qu'un résolveur vend son type — l'application en
  enregistre un pour ce qu'elle tarife elle-même.
- **Le stock est demandé une fois par vendable**, avec les unités de toutes ses lignes, par les services étiquetés
  `phil_commerce.sellable_stock` ([extension-points.md](extension-points.md#sellablestock)) : avec le module de
  logistique, un produit que ses emplacements ouverts ne détiennent plus, sauf s'il accepte les commandes en attente.
- **Sans `PaymentMethods`**, comme lorsque `OrderModifier` est construit à la main sans lui, le moyen choisi n'est pas
  revu. Le paquet l'enregistre avec les passerelles étiquetées `phil_commerce.payment_gateway` et
  `phil_commerce.offline_payments`.
- **Sans `ChannelMethods`** — sans DoctrineBundle, ou avec un modificateur construit à la main sans lui —, chaque canal
  permet les méthodes de la boutique.

## À côté des lignes

| Membre | Contient | Voir |
|---|---|---|
| `customer()`, `assignCustomer()` | L'identifiant stable de l'acheteur, jamais une adresse de courriel ; `null` pour un invité | [payments.md](payments.md#une-commande-payée-en-entier) |
| `giftOptions()`, `offerAsGift()` | L'emballage, l'emballage recyclé, le message, les prix cachés | [gifts.md](gifts.md) |
| `wishList()`, `buyFromWishList()` | La liste de souhaits où la commande achète | [gifts.md](gifts.md#listes-de-souhaits) |
| `manualDiscounts()`, `grantManualDiscount()`, `withdrawManualDiscount()` | Les rabais accordés à la main | [discounts.md](discounts.md) |
| `status()`, `changeStatus()` | Le statut de l'application, rattaché à un état | [lifecycle.md](lifecycle.md#statuts) |
| `revision()`, `recordRevision()` | 1 au passage de la commande, un de plus par changement confirmé | [order-changes.md](order-changes.md) |
| `expiredAt()`, `expire()` | Quand la commande a expiré impayée | [expiry.md](expiry.md) |

## Soumissions

`Quotes` offre un panier à un client jusqu'à une date : `issue()` le recalcule une dernière fois et le fige ;
`accept()` le passe **aux prix soumis**, sans rien recalculer, et est refusé une fois la soumission expirée ;
`decline()` en refait un panier. Chaque soumission est un `Quote` — le numéro de la commande, le client, quand elle a
été émise, jusqu'à quand elle est valide, `Pending`, `Accepted` ou `Declined` — dans la table `phil_commerce_quote`.

```php
$quotes->issue($order, 'customer-42', $clock->now(), $clock->now()->modify('+30 days'));
$quotes->accept($order, $clock->now());
```

## Modifier une commande passée

`OrderAmendments::reopen()` refait un panier d'une commande passée, sauf si son reçu est émis — une note de crédit et
une nouvelle commande la remplacent alors. Le panier est modifié avec l'`OrderModifier` et passé de nouveau ; ses
paiements restent. Ce qui lui manque ensuite est `payable()` ; ce qui a été payé au-delà de son nouveau total est
`overpaid()`, que l'application rembourse. Libérer et réserver de nouveau son stock relève du module de logistique. Un
changement préparé, confirmé et versionné, avec sa différence due, passe par `OrderChanges`
([order-changes.md](order-changes.md)).

## Une commande gelée

Un module ou l'application peut tenir une commande telle quelle — celle qui se paie en versements, jusqu'au dernier — en
répondant au port [`FrozenOrders`](extension-points.md#frozenorders). Seul un panier change : le noyau refuse donc de
refaire un panier d'une commande gelée, et ni ses lignes ni son total ne changent :

| Appel | Sur une commande gelée |
|---|---|
| `OrderAmendments::reopen()`, `OrderLifecycle::reopen()`, `Quotes::decline()` | `OrderLocked` |
| `OrderChanges::prepare()` et `confirm()`, même pour un changement préparé avant | `OrderChangeRefused` |
| `OrderLifecycle::force()` vers `cart` ou `quoted` | `OrderLocked`, qui que `TransitionForcing` autorise |
| La transition `reopen` demandée au workflow lui-même, comme le fait `workflow_can()` | Bloquée par une garde |

Tout le reste demeure permis : payer la commande, fixer son statut, consigner ses tirages, et l'annuler, ce par quoi la
boutique renonce à la vente. `OrderFreeze::isFrozen()` dit à une page si elle peut offrir un changement.
`Order::reopen()`, appelée directement, ne demande rien à personne, ni pour un gel ni pour un reçu : une application
passe par les services ci-dessus.

## Stockage

Quand DoctrineBundle est enregistré, le bundle mappe `Order` à la table `phil_commerce_order` et crée l'alias
`OrderRepository` vers `DoctrineOrderRepository`. **Une commande est une rangée** : ses lignes et ses ajustements sont
des valeurs de la commande, stockées dans deux colonnes JSON de types propres, `phil_commerce_order_lines` et
`phil_commerce_adjustments`, jamais comme des entités à part.

| Colonne | Type | Contient |
|---|---|---|
| `number` | `VARCHAR(64)`, clé primaire | Le numéro de la commande |
| `currency` | `CHAR(3)` | Le code ISO 4217 de la devise de la commande |
| `lines` | JSON (`phil_commerce_order_lines`) | Chaque ligne : la référence, la description, la quantité, le prix unitaire en unités mineures, la devise, la catégorie de taxe et, pour une ligne configurée, sa configuration versionnée ([options.md](options.md#stockage)) |
| `adjustments` | JSON (`phil_commerce_adjustments`) | Chaque ajustement : le type, le libellé, le montant en unités mineures, la devise, la ligne avec l'empreinte d'une ligne configurée, neutre, l'origine (une rangée qui ne l'a pas n'en a aucune) |
| `tax_zone` | `VARCHAR(64)`, nullable | La zone pour laquelle les taux de taxe sont lus |
| `tax_included` | `BOOLEAN`, faux par défaut | Si les prix unitaires incluent les taxes |
| `billing_address` | JSON, nullable | À qui la commande est facturée : le nom et les lignes |
| `tax_exemption` | JSON, nullable | L'exonération vérifiée sur pièce : le numéro, les codes, quand elle a été vérifiée, la période où elle tient, des instants à la microseconde avec leur décalage |
| `channel`, `customer_group` | `VARCHAR(64)`, nullable | Par qui et à qui la commande est vendue |
| `delivery_method` | `VARCHAR(64)`, nullable | Le mode de livraison choisi |
| `payment_method` | `VARCHAR(64)`, nullable | Le moyen de paiement choisi |
| `issues` | JSON | Les problèmes gardés sur un panier : sorte, ligne, prix vu et nouveau prix en unités mineures, moyen de paiement, mode de livraison (absent d'un problème gardé avant la 0.5.7-alpha) |
| `codes` | JSON | Les codes de promotion saisis |
| `state` | `VARCHAR(16)`, indexé avec `placed_at` | `cart`, `quoted`, `placed` ou `cancelled` |
| `placed_at`, `cancelled_at` | `DATETIME`, nullable | Quand la commande a changé d'état |
| `customer` | `VARCHAR(255)`, nullable, indexé avec `placed_at` | L'identifiant stable de l'acheteur ; l'index sert les commandes d'un client, les plus récentes d'abord |
| `gift` | JSON, nullable | Les options de cadeau |
| `wish_list` | `CHAR(36)`, nullable | La liste de souhaits où la commande achète |
| `manual_discounts` | JSON | Les rabais accordés à la main |
| `status` | `VARCHAR(64)`, nullable | Le statut de l'application |
| `revision` | `INTEGER`, 1 par défaut | Un de plus par changement confirmé |
| `expired_at` | `DATETIME`, nullable | Quand la commande a expiré impayée |
| `payments_started` | `INTEGER`, 0 par défaut | Combien de paiements ont été commencés ; chaque début fait avancer la version ([payments.md](payments.md#payer-une-commande)) |
| `version` | `INTEGER` | Avancée par chaque écriture ; une écriture sur une copie périmée échoue avec l'`OptimisticLockException` de Doctrine |

- **L'application crée la table avec ses migrations** : `doctrine:migrations:diff` voit le mappage comme celui de ses
  propres entités. Une table créée avant la 0.5.5-alpha gagne `payment_method`, nulle pour les lignes existantes, et
  `issues`, que la migration remplit de `[]`. Une table créée avant la 0.5.6-alpha gagne `billing_address` et
  `tax_exemption`, qui peuvent être nulles, nulles pour les lignes existantes.
- **`add()` ne fait que planifier** : l'application valide son unité de travail, et un changement apporté à une
  commande trouvée est écrit avec ce même commit.
- **Une valeur stockée qu'aucun code n'aurait pu écrire** — une ligne sans quantité, une devise inconnue — est
  refusée à la lecture comme une erreur de conversion DBAL plutôt que lue dans une commande.

## Objets-valeurs

| Type | Règles |
|---|---|
| `SellableReference::of(string $type, string $id, ?string $configuration)` | Type : jusqu'à 32 lettres minuscules, chiffres ou `_`, commençant par une lettre ; identifiant : de 1 à 128 caractères ASCII visibles ; configuration : une empreinte de 16 chiffres hexadécimaux minuscules, ou aucune ; `value()` vaut `type:id`, ou `type.fingerprint:id`, relu par `fromValue()` |
| `Sellable::of(SellableReference, string $description, Money $unitPrice, string $taxCategory, ?OptionSet $options)` | Une référence sans configuration, une description, un prix unitaire de zéro ou plus, une catégorie de taxe ; aucune option par défaut, `withOptions()` |
| `PricingContext::of(int $quantity, DateTimeImmutable $at, ?string $customerGroup, ?string $channel)` | Au moins une unité ; un groupe ou un canal, quand il est donné, a un nom |
| `Adjustment::of(AdjustmentType, string $label, Money $amount, ?SellableReference $line, bool $neutral, ?string $origin)` | Un libellé que montre le reçu ; un montant signé ; une origine de 1 à 255 caractères ASCII visibles, ou aucune |
| `BillingAddress::of(string $name, list<string> $lines)` | Un nom et au plus 8 lignes, chacune de 1 à 255 caractères sur une ligne, jamais vide |

Chaque refus lève `InvalidValue` de `phil/ddd-bundle`. `LineNotInOrder` et `UnknownSellable` implémentent son
`DomainError`.

## Ailleurs

Les paiements sont dans [payments.md](payments.md), les reçus et les notes de crédit dans [receipts.md](receipts.md).
