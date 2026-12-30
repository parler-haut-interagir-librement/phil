<!-- phil-dev source-sha256=e9fb489fb78b0e916bddc6a80bdc02df7f8e0ccfbeb27fe8014bc58265b2593d -->
# Points d'extension

Ce que le module branche dans `phil/commerce-bundle`, et ce qu'une application implémente, configure ou utilise. Les
ports du noyau et leurs contrats y sont décrits.

## Les ports du noyau qu'il implémente

| Port | Service | Étiquette |
|---|---|---|
| `PaymentGateway` | `ReturnsGateway`, pour la méthode `exchange` | `phil_commerce.payment_gateway` |
| `DocumentTypes` | `ReturnDocumentTypes`, la série `return_slip` | `phil_commerce.document_types`, par autoconfiguration |

Voir [Portée](scope.md).

## Ses propres ports

### `Restocking`

`Phil\CommerceReturnsBundle\Application\Port\Restocking` — remet sur la tablette ce qui est revenu en état d'être
revendu. Un service qui l'implémente reçoit l'étiquette `phil_commerce_returns.restocking` par autoconfiguration ;
chacun s'exécute à la réception d'un retour, dans la transaction qui l'enregistre.

| Méthode | Contrat |
|---|---|
| `restock(SellableReference $line, int $quantity, string $return, DateTimeImmutable $at): void` | Remet les unités en place — un mouvement de stock de `phil/commerce-logistics-bundle`, ou celui de l'application ; `$line` est la référence de la ligne de commande, et ce qui retourne sur la tablette est son vendable `unconfigured()` |

`Infrastructure\Logistics\LogisticsRestocking` est celui du module, sur `phil/commerce-logistics-bundle`, enregistré et
étiqueté quand `logistics_restocking` est activé ; une application qui remet en stock autrement le laisse désactivé, pour
qu'aucune unité ne revienne deux fois.

### `StoreCreditGranter`

`Phil\CommerceReturnsBundle\Application\Port\StoreCreditGranter` — donne à un client un crédit en magasin pour un
retour. `StoredValueStoreCredit` utilise `phil/commerce-stored-value-bundle` quand il est enregistré ; sinon, une
application fait pointer le port vers le sien par un alias.

| Méthode | Contrat |
|---|---|
| `grant(string $customer, Money $amount, DateTimeImmutable $at, string $note, string $orderNumber): void` | Crédite le client du montant, dans la devise de la commande |

### `SetParts`, `SpecialDiscounts`, `ShipmentDates`

`Phil\CommerceReturnsBundle\Application\Contract\…` — ce que d'autres modules savent d'une commande. Chacun est servi par
un adaptateur que le module enregistre quand le module qui sait l'est lui-même ; sinon, une application fait pointer
le port vers son propre service par un alias.

| Port | Méthode | Adaptateur |
|---|---|---|
| `SetParts` | `partsOf(SellableReference $reference): list<string>` — les parties qu'une unité d'un ensemble contient, comme les lignes de commande les nommeraient | `CatalogSetParts`, sur `phil/commerce-catalog-bundle` |
| `SpecialDiscounts` | `isSpecial(Adjustment $adjustment): bool` — si un ajustement de promotion est celui d'une promotion spéciale | `PromotionSpecials`, sur `phil/commerce-promotions-bundle` |
| `ShipmentDates` | `lastShippedAt(string $orderNumber): ?DateTimeImmutable` | `LogisticsShipmentDates`, sur `phil/commerce-logistics-bundle` |

### `ReturnLabels`

`Phil\CommerceReturnsBundle\Application\Contract\ReturnLabels` — demande à un transporteur l'étiquette d'un retour
autorisé. L'application l'implémente — un adaptateur par transporteur — et fait pointer le port vers lui par un alias ;
`Returns::label()` est refusé sans adaptateur.

| Méthode | Contrat |
|---|---|
| `labelFor(ReturnRequest $return, DateTimeImmutable $at): ReturnLabel` | Le transporteur, le numéro de suivi, et la référence propre à l'adaptateur vers le fichier de l'étiquette |

### `GuestContacts`

`Phil\CommerceReturnsBundle\Application\Contract\GuestContacts` — le courriel qu'une cliente sans compte a donné pour
une commande. Le noyau ne garde aucun courriel : le paiement de l'application l'implémente et fait pointer le port vers
son service quand elle active `guest_returns`. Il est interrogé quand un lien est demandé et à chaque usage du lien, qui
se ferme dès que le courriel change.

| Méthode | Contrat |
|---|---|
| `emailOf(string $orderNumber): ?string` | Le courriel donné au paiement ; `null` quand la commande est inconnue ou qu'aucun n'a été donné |

### `RecentPrices`

`Phil\CommerceReturnsBundle\Application\Contract\RecentPrices` — les prix auxquels un article s'est vendu, tirés de
l'historique des ventes ou des prix de l'application. Exigé quand `receiptless.mode` accepte les retours sans reçu : la
construction du conteneur échoue sans un service de ce nom.

| Méthode | Contrat |
|---|---|
| `lowestPrice(SellableReference $sellable, Currency $currency, DateTimeImmutable $since, DateTimeImmutable $until): ?Money` | Le plus bas prix d'une unité sur la période, dans cette devise ; `null` quand elle ne s'est pas vendue alors |

### `ReturnSlipRenderer`

`Phil\CommerceReturnsBundle\Application\Contract\ReturnSlipRenderer` — produit un bordereau en PDF.
`PagedMediaReturnSlips` le sert quand `phil/paged-media` est installé ; une application fait pointer le port vers son
propre moteur de rendu pour produire son propre bordereau.

| Méthode | Contrat |
|---|---|
| `render(ReturnSlip $slip, ?string $locale = null): string` | Les octets du PDF, dans la locale donnée |

## Dépôts

`ReturnRepository` est un alias public de `DoctrineReturnRepository` ; une application le fait pointer vers un service
à elle qui respecte le même contrat. Son `lockOrder()` est pris avant que les retours d'une commande soient lus : de
deux demandes d'une même commande faites en même temps, l'écriture de la seconde doit être refusée — un verrou, ou une
version comparée puis remplacée, dans la même transaction que le retour qu'elle ajoute.

`CustomerReturns` est un alias public de `DoctrineCustomerReturns`, pour les demandes d'accès et d'effacement ([Données
personnelles](returns.md#données-personnelles)) ; une application qui remplace `ReturnRepository` lui donne aussi le
sien.

## Configuration

| Option | Ce qu'elle étend |
|---|---|
| `window_days` | Combien de jours après qu'une commande est passée — ou expédiée pour la dernière fois — sa marchandise peut revenir ; 30 par défaut |
| `window_from` | `placed`, la valeur par défaut, ou `shipped` : la dernière expédition de la commande, quand le module de logistique en connaît une |
| `restocking_fee` | La part retenue sur les lignes dont la boutique n'est pas responsable, en parties par million |
| `delivery_refund` | `never`, `shops_fault` (la valeur par défaut) ou `whole_order` : quand les frais de livraison sont rendus |
| `expiry_days` | Combien de jours un retour autorisé attend sa marchandise avant que `expire()` le fasse expirer ; `null`, la valeur par défaut, pour toujours |
| `rate_limiter` | Le service d'une fabrique de `symfony/rate-limiter` qui borne les retours que chaque client demande ; `null`, la valeur par défaut, pour aucune |
| `logistics_restocking.enabled` | Remet les unités revendables dans le stock de `phil/commerce-logistics-bundle`, qui doit être enregistré ; désactivé par défaut |
| `logistics_restocking.location` | Le code de l'emplacement où va chaque retour, de 1 à 64 caractères ; `null`, la valeur par défaut, pour celui d'où chaque *SKU* est parti |
| `slips.prefix`, `slips.digits` | Le préfixe et les chiffres des numéros de bordereau ; `RS-` et 8 par défaut |
| `guest_returns.enabled` | Les retours sans compte par `GuestReturns`, l'application implémentant `GuestContacts` ; désactivé par défaut |
| `guest_returns.secret` | Le secret qui signe les liens, 32 octets ou plus ; requis quand c'est activé — une variable d'environnement, par exemple |
| `guest_returns.link_minutes` | Combien de temps un lien ouvre les retours de la commande ; 1440, un jour, par défaut |
| `guest_returns.rate_limiter` | Le service d'une fabrique de `symfony/rate-limiter` qui borne les liens demandés pour chaque commande ; `null`, la valeur par défaut, pour aucune |
| `shop_reasons.reasons` | Les raisons de la boutique par code — de 1 à 32 lettres minuscules, chiffres et soulignés —, chacune avec la raison du module sous laquelle elle tombe ; aucune par défaut |
| `shop_reasons.required_from_staff` | Si un retour demandé par le personnel en nomme une pour chaque ligne ; `true` par défaut |
| `receiptless.mode` | `refused`, la valeur par défaut, `credit_or_exchange` ou `refund` : les retours sans reçu, l'application implémentant `RecentPrices` |
| `receiptless.price_days`, `receiptless.period_days` | Jusqu'où remonter pour le plus bas prix d'une unité, et pour compter les retours sans reçu d'un client ; 30 jours chacun par défaut |
| `receiptless.max_returns`, `receiptless.max_value` | Les bornes d'un client sur la période : 1 retour par défaut, et aucune borne sur la valeur, en unités mineures ; `null` pour aucune borne |

Une limite de débit compte dans le stockage que nomme sa fabrique : derrière un répartiteur de charge, un stockage
partagé par tous les serveurs, pour qu'un client ne puisse pas dépenser la limite une fois par serveur.

## Événements

`ReturnStateChanged`, `ReturnSettled` et `ReturnCreditNoteIssued` sont émis par leur classe par `event_dispatcher`,
quand il y en a un : une application les écoute avec `#[AsEventListener]` ou l'étiquette `kernel.event_listener` —
voyez [Retours](returns.md#événements).

## Traductions

Les mots du bordereau sont les clés `phil_commerce_returns.slip.*` et `phil_commerce_returns.reason.*` du domaine
`phil_commerce_returns`, traduites dans `translations/phil_commerce_returns.en.php` et `.fr.php` ; une application les
remplace dans ses propres traductions, et traduit ses propres raisons sous `phil_commerce_returns.shop_reason.<code>`.

## Services

| Service | Comment une application l'utilise |
|---|---|
| `Returns` | Les demandes, les étapes, le règlement, l'expiration, les étiquettes, l'anonymisation ; public — voyez [Retours](returns.md) |
| `ReturnCreditNotes` | Émet la note de crédit d'un retour ; public — voyez [Notes de crédit et bordereaux](credit-notes-and-slips.md) |
| `ReturnSlips` | Le bordereau d'un retour autorisé, et son PDF ; public, enregistré quand un moteur de rendu l'est |
| `GuestReturns` | Les retours sans compte, par un lien signé ; public, enregistré avec `guest_returns` — voyez [Retours](returns.md) |
| `ShopReasons` | Les raisons de retour de la boutique, pour une liste où choisir ; public — voyez [Retours](returns.md#les-raisons-de-la-boutique) |
