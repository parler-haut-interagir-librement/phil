<!-- phil-dev source-sha256=7a193b82de529cddba44978fa501bca3e2e187de7de6c7ab5c1a906014bab34e -->
# Portée

Les retours pour le noyau du commerce.

| Partie | Contenu | État |
|---|---|---|
| Demandes | Les lignes et les raisons, le délai depuis le passage ou la dernière expédition, les quantités restantes, une limite de débit par client | Implémenté et testé ([returns.md](returns.md)) |
| Étapes | L'autorisation, les questions au client, le refus, l'annulation, l'expiration, la réception avec l'état de chaque ligne | Implémenté et testé |
| Valeur | La part de chaque unité dans sa ligne, les ensembles retournés en entier, les promotions spéciales défaites, les frais de remise en stock, les unités manquantes | Implémenté et testé |
| Remboursements de livraison | Les frais de livraison et leurs taxes rendus une fois par commande, comme le dit `delivery_refund` | Implémenté et testé |
| Remise en stock | Le port `Restocking`, appelé pour les unités revendables | Implémenté et testé |
| Règlement | Le remboursement aux paiements, le crédit en magasin, l'échange | Implémenté et testé |
| Notes de crédit partielles | Une note de crédit pour exactement ce qu'un retour rend, numérotée dans la série du noyau | Implémenté et testé ([credit-notes-and-slips.md](credit-notes-and-slips.md)) |
| Bordereaux de retour | Un bordereau numéroté dans sa propre série, produit en PDF | Implémenté et testé ([credit-notes-and-slips.md](credit-notes-and-slips.md)) |
| Étiquettes de retour | L'étiquette d'un transporteur par le port `ReturnLabels` | Implémenté et testé |
| Retours sans compte | Le numéro de commande et le courriel ouvrent un lien signé ; un mauvais courriel refusé comme une commande inconnue | Implémenté et testé ([returns.md](returns.md)) |
| Les raisons de la boutique | Une liste tenue par la boutique, chacune sous une des raisons du module, exigée du personnel, imprimée sur le bordereau | Implémenté et testé ([returns.md](returns.md#les-raisons-de-la-boutique)) |
| Retours sans reçu | Refusés par défaut ; le plus bas prix récent, des bornes par client et par période, crédit ou échange sauf si les remboursements sont permis | Implémenté et testé ([returns.md](returns.md#retours-sans-reçu)) |
| Événements | Chaque étape, chaque règlement, chaque note de crédit | Implémenté et testé |
| Étiquettes des transporteurs du module de logistique | Un adaptateur de `ReturnLabels` sur les transporteurs de `phil/commerce-logistics-bundle`, qui a besoin de l'adresse du client comme origine d'un colis | Pas commencé : l'adaptateur d'une application sert le port en attendant |

## Les ports du noyau qu'il implémente

- `PaymentGateway` : `ReturnsGateway`, pour la méthode `exchange`.
- `DocumentTypes` : `ReturnDocumentTypes`, la série `return_slip`.
- `DocumentNumbering` et `DocumentRegister` sont lus pour les numéros des notes de crédit et des bordereaux.

## Ses propres ports

- `Restocking` : remet des unités sur la tablette ; `LogisticsRestocking` sur `phil/commerce-logistics-bundle`, quand
  `logistics_restocking` est activé.
- `StoreCreditGranter` : accorde un crédit en magasin ; `StoredValueStoreCredit` sur `phil/commerce-stored-value-bundle`.
- `SetParts` : les parties d'un ensemble ; `CatalogSetParts` sur `phil/commerce-catalog-bundle`.
- `SpecialDiscounts` : quels rabais sont des promotions spéciales ; `PromotionSpecials` sur
  `phil/commerce-promotions-bundle`.
- `ShipmentDates` : la dernière expédition d'une commande ; `LogisticsShipmentDates` sur
  `phil/commerce-logistics-bundle`.
- `ReturnLabels` : l'étiquette d'un transporteur ; l'adaptateur de l'application.
- `GuestContacts` : le courriel qu'une cliente sans compte a donné pour une commande ; le paiement de l'application.
- `RecentPrices` : le plus bas prix auquel un article s'est vendu ; l'historique des ventes de l'application.
- `ReturnSlipRenderer` : un bordereau en PDF ; `PagedMediaReturnSlips` sur `phil/paged-media`.
