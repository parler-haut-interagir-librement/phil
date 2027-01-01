<!-- phil-dev source-sha256=1224634f4df1537cf256eefe9291f29d5ac079d9ba00df205d3545fc4eac5b88 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-subscription-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.1-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.
- Les dépendances de développement acceptent `phil/benefit-deliverables` 0.4, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.2 et 0.3.

### Corrigé

- Le nom d'une offre de plus de 255 caractères et une catégorie de taxe de plus de 64 sont refusés : ils atteignaient la
  colonne, que la base refusait par une erreur, ou que MySQL coupait sans rien dire hors de son mode strict.
- Le nom d'un abonné est compté en caractères, comme la colonne le compte : 200 lettres accentuées étaient refusées. Le
  bundle exige maintenant `ext-mbstring`.

## 0.6.0-alpha - 2026-12-29

### Sécurité

- **Migration.** Une commande laissée sans paiement ne garde plus l'accès ouvert sans fin : un abonné qui quittait la
  page de paiement d'un renouvellement, ou d'un changement de palier demandé la veille, restait actif sans jamais payer.
  `sweep()` compte maintenant un renouvellement impayé depuis `unpaid_after_days` (7 par défaut) comme un paiement
  échoué — l'abonnement passe en souffrance, ce que dit `SubscriptionPaymentFailed` —, abandonne un changement de palier
  impayé depuis aussi longtemps, et met fin à un abonnement en souffrance depuis `end_past_due_after_days` (30 par
  défaut). La colonne `unpaid_since` s'ajoute ; les abonnements qui attendaient déjà commencent leur délai au premier
  balayage, et ceux en souffrance depuis plus de `end_past_due_after_days` s'y terminent. Un abonnement, même en
  attente, dont le paiement tient de l'argent, ou dont le prélèvement sans l'acheteur n'a pas encore de résultat, n'est
  jamais terminé. Voir [Une commande laissée sans paiement](doc/fr/subscriptions.md#une-commande-laissée-sans-paiement).
- **Migration.** Sur MySQL et MariaDB, `ann` n'a plus l'abonnement de `Ann`, ni sa place, et effacer les adresses de
  livraison de l'une n'efface plus celles de l'autre : `BinaryKeysListener` donne aux identifiants des personnes la
  collation `utf8mb4_bin`, et les dépôts distinguent deux abonnés qui ne diffèrent que par une espace finale. Voir
  [Mise à niveau vers la 0.6](doc/fr/installation.md#mise-à-niveau-vers-la-06).
- **Migration.** Sur MySQL et MariaDB, l'adresse de livraison de la commande `A-1` n'est plus trouvée pour `a-1` :
  `order_number` et `awaited_order` prennent la même collation, dans la même migration.
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

### Modifié

- `SubscriptionRepository` gagne `unpaidSince()`, qu'un dépôt propre à l'application doit réaliser.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- Les dépendances de développement acceptent `phil/benefit-deliverables` 0.3, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.2.

### Corrigé

- Les tables peuvent être créées sur MySQL, qui refusait la valeur par défaut de la colonne JSON `dunning` (erreur
  1101) : `OfferJsonDefaultListener` l'y laisse de côté. MariaDB, PostgreSQL et SQLite la gardent.

## 0.5.0-alpha - 2026-12-26

### Ajouté

- `Infrastructure\BenefitDeliverables\SubscriberAddresses` : avec `phil/benefit-deliverables` installé, les exports
  d'envoi des avantages lisent l'adresse où expédie l'abonnement de chaque membre, par son port
  `DeliveryAddressProvider`. De plusieurs abonnements avec une adresse, le plus récent qui donne accès répond, ou le plus
  récent quand aucun ne donne accès. Le service `DeliveryAddressProvider` de l'application le remplace.

### Modifié

- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Un cadeau de plusieurs périodes ne passe plus à un palier supérieur pour le prix d'une seule :
  `Subscriptions::changeNow()` facturait et créditait une seule période, alors que le nouveau palier durait pour toutes
  celles qui étaient payées. Avant le début de la dernière période payée, elle lève maintenant `SubscriptionRefused`, vers
  n'importe quel palier ; vers un palier d'une autre périodicité, les autres périodes payées étaient perdues. Une
  application qui offre le changement à qui a reçu un cadeau attrape l'exception et offre `changeTo()`, qui attend le
  renouvellement.

## 0.4.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.

## 0.3.4-alpha - 2026-12-16

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.3-alpha - 2026-12-15

### Ajouté

- Les événements de la vie d'un abonnement, répartis par leur classe quand `Subscriptions`, `Gifts` et
  `PriceIncreases` reçoivent un répartiteur d'événements — le bundle leur donne `event_dispatcher` quand il y en a un :
  `SubscriptionStarted`, avec l'état où il commence ; `SubscriptionRenewed`, pour chaque période ajoutée, payée ou
  gratuite, la première aussi ; `SubscriptionPaymentFailed`, avec les échecs depuis le dernier paiement ;
  `SubscriptionEnded`, avec son `SubscriptionEnding` — annulé, paiement échoué, abandonné. Chacun est un
  `SubscriptionEvent`, le `DomainEvent` de ddd-bundle, qui ne porte que des identifiants.
  `symfony/event-dispatcher-contracts` est exigé.

### Modifié

- Accepte `phil/ddd-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Accepte `phil/money` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.7-alpha, publiée en même temps que cette version, qui exige la version de sécurité de
  `phil/safe-http` ; les versions antérieures ne sont plus acceptées.

## 0.3.2-alpha - 2026-12-11

### Ajouté

- Les hausses de prix annoncées d'avance, `PriceIncreases` : `announce()` change le prix d'une offre tout de suite pour
  les nouveaux abonnés, tandis que chaque abonnement qui se renouvelle à elle garde le prix qu'il paie jusqu'à ce que
  son abonné soit avisé et que la hausse s'applique à lui ; `spareCurrentSubscribers()` le lui laisse pour de bon.
  `awaitingNotice()` liste à qui un avis est dû, `noticeFor()` prépare son `PriceNotice` — les deux prix, le moment où
  le nouveau s'applique, jusqu'à quand le refuser —, `noticeSent()` le note, et `refuse()` annule l'abonnement à la fin
  de sa période payée. Le nouveau prix s'applique une fois le moment annoncé venu et
  `price_increases.minimum_notice_days` écoulés depuis l'avis ; jamais avisé, un abonné ne le paie jamais. Les valeurs
  par défaut suivent l'article 11.2 de la Loi sur la protection du consommateur du Québec : un avis de 30 à 90 jours
  d'avance, 30 jours après la hausse pour la refuser.
- `Subscription::renewalPrice()`, le prix que coûte un renouvellement à une offre : le prix gardé à travers une hausse
  de cette offre, ou celui de l'offre quand il est plus bas. La ligne `subscription:<id>` est vendue à ce prix.
- Le port `Application\Contract\PriceIncreaseRepository` et son adaptateur Doctrine `DoctrinePriceIncreaseRepository`.
- La configuration `price_increases` : `minimum_notice_days`, `maximum_notice_days`, `refusal_days`.
- Les colonnes `kept_price`, `kept_price_offer`, `price_increase_at`, `price_notice_owed`, `price_notice_at` et
  `price_rises_at` de `phil_commerce_subscription`, qui acceptent `NULL` ou ont une valeur par défaut : une migration
  les ajoute à une table existante sans toucher à ses lignes.

## 0.3.1-alpha - 2026-12-08

### Sécurité

- Exige `phil/address` 0.1.1-alpha, dont `DataImporter` n'efface plus les fichiers vers lesquels pointe un lien
  symbolique ; les versions antérieures ne sont plus acceptées.
- Exige `phil/commerce-bundle` 0.5.5-alpha, dont le webhook de paiement refuse un corps annoncé trop long avant de le
  lire, et dont les messages ne copient plus l'adresse d'un client ; les versions antérieures ne sont plus acceptées.

### Corrigé

- Les moments des abonnements, des places, des cadeaux et des adresses de livraison, et les moments que compare la
  purge, sont stockés en UTC (`datetime_utc_immutable`) et relus comme le même instant : avec `datetime_immutable`,
  l'heure murale était gardée et relue dans le fuseau horaire par défaut de PHP, si bien qu'un moment pris en UTC
  revenait décalé de plusieurs heures partout où ce fuseau n'est pas UTC. La colonne reste un `DATETIME` ; les lignes
  écrites auparavant, par une application dont le fuseau n'est pas UTC, contiennent son heure locale et sont
  maintenant lues comme de l'UTC.

## 0.3.0-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- L'horaire `phil_commerce_subscription_addresses` garde son état par défaut : le bundle ajoute en tête
  `stateful: true` et `process_only_last_missed_run: true` à `scheduler.schedules.phil_commerce_subscription_addresses`
  de Symfony 8.2, pour qu'un *worker* qui redémarre reprenne là où le précédent s'est arrêté, envoie une seule fois une
  exécution manquée, et s'exécute sous le verrou `scheduler_phil_commerce_subscription_addresses` de `lock.factory`
  quand ce service existe. Le `scheduler.schedules.phil_commerce_subscription_addresses` propre à l'application passe
  par-dessus ces options ; la doc dit comment partager le bassin et le verrou entre les hôtes.
  `delivery_addresses.lock_factory` nomme le verrou de la commande seule.
- `FeatureAccess`, `PurgeDeliveryAddressesHandler` et `phil:commerce-subscription:purge-addresses` sans horloge lisent
  l'horloge globale de `symfony/clock`, `Clock::get()`, que `ClockSensitiveTrait::mockTime()` fige dans un test. Exige
  `symfony/clock` 8.2.

### Retiré

- Le verrou que `DeliveryAddressSchedule` prenait de `delivery_addresses.lock_factory`, et son deuxième argument :
  l'horaire prend son verrou de `scheduler.schedules.phil_commerce_subscription_addresses`.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.4-alpha, qui borne le corps d'un webhook de paiement qu'il lit avant que la
  passerelle le vérifie, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.2.0-alpha - 2026-11-24

### Ajouté

- Les adresses de livraison : `DeliveryAddress`, une adresse `phil/address` avec son mode de livraison et un numéro de
  téléphone en E.164 gardé seulement quand le transporteur du mode en demande un ; `Subscription::shipTo()`,
  `deliveryAddress()`, `forgetDeliveryAddress()`, `shipped()` et `lastShippedAt()`, colonnes nullables
  `delivery_address` et `last_shipped_at` ; `OrderAddress`, la copie figée dans chaque commande, table
  `phil_commerce_subscription_order_address` ; `DeliveryAddresses` (`change()`, `remove()`, `of()`, `ofOrder()`,
  `freeze()`, `shipped()`, `copiesOf()`, `erase()`, `purge()`), que `Subscriptions` reçoit pour figer l'adresse de
  chaque commande qu'il passe ; `SubscriptionRefused::phoneRequired()`. Voir
  [Adresses de livraison](doc/fr/delivery-addresses.md).
- Les ports `PhoneRequirement`, auquel répond `ConfiguredPhoneRequirement`, et `DeliveryAddressRepository`, avec son
  adaptateur Doctrine ; ses `erase()` et `purge()` sont idempotents.
- L'effacement des adresses 90 jours après la dernière expédition : la clé `delivery_addresses` (`retention_days`,
  `phone_required_methods`, `purge_batch`, `schedule`, `lock_factory`) ; la commande
  `phil:commerce-subscription:purge-addresses` ; l'horaire `phil_commerce_subscription_addresses`, qui envoie
  `PurgeDeliveryAddresses` à `PurgeDeliveryAddressesHandler` ; tous deux sous le service `lock.factory` quand il
  existe.
- `DeliveryAddressPrivacy`, les adresses de livraison dans les demandes d'accès et d'effacement de
  `phil/privacy-bundle`.

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8) et de chaque dépendance de développement
  (`doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

### Corrigé

- Il exige `phil/commerce-bundle` 0.4, la version publiée le 2026-11-20, à côté de laquelle son exigence de 0.2 ou 0.3
  l'empêchait de s'installer.

### Modifié

- Il exige `phil/commerce-bundle` 0.5, la version mineure publiée le soir même.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Offer`, `BillingPeriod` et `BillingUnit` : les paliers d'une famille, des périodes comptées depuis un point
  d'ancrage ; `Offer::$seats`, les places que compte l'abonnement d'une organisation, ou `null` pour chaque membre.
- Les étapes de relance par offre : `DunningStage` (`full()`, `reduced()`, `cut()`), `DunningAccess`,
  `Offer::changeDunning()`, `dunningStages()` et `featuresPastDue()`, colonne `dunning` ; chaque fonctionnalité tant
  que durent les nouvelles tentatives sans étapes ; `Subscription::pastDueSince()` et `daysPastDue()`, colonne
  `past_due_since`.
- `Subscription` et `SubscriptionState` : les essais, le renouvellement par une commande du cœur, la relance,
  l'annulation à la fin de la période payée, les changements de palier au renouvellement ; `SubscriptionRefused`.
  `Subscription::awaitsAnOrder()` et `abandon()`. Un essai dont l'abonné passe à un palier gratuit devient actif à sa
  fin. Un abonnement annulé pendant que le paiement de son renouvellement est en cours attend ce paiement : payé, la
  période est accordée et l'abonnement prend fin à son terme ; échoué, il prend fin tout de suite. Un changement de
  palier refuse un palier dont le prix est dans une autre devise.
- Les changements de palier immédiats avec calcul au prorata : `Subscriptions::changeNow()`,
  `Subscription::startImmediateChange()`, `awaitChangePayment()`, `abandonChange()`, `switchDuringTrial()`,
  `pendingChange()`, `periodStart()`, `periodAmount()`, `carriedCredit()` et `currency()` ; `ImmediateChange`, la part
  du temps restant par `Money::allocate()` en secondes ; `ProrationOrderProcessor`, l'`OrderProcessor` du cœur, dont
  les ajustements `Proration` `proration:time`, `proration:credit` et `proration:carried` sont taxés par le cœur avec la
  ligne ; `OrderedLine` ; le crédit qu'un changement n'utilise pas reporté aux commandes suivantes ; un essai qui change
  de palier sans commande ; le jour du renouvellement renouvelant au nouveau palier ; un palier inférieur au prochain
  renouvellement à moins de `immediate_downgrades` ; le paiement échoué d'un changement l'abandonnant, jamais en
  souffrance ; `SubscriptionRefused::otherCurrency()` et `periodOver()`.
- Les cadeaux : `Gift`, `GiftState`, `GiftRenewal`, `GiftRefused`, `Gifts` (`buy()`, `order()`, `paid()` qui rend un
  code montré une fois, `paymentFailed()`, `reissueCode()`, `cancel()`, `redeem()`), le type de référence `gift`,
  `OfferSellables::GIFT_TYPE` ; des codes de 80 bits aléatoires dans la base 32 de Crockford, stockés comme leur
  SHA-256 et refusés de la même façon quelle que soit la raison ; `Subscription::fromGift()` et `payer()`, renouvelé
  aux frais de l'acheteur ou terminé à son échéance ; `StableIdentifier`, qui refuse une adresse courriel pour un
  acheteur, un bénéficiaire ou un membre.
- Les organisations : le port `Application\Contract\OrganizationMembership`, que `FeatureAccess` lit pour ouvrir les
  abonnements d'une organisation à ses membres ; `Seat`, `Seats` (`assign()`, `release()`, `holders()`), les places
  les plus anciennes gardant leurs fonctionnalités quand un palier en compte moins ;
  `SubscriptionRefused::withoutSeats()` et `seatsTaken()`.
- `OfferSellables`, le `SellableResolver` du cœur pour le type `offer`, et le type de référence `subscription`,
  `OfferSellables::SUBSCRIPTION_TYPE` ; une offre retirée n'est pas vendue à un panier, et ses abonnements continuent
  de se renouveler.
- `Subscriptions` : `order()` passe une ligne `subscription:<id>` ; `sweep()` reçoit un appelable `refused` et une
  `limit`, continue au-delà d'un abonnement qu'il ne peut traiter, et termine un abonnement dont la première période n'a
  jamais été payée après `abandon_pending_after_days`.
- `FeatureAccess`, qui donne à un abonnement en souffrance ce que gardent les étapes de relance de son offre, sur une
  horloge PSR-20, et lit les fonctionnalités d'un abonné une fois, avec celles de ses organisations, jusqu'à ce que
  `Subscriptions`, `Gifts` ou `Seats` change l'un de leurs abonnements ou l'une de leurs places, ou que le service
  soit réinitialisé ; `forget()`, qui oublie avec elle les membres d'une organisation, et `reset()`, et l'étiquette
  `kernel.reset` sur le service.
- `OfferRepository`, avec `findByCodes()`, par lequel `FeatureAccess` lit les offres des abonnements d'un abonné, en
  une requête ; `SubscriptionRepository`, avec `forSubscribers()`, `pendingWithoutOrder()`, `pendingCreatedBefore()`
  et `periodOverBy()`, qui ne lit aucun abonnement en attente, chacun avec une `limit` ; `GiftRepository`, avec
  `findByCodeHash()` ; `SeatRepository`, avec `holdsSeat()`, qui compte les places assignées avant celle du membre ;
  leurs adaptateurs Doctrine.
- `PhilCommerceSubscriptionBundle`, alias d'extension `phil_commerce_subscription`, qui refuse de se charger sans
  `PhilCommerceBundle` ; les clés `payment_attempts`, `abandon_pending_after_days` (7 par défaut),
  `immediate_downgrades` (`false` par défaut) et `gift_redeem_within_days` (365 par défaut).
- La recette Flex dans `recipe/0.1` : le bundle enregistré, ses valeurs par défaut ne demandant aucun fichier de
  configuration.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; son miroir français dans `README.fr.md`
  et `doc/fr/`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
