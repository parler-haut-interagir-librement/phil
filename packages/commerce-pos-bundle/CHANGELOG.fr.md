<!-- phil-dev source-sha256=7e5fca38ab2e8fb741a5321838aad11b572f660b428426a040fc7cadbbda1dcb -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-pos-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.7.0-alpha.

### Ajouté

- `RegisterPayments::cashRefunds()` donne ce qu'ont donné les remboursements en argent comptant d'un paiement, dans toutes
  les sessions, et l'écart entre l'argent rendu et ce qu'un seul remboursement du tout aurait donné : plusieurs
  remboursements s'arrondissent chacun de leur côté. Rien n'est compensé.

### Modifié

- Accepte `phil/api-contract-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.10.
- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.
- **Rupture** pour un `CashSessionRepository` à vous : il donne tous les mouvements d'argent comptant d'un paiement, avec
  `cashMovementsFor()`.

### Corrigé

- L'approbation d'un paiement consigné, et la personne à la caisse qui met une vente en attente ou la conclut, sont
  refusées au-delà de 255 caractères, avant que rien ne soit passé ni payé : elles atteignaient la colonne, que la base
  refusait par une erreur, ou que MySQL coupait sans rien dire hors de son mode strict.
- Une note de mouvement de caisse de plus de 255 caractères est refusée, et le tiroir reste comme il était : sa fin
  était perdue sans aucun signe.

## 0.6.0-alpha - 2026-12-29

Elle ajoute trois colonnes : les [notes de mise à niveau](UPGRADE.fr.md) donnent la migration.

### Sécurité

- Avec deux processeurs de terminaux connectés, une notification signée par l'un pouvait marquer payé, échoué,
  remboursé ou à vérifier un paiement pris sur un terminal de l'autre : seule la référence du paiement était regardée.
  Le terminal du paiement doit maintenant nommer l'adaptateur qui a vérifié la notification ; toute autre est refusée
  par `400` et ne change rien. De même pour un paiement dont le terminal a disparu ou a changé d'adaptateur ; un
  terminal retiré règle encore ce qu'il a pris.
- Un paiement de la méthode des terminaux qui n'a jamais été présenté sur un terminal n'est plus réglé par une
  notification : la réponse est celle d'un paiement inconnu.
- **Migration.** Sur MySQL et MariaDB, le NIP de `Ann` ne déverrouille plus la caisse pour `ann`, qui a le sien :
  `BinaryKeysListener` donne aux identifiants des personnes la collation `utf8mb4_bin`, et le dépôt distingue deux
  caissiers qui ne diffèrent que par une espace finale. Voir [Mise à niveau vers la
  0.6](doc/fr/installation.md#mise-à-niveau-vers-la-06).
- **Migration.** Sur MySQL et MariaDB, la vente en attente, la mise de côté et les notes de ligne de la commande `A-1`
  ne sont plus trouvées pour `a-1` : `order_number` prend la même collation dans les cinq tables qui le portent, et la
  `line` d'une note aussi, dans la même migration.
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

### Ajouté

- Une caisse et une session peuvent avoir leur propre zone de taxe : `Registers::create()` et `CashSessions::open()`
  prennent un `taxZone`, et `Register::sellIn()` change celle d'une caisse. Une vente, en ligne ou hors ligne, est taxée
  dans la zone de sa session, sinon de sa caisse, sinon du canal de la caisse. Une session garde la zone où elle s'ouvre,
  et une commande celle où elle a été passée. **Générez une migration** : les tables `phil_commerce_pos_register` et
  `phil_commerce_pos_session` ont une nouvelle colonne qui accepte `NULL`, `tax_zone`.
- `phil:commerce-pos:untaxed-sales` liste, par pages, les ventes hors ligne importées sans taxe, et ne modifie rien. Elle
  dit ce qu'elle ne peut pas distinguer : des prix qui comprenaient les taxes, et des ventes réellement exemptées.
- Une vente hors ligne importée sans aucune zone de taxe laisse au journal un avertissement, qui ne nomme que la caisse.
- `ImportedSale::$shortLines` nomme les lignes d'une vente hors ligne que le stock ne couvrait plus, avec les unités
  vendues, et la réponse d'`OfflineSaleController` les nomme dans `short`. **Générez une migration** : la table
  `phil_commerce_pos_imported_sale` a une nouvelle colonne qui accepte `NULL`, `short_lines`.
- `RegisterCheckout::ringAlreadySold()` passe la commande d'un panier dont les articles sont déjà partis, quoi que dise
  le stock.
- La file d'attente hors ligne renvoie les ventes que le serveur a refusées : `OfflineQueue.retry()`, et l'action
  `retry` du contrôleur, pour un bouton. Jusqu'ici, une vente refusée restait dans le navigateur sans moyen d'en sortir.

### Modifié

- Demande `doctrine/dbal` 4.6 par son nom, qui venait jusqu'ici avec l'ORM.
- Demande `ext-filter`, que PHP active par défaut, pour les options de `phil:commerce-pos:untaxed-sales`.
- **Rupture.** `OfflineSales` reçoit un `SaleTaxZones` avant sa porte facultative et un journal facultatif après elle, et
  `RegisterCheckout` un `SaleTaxZones` avant son libellé de pourboire et un `OrderLifecycle` facultatif, en dernier. Le
  conteneur les injecte ; seule une application qui construit ces services elle-même change son appel.
- `RegisterCheckout::start()` met le panier dans la zone de taxe de la session. Un panier sans zone, qui était vendu sans
  taxe, est maintenant taxé dans la zone du canal de sa caisse.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

### Corrigé

- **Une vente hors ligne est taxée.** Importée sans zone de taxe, sa commande ne portait aucune taxe : elles
  manquaient à son total, à son reçu et aux rapports. La commande prend maintenant la zone de taxe de la caisse, pour
  des prix auxquels les taxes s'ajoutent comme pour des prix qui les comprennent, même quand son canal a fermé depuis
  la vente. **Les ventes déjà importées ne sont pas corrigées** : quand les taxes s'ajoutaient aux prix, leur
  `discrepancy` est négatif de la taxe manquante ; quand les prix les comprenaient, rien ne le montre sur la vente
  importée.
- Une vente hors ligne que le stock ne couvre plus est importée au lieu d'être refusée avec `422` : le client a payé et
  est parti avec les articles, et la vente restait dans le navigateur de la tablette.
- Les notes des lignes d'un panier viennent dans le même ordre sur chaque base de données : MySQL triait à sa façon la
  ponctuation des références.

## 0.5.0-alpha - 2026-12-26

### Modifié

- **Rupture.** Les erreurs d'`OfflineSaleController` sont des problèmes de la RFC 9457, `application/problem+json`,
  avec un `type` stable (`urn:phil:problem:offline-sale:conflict`…) et un texte fixe, au lieu de `{"error": …}` avec
  le message de l'exception, qui pouvait nommer une session ou venir de `phil/commerce-bundle` ou de `phil/money`. Les
  statuts sont les mêmes, et la file de la caisse ne lit qu'eux. La raison va au journal, comme avertissement. Le
  contrôleur prend un `LoggerInterface` facultatif, en dernier.
- Exige `phil/api-contract` 0.2, `phil/api-contract-bundle` 0.3 et `psr/log`. La classe des réponses fonctionne sans
  enregistrer le bundle.
- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.
- Exige `phil/api-contract-bundle` 0.3.10-alpha ; les versions antérieures ne sont plus acceptées.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.4.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.

### Sécurité

- Une vente hors ligne déjà importée n'est rendue qu'à sa propre session. Envoyée de nouveau avec une autre session,
  son identifiant est refusé par le `409` d'un numéro déjà pris, dans les mêmes mots que pour une commande commencée
  ailleurs : avant, le point d'entrée répondait `200` avec l'écart trouvé à son importation, qu'un caissier d'une autre
  session pouvait lire en envoyant l'identifiant d'une vente.

## 0.3.1-alpha - 2026-12-16

### Sécurité

- Le reçu thermique imprime chaque caractère de contrôle d'un texte comme une espace : un ESC ou un GS dans un nom de
  produit, un libellé ou une ligne d'en-tête atteignait l'imprimante comme une commande ESC/POS, ouvrant le
  tiroir-caisse ou coupant le rouleau. Un octet qui n'est pas de l'UTF-8 s'imprime comme un point d'interrogation.
- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.
- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.3.0-alpha - 2026-12-15

`RegisterSaleRepository` a quatre nouvelles méthodes, et la table
`phil_commerce_pos_line_note` est nouvelle.

### Ajouté

- Une note libre sur une ligne du panier — « emballer en cadeau », « pour Marie » —, imprimée sous la ligne sur le
  reçu : `LineNotes::write()` et `LineNotes::of()`, l'entité `LineNote` (table `phil_commerce_pos_line_note`, 64
  caractères sur une ligne au plus), `RegisterSaleRepository::findLineNote()`, `addLineNote()`, `removeLineNote()` et
  `lineNotesOf()`.
- Le paiement par code QR : `QrPayments::present()` commence un paiement par un moyen en ligne du noyau,
  `qr_payment_methods`, aucun par défaut, et donne sa page à montrer en code QR (`QrPayment`) ; `QrPayments::settle()`
  le compte dans la session une fois capturé, une seule fois. Une passerelle qui ne donne pas de page voit son paiement
  abandonné.
- Les étiquettes de remise lues au lecteur : `discount_labels`, par code-barres, un montant ou une part en moins et un
  motif ; `DiscountLabels::apply()` accorde la remise manuelle du noyau, sur l'article où l'étiquette est collée ou sur
  tout le panier, et laisse tout autre code à la caisse. La même étiquette lue deux fois sur une ligne est refusée.
- Le reçu thermique, 32 ou 48 colonnes (`ReceiptWidth`) : `ThermalReceipt::lines()` et `text()` impriment chaque
  article avec ses options, ses remises et sa note, les taxes ajoutées ou comprises, le total, les paiements,
  l'arrondi des espèces, la monnaie et « Vous économisez », chaque montant entier sur la première ligne de son article.
  Ses mots et son séparateur décimal sont ceux de `receipt`.

### Modifié

- Accepte `phil/ddd-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Accepte `phil/money` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.

### Sécurité

- Exige `phil/safe-http` 0.5.0-alpha, publiée en même temps que cette version avec ses correctifs de sécurité
  (identifiants gardés sur la première origine d'une redirection, résolution du nom bornée par le délai) ; les versions
  antérieures ne sont plus acceptées. Un hôte sans adresse échoue maintenant comme injoignable plutôt que refusé.
- Exige `phil/commerce-bundle` 0.5.7-alpha, publiée en même temps que cette version, qui exige la version de sécurité de
  `phil/safe-http` ; les versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-11

`RegisterSaleRepository` a une nouvelle méthode, et quatre tables de
nouvelles colonnes.

### Sécurité

- Exige Symfony UX 3.9 (`symfony/stimulus-bundle`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Ajouté

- Le tiroir compté billet par billet : `CashSessions::close()` prend un `DrawerCount` — combien de chaque coupure —
  aussi bien qu'un seul montant, et la session le garde (`CashSession::countDetail()`, colonne `count_detail`).
- Le tiroir compté à l'aveugle, `closing.blind`, désactivé par défaut : `CashSessions::report()` d'une session ouverte
  lève `PosRefused`, à moins de `reveal: true`.
- Un écart de caisse approuvé au-delà d'un seuil, `closing.approval_threshold`, aucun par défaut : une fermeture en
  excédent ou en manque de plus attend (`CashSession::awaitsApproval()`, `CashSessions::awaitingApproval()`) qu'une
  autre personne que celle qui l'a fermée l'approuve (`CashSessions::approve()` ; colonnes `approval_required`,
  `approved_by`, `approved_at`).
- Un statut de terminal que l'adaptateur ne connaît pas : un adaptateur lève `UnknownTerminalStatus` depuis `read()`,
  et `TerminalPayments::notify()` met le paiement de côté pour vérification, avec la réponse « refusée », au lieu de
  deviner ; un statut connu qui le fait avancer, ou `TerminalPayments::resolveReview()`, le retire de la liste.
  `TerminalPayments::toReview()`, `SessionReport::$toReview`, `RegisterSaleRepository::terminalPaymentsToReview()` ;
  colonnes `needs_review`, `unknown_status` et `unknown_status_at` de `phil_commerce_pos_terminal_payment`. Le terminal
  factice lit un événement qu'aucun `PaymentEvent` ne nomme comme un tel statut, et
  `FakePaymentTerminal::notification()` en prend un sous forme de chaîne.
- « Vous économisez » : `RegisterCheckout::ring()` demande au nouveau port `ReferencePrices` le prix barré à côté de
  chaque ligne et garde avec la vente ce que les lignes économisent (`RegisterSale::savings()`, colonne `savings`), la
  commande inchangée.

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.5-alpha - 2026-12-08

### Sécurité

- `TerminalNotificationController`, hors de toute connexion, lit une notification avec `RequestBody::read()` de
  phil/safe-http : un `Content-Length` qui déclare plus que `MAX_BODY` reçoit la réponse `413` avant qu'un octet soit
  lu, là où le corps était d'abord lu jusqu'à un octet au-delà de la limite ; un corps sans longueur, ou plus long que
  sa longueur ne l'indique, est toujours lu jusqu'à un octet au-delà et pas plus loin. Exige `phil/safe-http`
  0.3.0-alpha.
- `OfflineSaleController` lit lui aussi une vente avec `RequestBody::read()`, jusqu'à `MAX_BODY`, 1 Mio, le plafond par
  défaut de phil/safe-http : un corps plus long reçoit la réponse `413` — avant qu'un octet soit lu quand son
  `Content-Length` l'indique, sinon dès qu'un octet au-delà du plafond est lu —, là où le corps entier était d'abord lu
  en mémoire.
- Exige `phil/commerce-bundle` 0.5.5-alpha, dont le webhook de paiement refuse un corps annoncé trop long avant de le
  lire, et dont les messages ne copient plus l'adresse d'un client ; les versions antérieures ne sont plus acceptées.

## 0.1.4-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.4-alpha, qui borne le corps d'un webhook de paiement qu'il lit avant que la
  passerelle le vérifie, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-11-29

### Sécurité

- `TerminalNotificationController`, auquel n'importe qui peut envoyer, vérifiait sa limite de 64 Kio après avoir lu le
  corps entier. Il lit le flux jusqu'à un octet au-delà de `MAX_BODY` et pas plus loin, avant qu'un adaptateur vérifie
  la signature.

## 0.1.2-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `symfony/polyfill-php86` 1.43) et de
  chaque dépendance de développement (`doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2,
  `symfony/password-hasher` 8.2, …).
- Il exige `phil/commerce-bundle` 0.5, la version mineure publiée le même soir.

### Corrigé

- Il exige `phil/commerce-bundle` 0.4, la version publiée le 2026-11-20, à côté de laquelle son exigence de 0.2 ou 0.3
  l'empêchait de s'installer.

### Sécurité

- Le terminal factice signait ses notifications avec le HMAC sous `%kernel.secret%` lui-même, avec lequel d'autres
  bundles calculaient leurs propres empreintes. `FakePaymentTerminal` dérive sa clé par HKDF-SHA256 sous
  `phil_commerce_pos.fake_terminal` (`FakePaymentTerminal::USAGE`) ; un test qui signe une notification à la main
  dérive la même clé.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Register` (avec son `RegisterRole`, principale ou mobile, colonne `role`), `CashSession`, `CashMovement`,
  `RegisterSale` (avec `tip()`, les colonnes `tip` et `currency` de `phil_commerce_pos_sale`, et le `preset` sous
  lequel elle a été vendue), `SessionPayment`, `HeldSale`, `Layaway`, `ImportedSale`, `Terminal`, `TerminalPayment`,
  `SalePreset`, `CashierPin` ; `SessionState`, `CashMovementKind`, `LayawayState` ; `CashRounding` ; `PosRefused`,
  `CashierPinRefused`. Chaque moment est une colonne `datetime_utc_immutable`, gardée en UTC.
- `Registers`, avec une seule caisse principale par emplacement et des terminaux qui ne prennent les paiements par NIP
  qu'à une caisse principale ; `CashSessions`, `SessionReport`, `RegisterCheckout`, `RegisterPayments`, `CashTender`,
  `Layaways`, `OfflineSale`, `OfflineSales` ; `RegisterGateway`, la `PaymentGateway` du noyau pour `cash` et les
  méthodes consignées. `RegisterCheckout::resume()` reprend une vente mise en attente à la caisse qui l'a mise en
  attente ou à la caisse principale de son emplacement, et `ring()` reçoit un `SalePreset`, en refusant un panier sans
  client sous un préréglage qui en identifie un. `CashSessions::report()` lit les pourboires dans les ventes.
  `Layaways::open()` refuse une commande qui n'est pas passée, ou déjà mise de côté, avec `PosRefused`.
- Les séances à prix taxes comprises : `CashSessions::open(..., taxIncluded: true)`, colonne `tax_included` ;
  `RegisterCheckout::start()` établit le prix d'un panier comme sa séance vend, `ring()` refuse un panier dont le prix
  est établi autrement, les ventes hors ligne suivent leur séance, et une part de pourboire laisse de côté les taxes
  comprises.
- Les ventes hors ligne : `OfflineSale` borne `total`, `tip` et les paiements de 0 à 10^12 et une ligne à 100000 unités,
  et lit `rung_at` en RFC 3339 avec une fraction facultative — `toISOString()` compris —, en refusant une date ou une
  heure qui n'existe pas. Le port `Application\Contract\OfflineSaleGate` lie le caissier et la séance d'une vente hors
  ligne à celui qui l'envoie, et `OfflineSaleForbidden`.
- Des terminaux connectés pilotés par le serveur : le port `Application\Contract\PaymentTerminal`, un adaptateur par
  processeur, étiqueté `phil_commerce_pos.payment_terminal` ; `TerminalPayments` (débiter, annuler, notifier),
  `TerminalGateway`, la `PaymentGateway` du noyau pour la méthode des terminaux, `TerminalAdapters`,
  `TerminalCharge` ; `TerminalNotificationController`, qui répond `200`, `400` ou `413` ; et `FakePaymentTerminal`,
  l'adaptateur `fake`, réinitialisé par le noyau entre les requêtes.
- `SalePresets` ; `CustomerDisplay` et `DisplayedCart`, qui ne montrent rien au sujet de la personne ; `TillDraws`,
  `PendingDraw` et le port `Application\Contract\TillDrawForm`, étiqueté `phil_commerce_pos.till_draw_form`, pour les
  tirages saisis au comptoir une fois la commande payée ; `CashDifferences` et `CashDifferenceReport` ;
  `CashierSwitch`, le changement de caissier par NIP — désactivé par défaut, les NIP hachés par Symfony
  PasswordHasher, les NIP faibles refusés, les tentatives bornées par un limiteur de débit clé par caisse et par
  utilisateur.
- `RegisterRepository`, `CashSessionRepository`, `RegisterSaleRepository`, et `DoctrinePosRepository`, dont les
  requêtes trient avec la `SortDirection` de PHP.
- `PhilCommercePosBundle`, alias d'extension `phil_commerce_pos` (`recorded_methods`, `tip_label`, `layaway_deposit`,
  `cash_difference_threshold`, `terminals.method`, `terminals.fake`, `cashier_pin.enabled`, `cashier_pin.limiter`),
  qui refuse de se charger sans `PhilCommerceBundle` et ajoute `assets/src` aux chemins d'AssetMapper sous
  `@phil/commerce-pos-bundle`.
- `OfflineSaleController` ne lit qu'un corps envoyé en `application/json` (`415` sinon), répond `403` pour
  `OfflineSaleForbidden`, et répond `422` pour une vente mal formée, une vente dont les montants débordent une fois le
  prix recalculé ou une vente payée par une méthode que la caisse ne prend pas, sans bloquer la file derrière elle.
- Le contrôleur Stimulus `offline-queue`, chargé à la demande, avec sa file et `IndexedDbStore`, dans `assets/` : les
  ventes de la caisse principale attendent dans une base IndexedDB. La file ne suit jamais une redirection, pour
  qu'une séance expirée garde la vente ; elle attend en l'absence de réponse et sur 401, 408, 429 et 5xx, ne compte un
  2xx comme fait que lorsque son corps nomme la vente, et retire une vente par son identifiant, pour que deux onglets
  qui vident la même base n'abandonnent rien de non envoyé. `OfflineSales` n'importe que dans la séance d'une caisse
  principale, et jamais par-dessus une commande existante.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, ses valeurs par défaut n'exigeant aucun fichier de
  configuration.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; le guide d'installation liste
  `ext-mbstring` parmi les prérequis.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
- Les remboursements sous une clé d'idempotence, celle de `PaymentGateway::refund()` du noyau : `RegisterGateway`
  consigne un remboursement sous sa clé, pour qu'un remboursement redemandé ne soit consigné qu'une fois ;
  `TerminalGateway` remet la clé à l'adaptateur, et `PaymentTerminal::refund()` la reçoit, pour le processeur ;
  `FakePaymentTerminal::refunded()` la liste. `RegisterPayments::refundCash()` et `refundRecorded()` reçoivent la clé :
  un remboursement en espèces redemandé sous sa clé ne rend rien de plus et ne déplace aucun argent.
