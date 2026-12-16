<!-- phil-dev source-sha256=73ff4ff8c5610e4153b3a9f31a37b809d6cbe210ffeb32c34acf2637f1e95625 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/inventory-alerts` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.4-alpha - 2026-12-16

### Sécurité

- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.3-alpha - 2026-12-11

### Ajouté

- Des alertes seulement au sujet d'une UGS en vente : avec le nouveau port `Contract\SellableSkus` comme quatrième
  argument, `SubscriberAlerts` ne prévient personne d'une UGS que le catalogue n'offre pas — cachée, retirée ou qu'on ne
  peut pas commander —, et ses abonnements restent actifs jusqu'à ce que l'application rappelle une fois l'UGS offerte.
  Sans lui, toute UGS est tenue pour en vente, comme avant.
- La locale d'un abonnement, la langue dans laquelle son alerte est écrite : `Subscription::$locale`, une étiquette de
  langue d'au plus 35 caractères comme `fr` ou `fr-CA`, remise à `Subscriptions::subscribeBackInStock()` et à
  `subscribePriceDrop()`. S'abonner de nouveau prend la locale de la nouvelle demande quand elle en donne une, et garde
  la place.

### Modifié

- Un `SubscriptionStore` garde la locale de chaque abonnement, une colonne nullable d'au plus 35 caractères ; un
  abonnement pris avant n'en a pas, et son alerte est écrite dans la langue par défaut de la boutique.

## 0.1.2-alpha - 2026-12-08

### Modifié

- `Subscription::newId()` donne un UUID v7 de `symfony/uid`, désormais requis, sous la forme RFC 9562 en minuscules
  (36 caractères, ordonnés par moment d'abonnement) au lieu de 32 caractères hexadécimaux aléatoires ; un
  `SubscriptionStore` garde 36 caractères. Un abonnement fait avant garde ses 32 caractères, toujours acceptés, tout
  comme les liens de désabonnement déjà envoyés ; `Subscription::ID` donne le motif des deux.

## 0.1.1-alpha - 2026-11-25

### Modifié

- Le paramètre de `UnsubscribeTokens::__construct()` s'appelle `$signingKey`, une clé qui lui est propre et jamais le
  secret de l'application : un appel qui le nomme `secret:` le nomme `signingKey:`.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `StockLevel` et `StockMovement` : les unités en main, réservées et en commande d'une UGS à un emplacement, les unités
  disponibles et la position de stock ; un changement du stock par son identifiant.
- `DemandHistory` et `ServiceLevel` : la moyenne, l'écart type d'échantillon et le maximum de 1 à 3 660 périodes de
  demande ; un niveau de service de 50 % à 99,99 % et son quantile normal, à environ 1e-9 près.
- `SafetyStock`, `ReorderPoint` et `EconomicOrderQuantity` : le stock de sécurité par la méthode simple (pire cas moins
  cas moyen) ou la méthode statistique (z × √(délai × σ(demande)² + demande² × σ(délai)²)), le point de commande, et la
  quantité économique de commande à partir de coûts que fournit l'application, tous en unités entières arrondies vers
  le haut, une taille d'emballage respectée.
- `ReplenishmentRule`, `ReplenishmentPlanner`, `PurchaseProposal`, `ProposalLine` et `ProposalState` : des règles
  min/max et à quantité fixe sur la position de stock ; une proposition de bon de commande par fournisseur, les lignes
  triées par emplacement puis par UGS, au plus 100 000 règles par appel ; des lignes modifiées, puis approuvées ou
  rejetées par une personne, jamais commandées par la bibliothèque.
- `LowStockMonitor`, `LowStockDigest`, `LowStockAlert` et `LowStockSituation` : des alertes de stock bas et de rupture
  au seuil de chaque emplacement, groupées par emplacement, liées au mouvement qui les a déclenchées, redites seulement
  quand la situation change, mémorisées une fois leur résumé envoyé ; au plus 10 000 mouvements par appel.
- `Subscriptions`, `Subscription`, `SubscriptionKind`, `Price` et `UnsubscribeTokens` : des abonnements explicites au
  retour en stock et à la baisse de prix, un seul actif par adresse, UGS et sorte ; le désabonnement en un clic par un
  jeton signé avec un hachage SHA-256 à clé, qui supprime l'abonnement ; les abonnements notifiés purgés.
- `SubscriberAlerts`, `Wave` et `WavePolicy` : des alertes envoyées par vagues dans l'ordre d'abonnement, dimensionnées
  selon les unités revenues en stock entre un minimum et un maximum, ou aux abonnés dont le seuil de prix est atteint ;
  chaque abonnement terminé une fois sa vague envoyée ; aucune quantité laissée dans une alerte.
- Les ports `StockLevelSource`, `LowStockThresholds`, `LowStockStateStore`, `StaffNotifier`, `SubscriptionStore` et
  `SubscriberNotifier`, et les exceptions `InventoryAlertsException`, `InvalidInput` et `ProposalAlreadyDecided`.
- Le banc d'essai des propositions d'achat et de la vérification du stock bas sur 10 000 UGS et emplacements, et les
  tests de propriétés du point de commande et de la quantité économique de commande.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
