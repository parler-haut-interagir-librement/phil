<!-- phil-dev source-sha256=9ef58565f06e1f2f84d5a51b3233e33e533c472b6026cad67c2eea13a96c8077 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-returns-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.7.0-alpha.

**À la mise à niveau :** si l'application avait enregistré son propre exportateur ou effaceur sous le nom de module
`commerce.returns`, retirez-le : phil/privacy-bundle refuse deux modules du même nom.

### Sécurité

- Avec `phil/privacy-bundle` 0.6.4 ou plus récent, les retours d'un client font partie de ses demandes d'accès et
  d'effacement ; ils manquaient aux deux, et un effacement déclaré fait laissait leurs notes, le suivi de leurs
  étiquettes et l'identifiant du client dans les retours sans reçu, leurs verrous et leurs notes de crédit. Voir
  [Données personnelles](doc/fr/returns.md#données-personnelles).

### Ajouté

- Le port `CustomerReturns`, qui lit et efface tous les retours d'un client.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

### Corrigé

- Un retour demandé après l'annulation d'un autre prend les unités que celui-ci a laissées, avec leurs cents, dans sa
  valeur et dans les taxes de sa note de crédit : il recevait les cents d'unités qu'un autre retour gardait encore, et les
  retours d'une ligne entière pouvaient donner quelques cents de plus ou de moins que la ligne. Les retours déjà demandés
  gardent leur valeur.

## 0.6.0-alpha - 2026-12-29

### Sécurité

- **Migration.** Sur MySQL et MariaDB, les retours, les notes de crédit et le verrou de la commande `A-1` ne sont plus
  trouvés pour `a-1`, dont les retours étaient refusés ou réduits par ceux de l'autre : `BinaryKeysListener` donne à
  `order_number` la collation `utf8mb4_bin` dans les trois tables. Voir les [notes de mise à niveau](UPGRADE.fr.md).
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-stored-value-bundle` avant la 0.4 : sur MySQL et MariaDB, `ann` dépensait le crédit en magasin
  de `Ann`. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-logistics-bundle` avant la 0.7 : sur MySQL et MariaDB, les réservations et les envois de la
  commande `A-1` étaient pris pour ceux de `a-1`. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-promotions-bundle` avant la 0.4 : sur MySQL et MariaDB, les utilisations d'une promotion par
  `Ann` comptaient contre `ann`. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-catalog-bundle` avant la 0.4 : sur MySQL et MariaDB, l'exemplaire communautaire de `Ann` était
  pris pour celui de `ann`. Exécutez sa migration sur MySQL et MariaDB.
- Le bordereau d'un retour sans reçu n'imprime plus l'identifiant du client comme numéro de commande : il n'imprime
  aucune commande. **Rupture** : `ReturnSlip::$orderNumber` vaut `null` pour un tel retour ; un `ReturnSlipRenderer` à
  vous omet alors la commande.
- Le crédit en magasin d'un retour sans reçu ne garde plus l'identifiant du client comme numéro de commande.

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- La documentation dit comment s'arrondissent les frais de remise en stock, et comment rendre ce qu'un échange sans reçu
  ne prend pas.

### Corrigé

- Un retour et sa note de crédit s'enregistrent sur MySQL et MariaDB : la colonne `lines`, un mot réservé là-bas, est
  mise entre guillemets, et ne casse plus chaque `INSERT` et chaque `UPDATE`.
- Une commande payée en entier par un échange est annoncée par `OrderPurchased`, une fois : elle ne l'était jamais, si
  bien que ses cours, téléchargements et places n'étaient pas accordés. Une commande déjà payée ainsi n'est pas annoncée
  après coup : accordez à la main ce qu'elle a acheté, comme le disent les
  [notes de mise à niveau](UPGRADE.fr.md#commandes-quun-échange-a-payées-en-entier).
- `Returns::label()` rend l'étiquette que le retour a déjà, au lieu d'en acheter une autre et de perdre le numéro de
  suivi de la première. `replace: true` en demande une nouvelle.
- Une longue raison passe à la ligne dans sa colonne sur le bordereau de retour, au lieu de sortir de la page, comme le
  faisait « Non conforme à la description ».

## 0.5.0-alpha - 2026-12-26

Elle ajoute deux colonnes : les [notes de mise à niveau](UPGRADE.fr.md) donnent la migration.

### Ajouté

- `deliveryTaxes()` sur `ReturnRequest` et `ReturnCreditNote` : les taxes des frais de livraison rendus, à part.
  `ReturnRequest::request()` les reçoit en dernier, zéro par défaut.

### Modifié

- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Un retour qui rend la livraison rend aussi ses taxes : seuls les frais l'étaient, et il manquait ces taxes à la note de
  crédit, au remboursement et au crédit en magasin — 1,50 sur une livraison de 10,00 taxée à 15 %. Les taxes sont
  rendues telles que facturées ; quand une promotion a réduit la livraison, elles portaient déjà sur les frais réduits.

### Sécurité

- Refuse `phil/commerce-stored-value-bundle` avant la 0.3.1-alpha quand il est installé : il émettait les cartes-cadeaux
  d'une commande dont l'argent n'était pas encaissé.

## 0.4.0-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/commerce-catalog-bundle` 0.3 et `phil/commerce-stored-value-bundle`
  0.3, les versions mineures publiées le 2026-12-18, et aucune plus ancienne.
- `GuestReturnLinks::sign()` prend le courriel après le numéro de commande, et `verify()` le `GuestContacts` avant le
  moment : une application qui les appelle elle-même passe les deux. Les liens envoyés avant la mise à jour n'ouvrent
  plus rien ; leurs destinataires en demandent un nouveau.

### Corrigé

- Un lien de retour sans compte dure `guest_returns.link_minutes` aussi le jour d'un changement d'heure, au lieu d'une
  heure de plus ou de moins.

### Sécurité

- Le lien d'un retour sans compte (VA08) est signé pour le courriel pour lequel il a été demandé, par un condensé à clé,
  et non plus pour le seul numéro de commande : dès que le courriel de la commande est corrigé ou effacé, les liens
  envoyés avant sont refusés.

## 0.3.0-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/commerce-promotions-bundle` 0.2 et `phil/paged-media` 0.2, les
  versions mineures publiées le 2026-12-16, et aucune plus ancienne.
- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/commerce-logistics-bundle` 0.6, la version mineure qui sort avec lui,
  et aucune plus ancienne.
- Les dépendances de développement prennent `phil/commerce-promotions-bundle` 0.3, la version mineure qui sort avec lui,
  et aucune plus ancienne.

## 0.2.2-alpha - 2026-12-16

### Modifié

- Exige `phil/ddd-bundle` 0.4 et `phil/money` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus
  ancienne.
- Les dépendances de développement prennent `phil/commerce-catalog-bundle` 0.2, la version mineure publiée le
  2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/commerce-logistics-bundle` 0.5, la version mineure publiée le
  2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.1-alpha - 2026-12-11

Rien ne change au schéma : la raison de la boutique est gardée dans le JSON des lignes d'un retour, et un retour sans
reçu sous le numéro de commande `no-receipt:` suivi du client.

### Ajouté

- Les raisons de retour propres à la boutique : `shop_reasons.reasons` les liste par code, chacune sous une des raisons
  du module, qui dit si la boutique est fautive ; `ShopReasons` les liste, et une ligne en nomme une par `shop_reason`,
  gardée dans `ReturnLine::$shopReason` et imprimée sur le bordereau d'après la traduction de
  `phil_commerce_returns.shop_reason.<code>`. Avec `shop_reasons.required_from_staff`, activé par défaut, un retour
  demandé avec `byStaff: true` en nomme une pour chaque ligne ; une intégration ou un client peut encore donner la
  raison du module seule.
- Les retours sans reçu (LS-11), refusés par défaut : `receiptless.mode` les accepte en `credit_or_exchange` ou en
  `refund`. `Returns::requestWithoutReceipt()` estime chaque unité au plus bas prix auquel elle s'est vendue pendant
  `receiptless.price_days`, d'après le nouveau `RecentPrices` de l'application, et tient chaque client à
  `receiptless.max_returns` — un par défaut — et à `receiptless.max_value` sur `receiptless.period_days` ; les retours
  sans reçu du client sont verrouillés avant d'être comptés. Un tel retour est refusé en remboursement sauf en mode
  `refund`, et alors payé par la caisse comme le manque du règlement.
- `ReturnRequest::isReceiptless()` et `ReturnRequest::RECEIPTLESS` ; `ReceiptlessPolicy`, `ReceiptlessMode`,
  `ShopReason` ; `ReturnRefused::unknownShopReason()`, `shopReasonMissing()`, `shopReasonMismatch()`,
  `reasonMissing()`, `receiptlessRefused()`, `noRecentPrice()`, `receiptlessLimit()` et `receiptlessRefund()`.

### Modifié

- `Returns::request()` et `GuestReturns::request()` prennent la `reason` d'une ligne ou sa `shop_reason`, et
  `Returns::request()` un dernier argument, `byStaff`. `Returns` prend trois derniers arguments facultatifs : `reasons`,
  `receiptless` et `prices`.
- Une commande dont le numéro commence par `no-receipt:` ne reçoit aucun retour : elle lirait et verrouillerait les
  retours sans reçu d'un client.

## 0.2.0-alpha - 2026-12-08

Un changement de contrat et de schéma en alpha, donc une version mineure : `ReturnRepository` gagne `lockOrder()`, et le
module une table, `phil_commerce_return_order_lock`. La migration sur MySQL, qu'écrit `doctrine:migrations:diff` :

```sql
CREATE TABLE phil_commerce_return_order_lock (requests INT NOT NULL, version INT DEFAULT 1 NOT NULL, order_number VARCHAR(64) NOT NULL, PRIMARY KEY (order_number));
```

### Ajouté

- `Domain\Model\ReturnOrderLock`, le verrou des retours d'une commande : une ligne par commande dans
  `phil_commerce_return_order_lock`, sous une version ; `DoctrineReturnRepository::lockOrder()` l'insère à la première
  demande de la commande et la modifie à chacune des suivantes.

- Les retours sans compte (VA08) : `GuestReturns`, activé par `guest_returns`, ouvre les retours d'une commande d'invité
  avec son numéro et l'adresse courriel donnée au paiement, que l'application fait connaître par le nouveau contrat
  `GuestContacts`. `open()` donne le jeton d'un lien signé que l'application envoie à cette adresse ; `order()`,
  `returns()` et `request()` lisent ensuite la commande, listent ses retours et en demandent un. `GuestReturnLinks`
  signe les jetons d'un HMAC-SHA256 sous une clé dérivée de `guest_returns.secret` ; `guest_returns.link_minutes` les
  borne, à une journée par défaut, et `guest_returns.rate_limiter` les liens demandés pour chaque commande.
- `ReturnRefused::guestNotFound()` et `ReturnRefused::guestLinkInvalid()`.
- `ext-sodium` est exigée, pour le base64url des liens.

### Modifié

- `ReturnRepository` déclare `lockOrder(string $orderNumber)`, que `Returns::request()` appelle avant de lire les
  retours de la commande. Un dépôt propre à l'application l'implémente : un verrou, ou une version comparée et
  échangée, dans la même transaction que le retour qu'il ajoute.

### Sécurité

- Une commande inconnue, une commande achetée avec un compte, une commande sans adresse au dossier et une adresse qui ne
  correspond pas reçoivent le même refus d'un retour d'invité, après le même travail — les adresses comparées comme
  empreintes SHA-256 en temps constant —, pour que le refus ne dise rien de ce dont il s'agissait.
- Deux demandes d'une même commande faites en même temps ne retiennent plus les mêmes unités : chacune lisait les
  retours qui retenaient déjà des unités, trouvait les mêmes et écrivait le sien, si bien que plus d'unités que n'en
  comptait la commande étaient retournées et remboursées. Le *flush* de la seconde demande est maintenant refusé —
  l'`OptimisticLockException` de Doctrine, ou `UniqueConstraintViolationException` quand les deux étaient les premières
  de la commande —, et, réessayée, elle compte le retour de la première.
- Exige `phil/commerce-bundle` 0.5.5-alpha, dont le webhook de paiement refuse un corps annoncé trop long avant de le
  lire, et dont les messages ne copient plus l'adresse d'un client ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.
- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.
- Les dépendances de développement acceptent `phil/commerce-stored-value-bundle` 0.2, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.4-alpha, qui borne le corps d'un webhook de paiement qu'il lit avant que la
  passerelle le vérifie, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-24

### Ajouté

- `LogisticsRestocking`, le `Restocking` de `phil/commerce-logistics-bundle` 0.2 ou plus récent, activé par la
  configuration `logistics_restocking` — désactivée par défaut — et son `location`, nul pour l'endroit d'où chaque UGS
  est partie : les unités revendables d'une ligne de produit retournent dans son stock sous la commande du retour, au
  coût auquel elles sont parties quand son calcul des coûts est actif. Le paquet entre en conflit avec le module de
  logistique sous 0.1.1.

### Corrigé

- Il exige `phil/commerce-bundle` 0.4, la version publiée le 2026-11-20, à côté de laquelle son exigence de 0.2 ou 0.3
  l'empêchait de s'installer.

### Modifié

- Il exige `phil/commerce-bundle` 0.5, la version mineure publiée le soir même.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `symfony/event-dispatcher-contracts` 3.8, `symfony/translation-contracts` 3.8) et de chaque dépendance de
  développement (`doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `ReturnRequest`, `ReturnLine` ; `ReturnState` — avec `AwaitingInformation` et `Expired` —, `ReturnReason`,
  `ItemCondition`, `Resolution`, `DeliveryRefund` ; `ReturnRefused`. Un retour garde les rabais des offres qu'il brise
  (`specialCharges()`), la livraison qu'il rend (`deliveryRefund()`), son `ReturnLabel` et son numéro de bordereau, et
  efface son texte libre à `anonymize()`.
  `ReturnLine` garde les unités de sa ligne de commande que retiennent les retours antérieurs (`returnedBefore`,
  `returned_before` dans les lignes stockées) : les retours d'une ligne en plusieurs parties totalisent ce que valait la
  ligne, à l'unité mineure près.
- `Returns`, `Settlement`, `ReturnPolicy` ; `ReturnsGateway`, la `PaymentGateway` du cœur pour le mode `exchange`.
  `ReturnValuation` : un ensemble revient entier, le rabais d'une offre disparaît quand l'un de ses produits revient —
  taxes qu'il épargnait comprises, paire par paire, jamais sous zéro —, et les frais de livraison reviennent une fois
  par commande comme le dit `delivery_refund`. `Returns::askForInformation()`, `provideInformation()`, `expire()`,
  `label()` et `anonymize()` ; le délai compté depuis la dernière expédition (`window_from`) ; une limite de débit par
  client (`rate_limiter`).
  `Returns::refund()` et `exchange()` sautent les paiements de la commande au mode `exchange`, dont le remboursement ne
  déplace aucune valeur ; leur part est dans le manque à gagner. Un remboursement qu'une passerelle échoue va dans
  `Settlement::$failures`, pour que les remboursements déjà envoyés restent consignés avec la résolution du retour.
  `Returns::request()` lit les lignes de chaque retour qui retient des unités, les lignes de la commande et ses
  ajustements une fois par demande : son coût est linéaire en lignes et en retours.
- Les ports `Restocking`, étiqueté `phil_commerce_returns.restocking` par l'autoconfiguration et qui reçoit la référence
  de la ligne de commande relue par `SellableReference::fromValue()`, empreinte d'une ligne configurée comprise, et
  `StoreCreditGranter`, avec `StoredValueStoreCredit` sur `phil/commerce-stored-value-bundle`.
- `ReturnCreditNotes` et `ReturnCreditNote` : la note de crédit d'un retour, partie de ligne comprise, numérotée dans la
  série des notes de crédit du cœur. `ReturnSlips`, `ReturnSlip` et `ReturnDocumentTypes` : le bordereau d'un retour
  autorisé, numéroté dans la série `return_slip`, dessiné par `PagedMediaReturnSlips` sur `phil/paged-media`, avec les
  traductions du domaine `phil_commerce_returns` en anglais et en français.
- Les événements `ReturnStateChanged`, `ReturnSettled` et `ReturnCreditNoteIssued`, identifiants et montants seulement.
- Les ports `SetParts`, `SpecialDiscounts`, `ShipmentDates`, `ReturnLabels` et `ReturnSlipRenderer`, avec
  `CatalogSetParts`, `PromotionSpecials` et `LogisticsShipmentDates`, enregistrés à côté de leurs modules.
- `ReturnRepository` et `DoctrineReturnRepository`, avec les retours autorisés en attente depuis un moment et les notes
  de crédit.
- `PhilCommerceReturnsBundle`, alias d'extension `phil_commerce_returns` (`window_days`, `window_from`,
  `restocking_fee`, `delivery_refund`, `expiry_days`, `rate_limiter`, `slips`), qui refuse de se charger sans
  `PhilCommerceBundle`.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, ses valeurs par défaut ne demandant aucun fichier de
  configuration.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; le guide d'installation compte
  `ext-mbstring` parmi les prérequis.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
- Les remboursements sous une clé d'idempotence, celle de `PaymentGateway::refund()` du cœur : `Returns::refund()` et
  `exchange()` remboursent chaque paiement sous l'identifiant du retour et celui du paiement, les mêmes à chaque essai,
  et `ReturnsGateway` consigne un remboursement sous sa clé, pour qu'un remboursement demandé de nouveau soit consigné
  une seule fois.
