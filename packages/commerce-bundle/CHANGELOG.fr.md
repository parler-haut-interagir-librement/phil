<!-- phil-dev source-sha256=3926bf1d18ea10c080c85233cb88a08ef95c0088854751cbb53f441b7be14922 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.9.0-alpha.

### Ajouté

- `Sellable::withMaxQuantity()` : le nombre d'unités d'un article qu'une commande contient au plus, toutes lignes
  comptées. Au-delà, `OrderModifier` lève `QuantityRefused`, et la revue d'un ancien panier signale
  `CartIssueKind::QuantityAboveLimit`, qui l'empêche d'être passé ; un `match` sur les sortes doit prévoir ce cas.
- `Application\Contract\SmallestQuantity`, étiqueté `phil_commerce.smallest_quantity` : la plus petite quantité qu'une
  ligne peut contenir d'un article, pour une page qui montre un prix avant qu'un panier le contienne. Une application
  dont le `UnitPriceResolver` refuse des quantités l'implémente.
- `Application\Contract\AllowedQuantities`, étiqueté `phil_commerce.allowed_quantities`, et `QuantityRange` : le minimum,
  le maximum et le pas d'une ligne, pour une page qui les dit avant que le panier refuse une quantité.
- `Domain\Exception\QuantityRefusal`, une interface avec les `messages` à montrer à l'acheteur : `QuantityRefused`
  l'implémente, de même que l'exception d'un `UnitPriceResolver` qui refuse une quantité.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.

### Corrigé

- Le nom d'un canal de plus de 255 caractères est refusé dès qu'il est donné : il atteignait la colonne, que la base
  refusait par une erreur, ou que MySQL coupait sans rien dire hors de son mode strict.

## 0.8.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, listez les lignes que l'ancienne collation avait confondues, puis
exécutez la migration que le prochain `doctrine:migrations:diff` écrit, qui amène les numéros de commande et les
clients à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.7](doc/fr/payments.md#mise-à-niveau-depuis-07). Sur PostgreSQL, la migration ajoute seulement
deux index et trois colonnes. Remplacez vos appels à `Payments::chargeOffSession()`. Avec
`refunds.single_step: true`, remplacez vos appels à `Refunds::grant()`, qui n'envoie plus l'argent : voir
[Remboursements](doc/fr/refunds.md#mise-à-niveau-depuis-07).

### Sécurité

- **Rupture.** Un prélèvement sans l'acheteur, relancé après une panne, pouvait débiter la carte deux fois : le paiement
  était enregistré après la réponse du processeur, et un nouvel essai prenait une autre clé.
  `OffSessionCharges::charge()` valide le paiement en base, puis appelle le processeur ; rappelée avec la même clé, ou
  par `finish()`, elle reprend le prélèvement interrompu. Remplacez vos appels à `Payments::chargeOffSession()`, qui
  demande maintenant un paiement préparé par `prepareOffSessionCharge()` et validé en base. Voir [Mise à niveau depuis
  0.7](doc/fr/payments.md#mise-à-niveau-depuis-07).
- **Rupture, avec `refunds.single_step`.** Un remboursement pouvait partir deux fois quand sa validation échouait : le
  processeur était appelé avant l'enregistrement, et un nouvel essai prenait une autre clé. `Refunds::grant()` accorde
  seulement ; `SingleStepRefunds::refund()` enregistre le remboursement, puis appelle le processeur, et `finish()`
  reprend, sous la même clé, celui qui a été interrompu. Remplacez vos appels à `grant()` : aucun n'envoie plus
  l'argent.
- Sur MySQL et MariaDB, la commande `A-1` n'est plus trouvée pour `a-1`, ni ses paiements, liens de paiement, reçu,
  devis, remboursements, modifications et journal, et une commande numérotée `a-1` n'est plus refusée comme un
  doublon : les numéros de commande ne fixaient aucune collation, si bien qu'ils ignoraient la casse.
  `BinaryKeysListener` leur donne `utf8mb4_bin` dans les neuf tables qui les portent.
- Sur MySQL et MariaDB, une requête sur les commandes du client `ann` ne rend plus celles de `Ann` : `customer`, dans
  les commandes et les devis, prend `utf8mb4_bin` dans la même migration, comme les employés que gardent les
  remboursements, les modifications et le journal (`granted_by`, `executed_by`, `prepared_by`, `confirmed_by`,
  `actor`).

### Ajouté

- **Migration.** `charge_key`, `saved_customer` et `saved_method` dans `phil_commerce_payment`, la clé étant unique dans
  sa commande.
- `OffSessionCharges`, avec `awaiting()` pour les prélèvements dont le résultat est inconnu ; `ChargeNotConfirmed`, qui
  nomme le paiement à reprendre. Voir [Prélever un moyen enregistré sans
  l'acheteur](doc/fr/payments.md#prélever-un-moyen-enregistré-sans-lacheteur).
- **Rupture pour vos propres passerelles.** `OffSessionGateway::findOffSessionCharge()` lit ce que le processeur tient
  déjà pour un paiement, et `ChargeRefused` dit qu'il n'a rien pris.
- `PaymentNotification` peut porter l'identifiant que la boutique donne au paiement : la notification d'un prélèvement
  dont la réponse s'est perdue le termine.
- `SingleStepRefunds`, un remboursement accordé et exécuté par une seule personne, et `RefundNotExecuted`, qui nomme le
  remboursement à reprendre. Voir [En une étape](doc/fr/refunds.md#en-une-étape).
- `RetriedTransaction`, une opération qui commence par un verrou, validée dans une transaction à elle et relancée, cinq
  fois au plus, quand le verrou est perdu ; et `LockLost`, qui le dit. Voir [Deux commis à la
  fois](doc/fr/refunds.md#deux-commis-à-la-fois).
- `Payments::complete()`, par lequel une passerelle qui est son propre processeur complète un paiement et fait annoncer
  la commande payée en entier. Voir [Une commande payée en entier](doc/fr/payments.md#une-commande-payée-en-entier).

### Modifié

- `Payments::abandonStale()` laisse les prélèvements sans l'acheteur, et `abandon()` refuse celui dont le résultat est
  inconnu : abandonné, il pourrait être prélevé de nouveau.
- **Migration.** Un index sur le client et la date de commande : trouver les commandes d'un client ne lit plus toute la
  table.
- Le reçu PDF nomme l'article visé par un ajustement. Le libellé `adjustment_on_line` (`%s: %s`) en donne la forme.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

### Corrigé

- Un remboursement hors ligne demandé deux fois avec la même clé d'idempotence est enregistré une seule fois.
- Retirer une ligne retire les rabais manuels accordés sur elle : ajouté de nouveau, l'article est à son prix.
- Un rabais manuel en pourcentage n'échoue plus sur un très grand montant.
- Sur MariaDB 11.6.2 et plus récent, le second de deux remboursements accordés en même temps sur le même paiement est
  accordé ou refusé comme sur MySQL et PostgreSQL, au lieu d'échouer avec l'erreur 1020, « Record has changed since last
  read » : `DoctrinePaymentLock` lance `LockLost`, et `RetriedTransaction` relance l'opération. Rien n'était remboursé
  en double, et rien ne l'est : elle n'est relancée que si son verrou a été perdu, avant que rien ne soit décidé.
  **Remplacez** `wrapInTransaction()` autour de `Refunds::grant()` par `RetriedTransaction::run()`, et lisez le paiement
  à l'intérieur.
- `DoctrineDocumentNumbering` enregistre lui-même le compteur d'une série, en SQL, sous le même verrou. Il n'était
  enregistré que si l'appelant vidait le gestionnaire d'entités (`flush()`) : un module qui garde ses documents avec DBAL
  seul, comme `phil/invoicing-bundle`, recevait le même numéro pour chaque document. La table ne change pas. Une série
  restée ainsi en arrière repart de sa rangée : mettez son `last_number` au dernier numéro donné avant le prochain
  document, comme le montre [Reçus](doc/fr/receipts.md) ; `phil/invoicing-bundle` 0.2.2-alpha le fait de lui-même.
- Un paiement ajouté et pas encore validé compte parmi ceux de la commande : deux paiements lancés dans une transaction
  ne demandent plus deux fois le montant entier, et un paiement hors ligne déclaré puis confirmé dans une transaction
  annonce la commande. Un `PaymentRepository` écrit par vous les rend aussi par `forOrder()`.

### Déprécié

- `DocumentSequence::next()`, qui n'avance un compteur qu'en mémoire : les numéros viennent de `DocumentRegister`.

## 0.7.0-alpha - 2026-12-26

### Ajouté

- `WishListPrivacy` : avec `phil/privacy-bundle` 0.6.4 ou plus récent, les listes de souhaits d'un membre font partie de
  ses demandes d'accès et d'effacement, qui les laissaient de côté tant que l'application n'écrivait pas les siens.
- Une commande gelée refuse tout changement : un module ou l'application dit quelles commandes il tient telles quelles
  par le nouveau port `Application\Contract\FrozenOrders`, étiqueté `phil_commerce.frozen_orders`, et `OrderFreeze` les
  lit tous. `OrderAmendments::reopen()`, `OrderLifecycle::reopen()`, `OrderLifecycle::force()` vers un panier ou une
  soumission et `Quotes::decline()` lèvent `OrderLocked::frozen()` ; `OrderChanges` lève `OrderChangeRefused::frozen()`,
  y compris pour un changement préparé avant le gel ; `FrozenOrderGuard` ferme la transition `reopen` du workflow. Une
  commande gelée se paie et s'annule toujours. Sans implémentation du port, rien ne change.

### Modifié

- La documentation avertit que `Payments::chargeOffSession()` ne se rappelle pas automatiquement après une exception ou
  un commit raté : chaque appel crée un autre paiement, et l'acheteur peut être débité deux fois. Elle dit quoi vérifier
  d'abord chez le processeur.
- Les dépendances de développement nomment `ext-posix`, qu'emploient les tests du logo du reçu.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.4.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.6.1-alpha - 2026-12-22

### Corrigé

- Un lien de paiement et le temps où une commande impayée est gardée durent le temps prévu autour d'un changement
  d'heure, quand l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

## 0.6.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.

## 0.5.8-alpha - 2026-12-16

### Sécurité

- `Payments::chargeOffSession()` refuse, par `PaymentRefused::notAcceptedThere()`, un moyen enregistré que le canal de
  la commande n'accepte pas, comme `start()` et `declareOffline()` : un moyen enregistré qu'un canal ne nomme pas
  pouvait encore être prélevé sur ses commandes.
- Exige `symfony/http-foundation` et `symfony/workflow` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/workflow`
  `CVE-2026-151742`.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/paged-media` 0.2.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.5.7-alpha - 2026-12-15

### Ajouté

- Prélever un moyen de paiement enregistré sans l'acheteur (v2-038) : `Payments::chargeOffSession(Order,
  SavedPaymentMethod, DateTimeImmutable, ?Money)` crée un paiement de la commande passée, pour ce qui reste à payer ou
  une part, et le demande à la passerelle du moyen enregistré, par le nouveau port
  `Application\Port\OffSessionGateway`, une `PaymentGateway` avec `chargeOffSession()`. Son état vient des
  notifications du processeur : un prélèvement refusé le fait échouer et libère sa part. `SavedPaymentMethod` tient le
  moyen et les références du processeur pour le client et pour le moyen de paiement ;
  `PaymentRefused::offSessionNotSupported()` refuse une passerelle sans le port.
- Capacités déclarées : une passerelle qui implémente le nouveau port `Application\Port\DeclaresCapabilities` répond
  une `GatewayCapabilities` de cas de `GatewayCapability` (`Refund`, `PartialRefund`, `DelayedCapture`,
  `PartialCapture`, `OffSessionCharge`), et `Payments` refuse ce qu'elle ne déclare pas avant de le lui demander, par
  `PaymentRefused::notDeclared()`. Une passerelle qui ne déclare rien est lue par ses ports, comme avant.
  `Payments::capabilities(string $method)` donne ce que fait la passerelle d'un moyen.
- Moyens de paiement et modes de livraison par canal : `Channel::acceptPaymentsBy()` et `deliverBy()` nomment les
  méthodes qu'un canal permet parmi celles de la boutique — `null`, par défaut, pour toutes, `[]` pour aucune —, relues
  par `paymentMethods()`, `deliveryMethods()`, `acceptsPaymentBy()` et `deliversBy()`. Le service `ChannelMethods`,
  enregistré avec DoctrineBundle, répond pour le canal d'une commande ; une commande sans canal, ou d'un canal qui n'est
  plus gardé, garde les méthodes de la boutique.
- `OrderModifier::chooseDeliveryMethod()` refuse un mode que le canal de la commande n'offre pas par le nouveau
  `MethodNotOffered` ; `OrderModifier::review()` garde un problème `PaymentMethodWithdrawn` sur un moyen de paiement que
  le canal n'accepte plus, et le nouveau `CartIssueKind::DeliveryMethodWithdrawn` (`CartIssue::deliveryMethodWithdrawn()`,
  `$deliveryMethod`) sur un mode de livraison qu'il n'offre plus, résolu par `Order::chooseDeliveryMethod()`.
  `OrderModifier` prend `ChannelMethods` en dixième argument, `$channelMethods`.
- `Payments::start()` et `declareOffline()` refusent un moyen que le canal de la commande n'accepte pas par
  `PaymentRefused::notAcceptedThere()`, avant qu'un paiement soit créé ; `Payments` prend `ChannelMethods` en dernier
  argument, `$channelMethods`.
- Documents par canal : `Channel::issueDocumentsAs(?Issuer)` et `documentIssuer()`. `Receipts` émet le reçu d'une
  commande au nom de l'émetteur de son canal quand le canal en a un, de `phil_commerce.receipts.issuer` sinon ; il prend
  le `ChannelRepository` en dernier argument, `$channels`.
- Les coordonnées et le logo d'un émetteur : `Issuer::of()` prend `$contact`, les lignes imprimées sous l'adresse — un
  téléphone, un courriel, un site —, et `$logo`, un nom de 1 à 64 caractères ASCII visibles ; la configuration prend
  `receipts.issuer.contact` et `receipts.issuer.logo`. Un émetteur gardé avant eux est lu sans eux.
- `ReceiptPdf` imprime les coordonnées sous l'adresse, et le logo de l'émetteur en haut à droite, un JPEG ou un PNG
  ajusté à 144 sur 54 points. Ses octets viennent du nouveau port `Application\Contract\DocumentLogos`, alias de
  `Infrastructure\Pdf\ConfiguredDocumentLogos`, qui lit les fichiers du nouveau `receipts.logos` et lève une exception
  quand un fichier configuré ne se lit pas ; `ReceiptPdf` le prend en dernier argument, `$logos`.
- Trois colonnes JSON nullables de `phil_commerce_channel` : `payment_methods`, `delivery_methods` et
  `document_issuer` ; générez leur migration par `doctrine:migrations:diff`. Un problème de la colonne `issues` de
  `phil_commerce_order` porte maintenant `delivery_method` ; un problème gardé avant est lu sans lui.

### Modifié

- Accepte `phil/ddd-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Accepte `phil/money` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.

### Sécurité

- Exige `phil/safe-http` 0.5.0-alpha, publiée en même temps que cette version avec ses correctifs de sécurité
  (identifiants gardés sur la première origine d'une redirection, résolution du nom bornée par le délai) ; les versions
  antérieures ne sont plus acceptées. Un hôte sans adresse échoue maintenant comme injoignable plutôt que refusé.

## 0.5.6-alpha - 2026-12-11

### Ajouté

- Capturer plus tard, une partie ou la totalité d'une autorisation : `Payments::capture(Payment, Money)` demande à la
  passerelle d'un paiement `Authorized` de capturer un montant au-dessus de zéro et d'au plus celui du paiement, par le
  nouveau port `Application\Port\CapturingGateway`, une `PaymentGateway` avec `capture()` ; toute autre passerelle,
  tout autre état ou montant est refusé par `PaymentRefused` (`notCapturable()`, `captureNotSupported()`, `amount()`).
  Rien ne change avant que la notification du processeur dise qu'il a capturé.
- Une notification `Captured` peut porter le montant capturé (`PaymentNotification::of()`) ; une capture de moins que
  le montant du paiement y ramène `Payment::$amount`, pour que le reste, libéré par le processeur, redevienne à payer
  sur la commande et ne soit plus remboursable. `Payment::$authorized` garde ce qui a été autorisé. Une capture de plus
  que le montant, de zéro ou dans une autre devise est refusée comme tout passage qui ne s'applique pas.
- Une colonne `authorized` de `phil_commerce_payment`, nullable, remplie quand une capture dit ce qu'elle a pris ;
  générez sa migration avec `doctrine:migrations:diff`.
- Le port `Application\Contract\SellableStock`, étiqueté `phil_commerce.sellable_stock` par l'autoconfiguration :
  `OrderModifier::review()` demande à chacun si le stock couvre encore les unités de chaque vendable sur les lignes du
  panier, sans leur configuration, et garde un problème `Unavailable` sur ses lignes quand l'un dit non. Le `Stock` du
  module de logistique l'implémente. `OrderModifier` reçoit les stocks en neuvième argument, `$stocks`.
- Une garantie de prix sur une vente différée : `DeferredSales::guaranteePrice(Order, Money, DateTimeImmutable)`
  plafonne ce que l'acheteur paie pour la commande, le noyau retranchant l'excédent comme une remise sur la commande
  déjà passée ; une garantie plus tardive remplace la précédente. `amountDue()` ne demande jamais plus que le prix
  garanti moins ce qui est payé, dépôt compris, et la vente se règle dès que ses paiements atteignent ce prix.
  `DeferredSale::priceCeiling()`, `payableTotal()` et `guaranteeDiscount()` ; `DeferredSaleRefused::priceCeiling()` pour
  un plafond qui n'est pas un montant positif dans la devise de la vente. phil/preorders-bundle lui confie le prix
  garanti : le plus bas total annoncé pour ce qui était déjà commandé, plus ce que l'acheteur a ajouté.
- Une colonne `price_ceiling` de `phil_commerce_deferred_sale`, nullable, le prix garanti en unités mineures ; générez
  sa migration avec `doctrine:migrations:diff`.
- Une exonération de taxe vérifiée sur pièce, gardée avec la commande : `Order::exemptFromTax()` donne au panier la
  `TaxExemption` de phil/tax, seulement une fois son adresse de facturation connue
  (`OrderLocked::noBillingAddress()`), et `taxExemption()` la relit. `Order::billingAddress()` et
  `changeBillingAddress()` tiennent à qui la commande est facturée, une `BillingAddress` d'un nom et d'au plus huit
  lignes ; une autre adresse, ou aucune, retire l'exonération. Passer la commande fige les deux.
  `OrderModifier::changeBillingAddress()` et `exemptFromTax()` recalculent.
- `Order::taxRatesDue()` : les taux encore dus à un instant, moins ceux que lève l'exonération tant qu'elle tient.
  `TaxOrderProcessor` les retire à l'instant de son horloge, le service `clock` quand il y en a un, donnée comme
  troisième argument, `$clock`.
- Un reçu copie l'adresse de facturation de la commande, et son exonération si elle tenait quand la commande a été
  passée ; `Receipt::billingAddress()` et `taxExemption()`, que gardent ses notes de crédit. `ReceiptPdf` imprime à
  qui la commande est facturée après les détails, libellé `billed_to`, et l'exonération après le total, avec les taxes
  qu'elle a levées et le numéro de la pièce, libellé `exemption`.
- Des colonnes `billing_address` et `tax_exemption` de `phil_commerce_order` et de `phil_commerce_receipt`, en JSON,
  qui peuvent être nulles ; générez leur migration avec `doctrine:migrations:diff`.

### Modifié

- Exige phil/tax 0.1.1, pour `TaxExemption`.

- La revue du panier marque `Unavailable` une ligne d'un type qu'aucun résolveur ne vend, au lieu de la laisser telle
  que l'application l'a tarifée : un tel panier n'est plus soumis ni passé tant qu'un résolveur ne vend pas le type ou
  que la ligne n'est pas retirée. Une application qui ajoute ses propres lignes par `Order::add()` enregistre un
  `SellableResolver` pour leur type.
- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.5.5-alpha - 2026-12-08

### Ajouté

- Les problèmes du panier, gardés sur le panier jusqu'à leur résolution et montrés à l'acheteur :
  `OrderModifier::review()` redemande pour chaque ligne ce qui est vendu maintenant et à quel prix. Un nouveau prix
  est pris et gardé comme `PriceChanged`, avec le prix que l'acheteur a vu, jusqu'à
  `Order::acknowledgePriceChanges()` ; une ligne retirée ou qui ne se commande plus par le canal — en rupture, hors de
  la sélection — est gardée comme `Unavailable` jusqu'à ce qu'elle soit retirée ou de nouveau vendue ; un moyen de
  paiement qui n'est plus accepté est gardé comme `PaymentMethodWithdrawn` jusqu'à ce qu'un autre soit choisi.
  `CartIssue` et `CartIssueKind` les décrivent ; `Order::issues()`, `raise()` et `resolve()` les gardent.
- `Order::paymentMethod()` et `choosePaymentMethod()`, le moyen que l'acheteur a choisi pour le panier, et
  `PaymentMethods`, les moyens acceptés maintenant — celui d'une passerelle enregistrée ou l'un de
  `phil_commerce.offline_payments` —, que le paquet donne à `OrderModifier`.
- Deux colonnes de `phil_commerce_order` : `payment_method`, qui peut être nulle, et `issues`, en JSON, qu'une
  migration remplit de `[]` pour les lignes existantes ; générez-la avec `doctrine:migrations:diff`.

### Modifié

- `OrderModifier::place()` revoit le panier avant de le placer, et lance `OrderLocked` en nommant les problèmes qui
  restent, gardés sur le panier pour que l'application les enregistre et les montre : un panier n'est plus placé à un
  prix que l'acheteur n'a pas vu, ni avec une ligne qui n'est plus vendue. `Order::place()` et `Order::quote()`
  refusent un panier où il reste un problème.

### Corrigé

- Les moments des commandes, des paiements, des remboursements, des reçus, des soumissions, des listes de souhaits,
  des liens de paiement et des mises de côté, et les moments que comparent leurs requêtes, sont enregistrés en UTC
  (`datetime_utc_immutable`) et relus comme le même instant : avec `datetime_immutable`, l'heure murale était gardée et
  relue dans le fuseau horaire par défaut de PHP, si bien qu'un moment pris en UTC revenait décalé de plusieurs heures
  partout où ce fuseau n'est pas UTC. La colonne reste un `DATETIME` ; les lignes écrites avant, par une application
  dont le fuseau horaire n'est pas UTC, contiennent son heure locale et sont désormais lues comme UTC.

### Sécurité

- `PaymentWebhookController`, auquel n'importe qui peut envoyer, lit une notification avec `RequestBody::read()` de
  phil/safe-http : un `Content-Length` qui déclare plus que `MAX_BYTES` reçoit la réponse `413` avant qu'un octet soit
  lu, là où le corps était d'abord lu jusqu'à un octet au-delà de la limite ; un corps sans longueur, ou plus long que
  ce que dit sa longueur, est encore lu jusqu'à un octet au-delà et pas plus loin. Exige `phil/safe-http` 0.3.0-alpha.
- `PaymentAttemptKey::forClientIp()` refuse un texte qui n'est pas une adresse IP sans le copier dans le message, qui
  peut atteindre un journal : `The client address is not an IP address.`

## 0.5.4-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.
- Le flux de travail `phil_commerce_order` ne lève plus `workflow.announce`, qui interrogeait après chaque transition
  chaque garde des transitions permises, celles de l'application comprises, sans que personne n'écoute.
  `phil_commerce.workflow_announce: true` le lève de nouveau ; chaque autre événement de `symfony/workflow` est levé
  comme avant. `OrderWorkflow::create()` reçoit l'indicateur après le répartiteur.
- `Payments` sans horloge annonce un achat au moment de l'horloge globale de `symfony/clock`, `Clock::get()`, que
  `ClockSensitiveTrait::mockTime()` fige dans un test. Exige `symfony/clock` 8.2.

### Sécurité

- Exige `phil/paged-media` 0.1.2-alpha, qui met un délai d'expiration sur ses appels au coffre, et n'accepte plus les
  versions vulnérables de ses propres dépendances ; les versions antérieures ne sont plus acceptées.

## 0.5.3-alpha - 2026-11-29

### Sécurité

- `PaymentWebhookController`, auquel n'importe qui peut envoyer, lisait le corps entier avant que la passerelle le
  vérifie, sans limite. Il lit le flux jusqu'à un octet au-delà de `PaymentWebhookController::MAX_BYTES`, 1 Mio, et pas
  plus loin, et répond `413` au-delà.

## 0.5.2-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.5.1-alpha - 2026-11-25

### Modifié

- `Order::force()` est interne, hors de l'API publique : `OrderLifecycle::force()` est son seul appelant, qui demande
  à `TransitionForcing`, journalise le passage avec sa raison et l'annonce ; un test garde tout autre appelant hors du
  bundle.

## 0.5.0-alpha - 2026-11-24

Une passerelle accuse réception d'un événement vérifié sur lequel la boutique n'agit pas au lieu de le refuser, pour
que le processeur cesse de l'envoyer. Une passerelle qui associe chaque cas de `PaymentEvent` avec un `match` exhaustif
ajoute `Ignored`.

### Ajouté

- `PaymentEvent::Ignored` et `PaymentNotification::ignored(string $id, string $type)` : une notification vérifiée d'un
  événement sur lequel la boutique n'agit pas, qui porte le type d'événement du processeur dans `ignoredType`, et
  `PaymentNotification::isIgnored()`. `PaymentNotification::of()` refuse `Ignored`, et `Payment::apply()` refuse une
  notification ignorée.
- `NotificationOutcome::Ignored` : `Payments::notify()` ne cherche aucun paiement pour une notification ignorée et ne
  change rien.
- `PaymentWebhookController` répond 204 à une notification ignorée sans validation, et journalise son identifiant, son
  type et le mode au niveau `info` du service `logger`, quand il y en a un, reçu comme troisième argument.

### Modifié

- `PaymentNotification::$externalReference` est nul pour une notification ignorée, et seulement pour elle.
- `Payments::notify()` renvoie la notification telle que la passerelle l'a lue comme troisième élément.
- `psr/log` est exigé.

## 0.4.0-alpha - 2026-11-20

Deux remboursements accordés en même temps sur le même paiement ne peuvent plus dépasser ensemble son montant ;
`Refunds::grant()` s'exécute dans une transaction. Voir [Mise à niveau depuis 0.3](doc/fr/refunds.md#mise-à-niveau-depuis-03).

### Ajouté

- `Application\Contract\PaymentLock`, qui retient un paiement pour un remboursement à la fois, et son adaptateur
  Doctrine `Infrastructure\Doctrine\DoctrinePaymentLock`, désigné par alias avec DoctrineBundle : la ligne du paiement
  verrouillée avec `SELECT …
  FOR UPDATE` jusqu'à la fin de la transaction, sur MySQL, MariaDB et PostgreSQL, sa version vérifiée contre la copie
  en mémoire, et ses remboursements lus par une lecture verrouillante.
- `Refunds` reçoit un `PaymentLock` comme dernier argument.
- Des tests d'intégration sur MySQL et PostgreSQL qui accordent deux remboursements d'un même paiement à partir de deux
  processus en même temps.

### Modifié

- `Refunds::grant()` prend le verrou du paiement avant de vérifier l'état du paiement et de compter ce qui reste : avec
  `DoctrinePaymentLock`, il lève une `LogicException` hors d'une transaction, et l'`OptimisticLockException` de
  Doctrine quand le paiement a changé depuis que le gestionnaire d'entités l'a lu.

### Sécurité

- Deux remboursements accordés au même moment sur le même paiement comptaient chacun ce qui restait avant que l'autre
  soit enregistré, et pouvaient ensemble dépasser le paiement : le second attend désormais la transaction du premier
  et compte son remboursement.

## 0.3.0-alpha - 2026-11-18

Les modes et les références de fournisseur des paiements et les propriétaires des listes de souhaits
se comparent octet par octet sur MySQL et MariaDB. Voir [Mise à niveau depuis 0.2](doc/fr/payments.md#mise-à-niveau-depuis-02).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, et ses `FIELDS` : les
  champs des entités du bundle qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- Sur MySQL et MariaDB, `method` et `external_reference` de `phil_commerce_payment` et `id` et `owner` de
  `phil_commerce_wish_list` prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` dans le schéma que
  génère l'ORM, par `Infrastructure\Doctrine\BinaryKeysListener`. PostgreSQL et SQLite gardent leur valeur par défaut,
  qui compare déjà les octets.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, une notification d'un fournisseur sur un
  paiement était appliquée à un autre paiement du même mode dont la référence ne différait que par la casse, et la clé
  unique du mode et de la référence refusait le second ; les listes de souhaits du propriétaire `Ann` étaient listées
  pour `ann`.

## 0.2.0-alpha - 2026-11-17

Un remboursement déjà accordé est refusé, et `PaymentGateway::refund()` et
`Payments::refund()` reçoivent une clé d'idempotence.

### Ajouté

- `Payment::hasApplied()` : si une notification de cet identifiant, ou un remboursement sous cette clé d'idempotence, a
  été appliqué.

### Modifié

- `PaymentGateway::refund()` reçoit un troisième argument, `string $idempotencyKey`, qu'un adaptateur remet à son
  processeur ; `Payments::refund()` le reçoit aussi et le transmet.
- `Payments::refund()` ne fait rien quand le paiement a déjà appliqué la clé : une passerelle qui est son propre
  processeur enregistre un remboursement tout de suite sous sa clé, et le lui redemander — tout le paiement ou une
  partie — était refusé une fois que ce qui restait ne le couvrait plus.

### Sécurité

- `Refunds::grant()` compte les remboursements exécutés et pas encore confirmés : une fois un remboursement demandé au
  processeur, il ne comptait plus jusqu'à la notification du processeur, si bien que 70 et 70 pouvaient être accordés
  sur un paiement de 100. Ce qui reste est désormais le montant du paiement, moins les remboursements accordés, et
  moins le plus grand de ce que le processeur a confirmé et de ce qui lui a été demandé.
- `Refunds::execute()` remet l'identifiant du remboursement à la passerelle comme clé d'idempotence : un remboursement
  redemandé, après un délai dépassé ou une panne, pouvait être fait deux fois par le processeur.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- `Order`, `OrderLine`, `Adjustment`, `AdjustmentType` (`Option`, `Promotion`, `Proration`, `Tax`, `Shipping`, `Fee`,
  `Tip`),
  `SellableReference`, `Sellable`, `PricingContext`, `LineNotInOrder`, `UnknownSellable`.
  `Adjustment::$origin`, ce qui a donné un ajustement tel que le nomme son processeur, gardé dans la colonne JSON
  `adjustments` sous `origin` ; une ligne sans la clé se lit comme un ajustement sans origine.
  `Order::adjustmentsByLine()` : les ajustements sur les lignes regroupés par ligne en un passage.
- Les options et les lignes configurées : `OptionSet`, `OptionDefinition` (texte, choix, encre, tirage, montant),
  `OptionKind`, `AmountRange`, un montant que l'acheteur choisit dans l'intervalle — payez ce que vous voulez, un don,
  un pourboire — facturé comme supplément de l'option, `TextConstraints`, `TextSource`, `PrintZone`, `OptionChoice`,
  `LineConfiguration`, `OptionValue`, `InvalidConfiguration`, `DrawRefused`, `OrderLocked::notPlaced()` ;
  `Sellable::$options` et `withOptions()` ; `OrderLine::$configuration`, `OrderLine::stored()` et `withDraws()` ;
  `SellableReference::$configuration`, l'empreinte des valeurs d'une ligne configurée, `configuredBy()`,
  `unconfigured()` et `fromValue()`, pour que deux configurations d'un même article vendable soient deux lignes ;
  `Order::add()` et `OrderModifier::add()` reçoivent une configuration et renvoient la ligne ; `Order::recordDraws()`.
- Les montants comptés avec `phil/money` et les taxes avec `phil/tax`, qu'exige le bundle : `TaxRateResolver`, sous
  `Application\Port`, renvoie son `TaxRate`.
- Les états de commande (`OrderState` : panier, soumise, passée, annulée), `Order::place()`, `Order::cancel()`,
  `OrderLocked`, `OrderModifier::place()`, qui passe la commande par le flux de travail des commandes quand il est
  câblé et reçoit qui la passe. Les soumissions : `Order::quote()` et `reopen()`, `Quote`, `QuoteState`,
  `QuoteRefused`, `QuoteRepository`, `DoctrineQuoteRepository`, `Quotes`.
- Le canal, le groupe de clients, le mode de livraison et les codes promotionnels d'une commande, lus par les
  résolveurs de prix et les processeurs de commande ; `OrderModifier::changeAudience()`, `chooseDeliveryMethod()`,
  `enterCode()` et `removeCode()`.
- `OrderModifier`, sur les ports `SellableResolver`, `UnitPriceResolver` et `OrderProcessor`, que l'autoconfiguration
  étiquette `phil_commerce.sellable_resolver`, `phil_commerce.unit_price_resolver` et `phil_commerce.order_processor`.
- Le port `SellableOptions`, étiqueté `phil_commerce.sellable_options`, lu par `LineOptions` pour `OrderModifier` et
  `OptionSupplementProcessor`, qui facture ce qu'ajoutent les options comme ajustements `Option` avant les taxes ; le
  port `OptionDrawer`, étiqueté `phil_commerce.option_drawer`, lu par `OptionDraws`, qui tire les options d'une
  commande payée une fois par unité.
- Les canaux : `Channel`, avec `expireUnpaidOrders()`, `unpaidExpiryHours()` (24 par défaut) et
  `expiredRetentionDays()` (30 par défaut), colonnes `unpaid_expiry_hours` et `expired_retention_days` ;
  `ChannelRepository` et `DoctrineChannelRepository` sur `phil_commerce_channel`, `Channels`, `UnknownChannel` ; le
  port `SellableAvailability`, étiqueté `phil_commerce.sellable_availability`, dont `offerThrough()` répond une
  `Offer` — une `Visibility`, `Listed`, `Unlisted` pour le lien direct seulement, ou `Hidden`, puis si une commande
  peut le contenir et si son prix est montré —, la plus stricte de chaque sélection donnée par `SellableOffers` aux
  pages et lue par `OrderModifier`, qui refuse avec `NotSoldThere` une ligne qu'aucune commande de son canal ne peut
  contenir.
- `TaxOrderProcessor` et `ConfiguredTaxRates`, sur la configuration `phil_commerce.tax_rates`, dont les catégories de
  taxe, les zones et les codes de taux avec trait d'union (`CA-QC`) sont gardés tels qu'écrits. `TaxOrderProcessor` lit
  les promotions de chaque ligne par `Order::adjustmentsByLine()`, si bien qu'un recalcul est linéaire en lignes et en
  ajustements, et taxe chaque ligne avec ses ajustements `Option` et `Proration`.
- Les prix taxes comprises : `Order::taxIncluded()`, `changeTaxIncluded()` et `includedTax()`, colonne
  `tax_included` ; `OrderModifier::changeTaxIncluded()` ; `TaxOrderProcessor` retire les taxes de chaque ligne et les
  marque neutres ; `Receipt::includedTaxes()` ; `ReceiptPdf` les imprime après le total, libellés `included` et
  `taxes_included`.
- Les commandes enregistrées en une ligne de `phil_commerce_order` avec DoctrineBundle, indexées sur l'état et le
  moment où elles sont passées : l'association par attributs, les types de colonne `phil_commerce_order_lines` et
  `phil_commerce_adjustments`, une colonne de version, `OrderRepository` et `DoctrineOrderRepository`. Une ligne
  configurée garde sa configuration dans la colonne `lines`, sous `configuration`, avec sa `version`
  (`LineConfiguration::VERSION`) ; un ajustement sur elle garde l'empreinte de la ligne. L'association fonctionne sur
  SQLite, MySQL 8.4 et PostgreSQL 17 : chaque colonne `lines` est entre guillemets, et aucune colonne JSON ne déclare
  de valeur par défaut.
- Les paiements : `Payment` et ses états, `PaymentEvent`, `PaymentNotification`, `PaymentStart`, `OrderPayments`
  et `OrderPaymentState`, `PaymentRefused`, `InvalidNotification` ; le service `Payments` et ses issues ; le port
  `PaymentGateway`, étiqueté `phil_commerce.payment_gateway` ; `PaymentRepository` et `DoctrinePaymentRepository` sur
  `phil_commerce_payment` ; `PaymentWebhookController`. Une notification de remboursement dans une autre devise que
  celle du paiement est refusée (`NotificationOutcome::Refused`, 204). `Payments` reçoit l'`OrderRepository`, le
  répartiteur d'événements, les modes hors ligne et une horloge PSR-20, tous facultatifs.
- `Order::countPaymentStart()` et `paymentsStarted()`, colonne `payments_started` : chaque paiement commencé fait
  avancer la version de la commande, si bien que de deux paiements commencés en même temps sur la même copie d'une
  commande, la seconde validation échoue comme périmée.
- Les paiements abandonnés : `PaymentState::Abandoned`, `Payment::abandon()`, `Payments::abandon()` et
  `Payments::abandonStale()` ; un passage en caisse que l'acheteur a quitté peut être abandonné, un paiement abandonné
  libère sa part, et une notification tardive s'applique encore à lui.
- La modification d'une commande passée : `OrderAmendments`, `OrderPayments::overpaid()`.
- Les ventes différées, une par commande : `DeferredSalePolicy` (acompte, déclencheur du solde, engagement du stock,
  exécution, jours jusqu'à l'échéance) avec `preorder()`, `installments()` et `layaway()`, `Deposit`,
  `BalanceTrigger`, `StockCommitment`, `Fulfilment`, `DeferredSaleState`, `DeferredSale` sur
  `phil_commerce_deferred_sale`, `DeferredSaleRefused` ; les événements de domaine `DeferredSaleOpened`,
  `DepositReceived`, `BalanceCalled`, `DeferredSaleSettled`, `DeferredSaleCancelled`, `StockCommitted` et
  `StockReleased`, levés par leurs classes ; le port `Application\Contract\StockCommitments`, étiqueté
  `phil_commerce.stock_commitments` ; `DeferredSales`, qui suit les paiements d'une commande, appelle un solde par son
  déclencheur et les soldes dus par lots d'au plus 1 000, et dit ce qui est dû et si la marchandise peut partir ;
  `Domain\Contract\DeferredSaleRepository` et `DoctrineDeferredSaleRepository`, qui liste les soldes dus par DBAL. Le
  bundle exige `symfony/event-dispatcher-contracts`.
- `PaymentAttemptKey`, `PaymentAttemptPolicy`, `PaymentAttemptState`, `PaymentAttemptDecision`,
  `PaymentAttemptLimiter` ; le port `PaymentAttemptStateStore`, sous `Application\Port`.
- Les reçus et les notes de crédit : `Receipt`, `DocumentKind`, `Issuer`, `ReceiptRefused` ; le service `Receipts` et
  la configuration `phil_commerce.receipts`, dont `receipt_prefix` et `credit_note_prefix` sont refusés quand un
  préfixe et `number_digits` dépassent les 32 caractères d'un numéro de document
  (`PhilCommerceBundle::DOCUMENT_NUMBER_LENGTH`), ou quand les deux préfixes sont égaux, et dont les codes
  `issuer.tax_numbers` sont gardés tels qu'écrits ; le port `DocumentNumbering` et `DoctrineDocumentNumbering` sur
  `phil_commerce_document_sequence` ; `ReceiptRepository` et `DoctrineReceiptRepository` sur `phil_commerce_receipt`.
  `Receipts::issue()` et `credit()` vérifient de nouveau une fois le numéro pris, sous le verrou de la série, si bien
  que deux émissions concurrentes pour une commande donnent un reçu et qu'une ligne n'est jamais créditée deux fois.
  `DoctrineDocumentNumbering` relit la ligne de la série une fois verrouillée, et crée la première ligne d'une série
  dans un point de sauvegarde.
- La facture PDF : `ReceiptPdf`, écrite par le `Document` natif de `phil/paged-media`, qu'exige le bundle ; Helvetica
  par défaut, ou une police TrueType et son gras donnés par l'application ; PDF/A-2u pour un reçu archivé ; le titre,
  l'auteur et la date de création du document sont ceux du reçu. Le signe moins, l'espace insécable étroite et les
  espaces fines s'impriment comme leurs équivalents Windows-1252, et une longue description passe à la ligne sous sa
  ligne. Les options d'une ligne configurée s'impriment sous elle, libellés `option` et `to_draw`.
- Le cycle de vie de la commande comme la machine à états `phil_commerce_order` de `symfony/workflow`, qu'exige le
  bundle : `OrderWorkflow`, `OrderMarkingStore`, le service `phil_commerce.order_workflow`, `OrderWorkflowPass`, qui
  l'ajoute à `workflow.registry` ; `OrderLifecycle` (`quote()`, `place()`, `reopen()`, `cancel()`, `expire()`,
  `apply()`, `force()`, `changeStatus()`) ; le journal `OrderStateChange`, `Domain\Contract\OrderJournal` et
  `DoctrineOrderJournal` sur `phil_commerce_order_state_change` ; les passages forcés par le port
  `Application\Contract\TransitionForcing`, refusés par `DenyForcing` par défaut, journalisés avec leur raison et
  annoncés par `OrderStateForced` ; `OrderCancelled`, levé par `OrderLifecycle` chaque fois qu'une commande finit
  annulée — annulée, expirée ou forcée —, avec son numéro, l'état qu'elle a quitté, son canal, son client, si elle a
  expiré et qui l'a annulée ; `Order::force()`, `OrderLocked::forcingRefused()` et `blocked()` ; les statuts de
  l'application, `phil_commerce.order_statuses`, `Order::status()` et `changeStatus()`, effacés par chaque passage,
  `OrderLocked::status()`.
- Le client d'une commande, `Order::customer()` et `assignCustomer()`, colonne `customer`, un identifiant stable
  vérifié par `Identifier`, qui refuse une adresse courriel.
- Les options cadeau : `GiftOptions`, `Order::giftOptions()` et `offerAsGift()`, colonne `gift` ;
  `OrderModifier::offerAsGift()` ; `GiftWrapping`, le processeur de commande de `phil_commerce.gift_wrapping`, qui
  facture un ajustement `Fee` d'origine `gift_wrap` ou `gift_wrap:recycled` par commande emballée et refuse les
  options que la boutique n'offre pas.
- Les listes de souhaits partagées par un lien où d'autres achètent : `WishList`, `WishListItem`,
  `Domain\Contract\WishListRepository`, `DoctrineWishListRepository` sur `phil_commerce_wish_list`, `WishLists`
  (`create()`, `share()`, `shared()`, `buyFrom()`, `recordPurchase()`, à l'écoute d'`OrderPurchased`),
  `Order::wishList()` et `buyFromWishList()`, colonne `wish_list` ; `SecretToken`, 192 bits aléatoires montrés une
  fois et enregistrés comme leur SHA-256, pour lequel le bundle exige `ext-sodium`.
- `OrderPurchased`, levé par `Payments` une fois par commande quand le paiement qui la complète est appliqué : le
  numéro, le canal, le client et le total de la commande.
- Les rabais manuels : `ManualDiscount` (`amount()`, `share()`), `Order::manualDiscounts()`, `grantManualDiscount()`
  et `withdrawManualDiscount()`, colonne `manual_discounts` ; `OrderModifier::grantManualDiscount()` et
  `withdrawManualDiscount()` ; `ManualDiscountProcessor`, étiqueté après les options et les promotions du catalogue et
  avant les taxes, dont les ajustements `Promotion` d'origine `manual:<key>` répartissent un rabais sur toute la
  commande entre ses lignes.
- Les paiements hors ligne : `phil_commerce.offline_payments`, `Payment::declareOffline()`, `isOffline()`,
  `confirmReceived()`, `cancelOffline()` et `recordOfflineRefund()`, colonne `offline` ; `Payments::declareOffline()`,
  `confirmOffline()`, `cancelOffline()` et `offlineMethods()` ; `Payments::refund()` enregistre tout de suite un
  remboursement hors ligne et `abandonStale()` laisse les paiements hors ligne tranquilles ;
  `PaymentRefused::offline()` et `notOfflineMethod()`.
- Les liens de paiement qui expirent : `PaymentLink`, `Domain\Contract\PaymentLinkRepository`,
  `DoctrinePaymentLinkRepository` sur `phil_commerce_payment_link`, `PaymentLinks` (`create()`, `open()`,
  `revokeAll()`), `phil_commerce.payment_links` (72 heures par défaut, 720 au plus).
- Les changements des commandes passées, préparés, confirmés et versionnés : `OrderChange`, `OrderChangeState`,
  `OrderChangeLine`, `OrderChangeRefused`, `Domain\Contract\OrderChangeRepository`, `DoctrineOrderChangeRepository`
  sur `phil_commerce_order_change`, `OrderChanges` (`prepare()`, `confirm()`, `abandon()`) ; `Order::revision()` et
  `recordRevision()`, colonne `revision`.
- L'expiration des commandes impayées : `Order::expire()` et `expiredAt()`, colonne `expired_at` ;
  `OrderExpiry::sweep()` et `ExpirySweep` ; `Domain\Contract\ExpiringOrders`, implémenté par
  `DoctrineOrderRepository`, qui efface une commande expirée avec ses paiements qui n'ont rien capturé, ses liens de
  paiement, ses changements et son journal ; `phil_commerce.order_expiry` pour les commandes d'aucun canal que connaît
  la boutique.
- Les remboursements en deux étapes : `Refund`, `RefundState`, `Domain\Contract\RefundRepository`,
  `DoctrineRefundRepository` sur `phil_commerce_refund`, `Refunds` (`grant()`, `execute()`, `withdraw()`),
  `phil_commerce.refunds.single_step` ; `PaymentRefused::refundSettled()` ; `OrderRefunded`, levé par `Refunds` une
  fois par remboursement exécuté, avec le numéro de la commande, les identifiants du remboursement et du paiement, le
  canal et le client de la commande, et le montant.
- `Application\Contract\OrderShipments`, quand une commande ou une de ses lignes a quitté la boutique, désigné par
  alias sur `UnknownShipments`, qui n'en connaît aucune, pour qu'un module de logistique ou l'application le remplace.
- Le registre des documents : `DocumentType`, les ports `Application\Contract\DocumentTypes`, étiqueté
  `phil_commerce.document_types`, et `Application\Contract\DocumentSeries`, qu'implémente
  `DoctrineDocumentNumbering` ; `CoreDocumentTypes`, `DocumentRegister`, `phil_commerce.document_types` ; deux types ne
  partagent jamais un code ou un préfixe. Chaque type a une `Visibility` — listé parmi les documents de l'acheteur, par
  lien direct seulement, ou gardé pour la boutique, la valeur par défaut —, les reçus et les notes de crédit étant
  listés ; `DocumentRegister::listed()`, la clé `visibility` de `phil_commerce.document_types`. Le bundle exige
  `psr/clock`.
- La recette Flex sous `recipe/` : le bundle enregistré, `config/packages/phil_commerce.yaml` et la route du point de
  terminaison du webhook.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
