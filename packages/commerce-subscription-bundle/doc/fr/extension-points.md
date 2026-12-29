<!-- phil-dev source-sha256=70ae0635d32f57150b8251dfa37dca72527f987b60acc0dc29d6bde06e300915 -->
# Points d'extension

Ce que le module branche dans `phil/commerce-bundle`, et ce qu'une application configure ou utilise. Les ports du
noyau et leurs contrats y sont décrits.

## Les ports du noyau qu'il implémente

| Port | Service | Étiquette |
|---|---|---|
| `SellableResolver` | `OfferSellables`, pour les types de référence `offer`, `subscription` et `gift` | `phil_commerce.sellable_resolver`, par l'autoconfiguration du noyau |
| `OrderProcessor` | `ProrationOrderProcessor`, les ajustements `Proration` d'un changement sur-le-champ et du crédit reporté | `phil_commerce.order_processor`, après `OptionSupplementProcessor` et les promotions du catalogue, avant `TaxOrderProcessor` |

Les prix viennent des résolveurs, chaque montant est un `Money` dans la devise de la commande, et les taxes sont
calculées par le noyau sur chaque ligne. Voir [Portée](scope.md).

## Fonctionnalités

Les fonctionnalités qu'énumère une offre portent les noms de l'application : `FeatureAccess::features()` et `grants()`
disent ce qu'un abonné peut utiliser, et un indicateur de fonctionnalité qui dépend d'un palier lit `grants()`.
`FeatureAccess::forget()` oublie ce qu'il a lu d'un abonné dont l'abonnement a changé hors de `Subscriptions`, ou d'un
membre qui a rejoint ou quitté une organisation. Voir [Fonctionnalités](features.md).

## Organisations

L'application implémente `Application\Contract\OrganizationMembership` : `organizationsOf(member)` retourne les
identifiants stables des organisations auxquelles appartient un membre. Déclaré comme service, c'est celui que reçoit
`FeatureAccess` ; sans lui, aucune organisation n'ouvre ses fonctionnalités. Voir [Organisations](organizations.md).

## Adresses de livraison

L'application implémente `Application\Contract\PhoneRequirement` quand ses transporteurs demandent un numéro de
téléphone selon d'autres règles qu'une liste de modes de livraison, et l'enregistre sous cette interface comme alias.
Un autre paquet lit une adresse de livraison par `DeliveryAddresses::of()` et `ofOrder()`, derrière un port qui lui est
propre. Voir [Adresses de livraison](delivery-addresses.md).

Avec `phil/benefit-deliverables` installé, `SubscriberAddresses` répond à son port `DeliveryAddressProvider`, sous cette
interface. Une application qui expédie selon d'autres règles, à l'adresse d'une seule famille d'offres par exemple,
déclare son propre service sous l'interface.

## Dépôts

`OfferRepository`, `SubscriptionRepository`, `GiftRepository`, `SeatRepository`, `DeliveryAddressRepository` et
`PriceIncreaseRepository` sont des alias publics de leurs adaptateurs Doctrine ; un stockage propre à l'application
garde `findByCodes()` et `forSubscribers()` capables de lire plusieurs rangées d'un coup, les balayages —
`periodOverBy()`, `pendingWithoutOrder()`, `pendingCreatedBefore()`, `unpaidSince()` — bornés par leur limite, `findByCodeHash()` sur un
index, `holdsSeat()` qui compte les places attribuées avant celle du membre plutôt que de les lire, et
`DeliveryAddressRepository::erase()` et `purge()` idempotents, qui écrivent sur-le-champ, chaque lot de purge étant
borné par sa limite, et `PriceIncreaseRepository::awaitingPriceNotice()` borné par sa limite.

## Événements

`SubscriptionStarted`, `SubscriptionRenewed`, `SubscriptionPaymentFailed` et `SubscriptionEnded`, tous des
`SubscriptionEvent`, répartis par leur classe — voir [Événements](subscriptions.md#événements). Un écouteur s'y
abonne avec `#[AsEventListener]`.

## Configuration

| Option | Ce qu'elle étend |
|---|---|
| `payment_attempts` | Combien de paiements échoués d'un renouvellement mettent fin à un abonnement |
| `abandon_pending_after_days` | Combien de jours une première période impayée reste en attente avant que le balayage y mette fin |
| `unpaid_after_days` | Combien de jours un renouvellement ou un changement de palier impayé attend avant que le balayage l'abandonne |
| `end_past_due_after_days` | Combien de jours un abonnement reste en souffrance avant que le balayage y mette fin |
| `immediate_downgrades` | Si un changement sur-le-champ vers un palier inférieur est calculé au prorata maintenant plutôt qu'au renouvellement suivant |
| `gift_redeem_within_days` | Combien de jours le code d'un cadeau permet de l'échanger |
| `price_increases` | Combien de jours d'avance une hausse de prix est annoncée, et combien de temps elle peut être refusée |
| `delivery_addresses` | Combien de temps les adresses de livraison sont gardées, quels transporteurs demandent un numéro de téléphone, comment la purge s'exécute |

Voir [Configuration](configuration.md).

## Services

| Service | Comment une application l'utilise |
|---|---|
| `Subscriptions` | Abonne, renouvelle, enregistre les paiements et les échecs, annule, change de palier, balaie ; public — voir [Abonnements](subscriptions.md) et [Changer de palier sur-le-champ](proration.md) |
| `Gifts` | Les cadeaux achetés, payés et échangés par un code ; public — voir [Cadeaux](gifts.md) |
| `Seats` | Les places de l'abonnement d'une organisation ; public — voir [Organisations](organizations.md) |
| `FeatureAccess` | Ce qu'un abonné ou un membre peut utiliser ; public, remis à zéro entre les requêtes |
| `PriceIncreases` | Les hausses de prix annoncées d'avance, leurs avis et leurs refus ; public — voir [Hausses de prix](price-increases.md) |
| `DeliveryAddresses` | Les adresses de livraison, leurs copies dans chaque commande, leur effacement et leur purge ; public — voir [Adresses de livraison](delivery-addresses.md) |
