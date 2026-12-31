<!-- phil-dev source-sha256=8ec97b105bab2d0ca479d1bf3fa162c945f060814af5a43bca6e0a31c615639b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-stored-value-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.1-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

### Corrigé

- Une note de mouvement de plus de 255 caractères est refusée avant que la valeur ne bouge, par `GiftCards::load()`,
  `void()` et `voidFor()`, `GiftCardBatches::void()` et `StoreCredits::grant()` : sa fin était perdue sans aucun signe.

## 0.4.0-alpha - 2026-12-29

### Ajouté

- Avec `phil/privacy-bundle` 0.6.4 ou plus récent, le crédit en magasin d'un client fait partie de ses demandes d'accès
  et d'effacement. L'export donne les soldes et leurs mouvements. L'effacement remplace le client par un pseudonyme
  aléatoire et vide les notes ; le solde reste dans les comptes, et personne ne peut plus le dépenser. Voir
  [Données personnelles](doc/fr/stored-value.md#données-personnelles).
- Le port `StoreCreditRecords`, qui lit et efface les crédits en magasin d'un client.

### Sécurité

- **Migration.** Sur MySQL et MariaDB, `ann` ne voit ni ne dépense plus le crédit en magasin de `Ann`, et a le sien :
  `BinaryKeysListener` donne à `holder` la collation `utf8mb4_bin`, et le dépôt distingue deux titulaires qui ne
  diffèrent que par une espace finale. Voir [Mise à niveau vers la
  0.4](doc/fr/installation.md#mise-à-niveau-vers-la-04).
- **Migration.** Sur MySQL et MariaDB, la commande `a-1` reçoit les cartes-cadeaux qu'elle a vendues même si `A-1` a
  déjà reçu les siennes, et un chargement ou un octroi n'est plus pris pour la reprise d'un autre dont la clé diffère
  par la casse : `order_number` et `idempotency_key` prennent la même collation, dans la même migration.
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- La documentation prévient qu'annuler les cartes d'une commande annulée retire aussi ce qu'on y a chargé depuis.

### Corrigé

- Une commande payée en entier par carte-cadeau ou crédit en magasin est annoncée par `OrderPurchased`, une fois : elle
  ne l'était jamais, si bien que ses cours, téléchargements et places n'étaient pas accordés, ni sa liste de souhaits
  comptée. Une commande déjà payée ainsi n'est pas annoncée après coup : accordez à la main ce qu'elle a acheté. Voir
  [Payer avec une valeur stockée](doc/fr/stored-value.md#payer-avec-la-valeur-stockée).
- La valeur détenue à un moment ne dépend plus du fuseau dans lequel on la demande : `occurred_at`, `opened_at` et
  `issued_at` sont écrits, comparés et relus en UTC. Le schéma ne change pas. **Si PHP ou votre horloge n'était pas en
  UTC**, convertissez les lignes une fois : voir [Les moments en UTC](doc/fr/installation.md#les-moments-en-utc).
  L'échéance d'une carte ne change pas.

## 0.3.1-alpha - 2026-12-26

### Modifié

- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.

### Sécurité

- `GiftCards::issueFor()` n'émet les cartes d'une commande qu'une fois son argent encaissé. Elle lisait ce qu'un nouveau
  paiement peut encore demander : un paiement commencé et jamais terminé, seulement autorisé, déclaré hors ligne et non
  reçu, ou contesté laissait donc sortir les cartes, prêtes à dépenser. Les paiements terminés, moins leurs
  remboursements, doivent maintenant couvrir la commande ; sinon, `StoredValueRefused` donne le montant qui reste à
  encaisser. Une application qui l'appelle depuis la page où l'acheteur revient reçoit maintenant cette exception :
  l'appeler une fois la notification du processeur appliquée. Pour une commande dont les cartes sont déjà émises, une
  contestation fait lever l'appel aussi, au lieu de rendre les cartes ; elles restent actives jusqu'à `voidFor()`.

## 0.3.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.

### Sécurité

- Refuse `symfony/mailer` et `symfony/mime` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à l'exécution
  quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/mailer` `CVE-2026-149610` et `CVE-2026-151733` ;
  `symfony/mime` `CVE-2026-149604` (élevé), `CVE-2026-149605` (élevé), `CVE-2026-149606` (élevé), `CVE-2026-149607` et
  `CVE-2026-149608`.

## 0.2.6-alpha - 2026-12-16

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/paged-media` 0.2.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.5-alpha - 2026-12-15

### Ajouté

- Les cartes-cadeaux émises et annulées en lot, sous une étiquette : `GiftCardBatches::issue()` émet de 1 à 1 000 cartes
  de même valeur, payées ou données, chacune avec son code, et stocke le lot avec ses cartes d'un coup, tout ou rien ;
  `batch()` le retrouve ; `cards()` liste ses cartes ; `void()` annule celles encore actives. Une étiquette compte de 1
  à 64 caractères et nomme un seul lot, unique dans la nouvelle table `phil_commerce_stored_value_batch` à côté du
  moment du lot et de son nombre de cartes (`GiftCardBatch`) : un second lot sous elle est refusé, qu'il vienne de la
  même unité de travail ou d'une autre requête au même moment. Chaque carte garde l'identifiant de son lot,
  `Instrument::$batch`, dans la colonne `batch` de `phil_commerce_stored_value_instrument`, qui accepte `NULL` et est
  indexée : une migration crée la table et ajoute la colonne sans toucher aux lignes existantes. Les lots sont stockés
  et lus par le port `GiftCardBatchRepository`, que `DoctrineStoredValueRepository` implémente.

### Modifié

- Accepte `phil/ddd-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Accepte `phil/money` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.7-alpha, publiée en même temps que cette version, qui exige la version de sécurité de
  `phil/safe-http` ; les versions antérieures ne sont plus acceptées.

## 0.2.4-alpha - 2026-12-11

### Ajouté

- Le code de chaque carte-cadeau qui vient d'être émise envoyé par courriel, `GiftCardCodes::send()`, à l'acheteur ou à
  la personne à qui la carte est destinée, avec le nom et le message de l'acheteur (`GiftCardRecipient`), par le port
  `GiftCardCodeSender`. Son adaptateur `MailerGiftCardCodeSender` l'envoie par Symfony Mailer, en anglais ou en
  français, en une partie texte brut et une partie HTML sans image, lien ni pistage ; il est enregistré quand
  `code_mail` est activé, avec l'adresse d'où partent les codes et le nom de la boutique. `symfony/mailer` est suggéré.
- Le code attend scellé pendant que son courriel est en file : `MailerGiftCardCodeSender` le scelle pour son
  destinataire avec `GiftCardCodeSeal` — XChaCha20-Poly1305, `pcsv.v1.xchacha20poly1305.`, sous une clé dérivée de
  `code_mail.secret`, `%kernel.secret%` par défaut —, et `GiftCardCodeUnsealer`, un écouteur du `MessageEvent` de
  Mailer, ne l'ouvre que dans le transport qui envoie le courriel. Un message Messenger, ses reprises et son transport
  d'échec ne gardent aucun code en clair.
- La valeur portée par les cartes-cadeaux et le crédit en magasin à un moment, par devise (LS-10) :
  `StoredValueLiability::at()` additionne, à partir des mouvements jusqu'à ce moment, les soldes de chaque sorte,
  origine et devise, avec à part la valeur des cartes passées leur échéance, dans `LiabilityLine`. Il les lit par le
  port `StoredValueLedger`, que `DoctrineStoredValueRepository` implémente.

## 0.2.3-alpha - 2026-12-08

### Sécurité

- Exige `phil/commerce-bundle` 0.5.5-alpha, dont le webhook de paiement refuse un corps annoncé trop long avant de le
  lire, et dont les messages ne copient plus l'adresse d'un client ; les versions antérieures ne sont plus acceptées.

### Ajouté

- Les tests donnent leurs instants en UTC, comme le font les horloges simulées : exécutés hors de l'UTC, une carte
  expirée restait utilisable, et un remboursement sur celle-ci semblait n'aller nulle part.

## 0.2.2-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.4-alpha, qui borne le corps d'un webhook de paiement qu'il lit avant que la
  passerelle le vérifie, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/paged-media` 0.1.2-alpha, qui met un délai d'expiration sur ses appels au coffre et n'accepte plus les
  versions vulnérables de ses propres dépendances ; les versions antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.2.0-alpha - 2026-11-24

La table des mouvements gagne deux colonnes et deux contraintes d'unicité, et
`GiftCards::issueFor()` retourne un `GiftCardIssuance`. Voir [Passer de la version 0.1](doc/fr/installation.md#passer-de-la-version-01).

### Ajouté

- L'argument facultatif `idempotencyKey` de `GiftCards::load()` et `StoreCredits::grant()`, le dernier de chacun :
  redemandée avec la même clé sur le même instrument, l'opération n'ajoute rien et retourne la carte, ou le mouvement
  consigné en premier ; une clé rejouée avec un autre montant est refusée avec `InvalidValue`.
  `Movement::$idempotencyKey`, colonne `idempotency_key`, unique avec `instrument` ; `Instrument::credit()` reçoit la
  clé, et `Instrument::checkIdempotencyKey()` en refuse une qui est vide, entourée d'espaces ou de plus de
  128 caractères.
- `Movement::$issuedUnit`, colonne `issued_unit` : le rang d'une carte parmi les cartes qu'a émises sa commande, unique
  avec `order_number` et `kind` ; l'argument `issuedUnit` d'`Instrument::giftCard()`.
- `GiftCardIssuance`, que retourne `issueFor()` : itérable sur les cartes émises maintenant, avec leurs codes, et
  chaque carte de la commande dans `cards`.
- `InstrumentRepository::addIssuedCards()`, qui stocke les cartes d'une commande d'un coup, toutes ou aucune, et
  retourne `false` quand une autre requête les a stockées en premier, et `InstrumentRepository::movementUnderKey()`.
- Des tests d'intégration sur SQLite, MySQL et PostgreSQL qui émettent les cartes d'une même commande à partir de six
  processus en même temps.
- La documentation de la valeur créée une seule fois, de la relecture d'un message Messenger et de la migration depuis
  la 0.1.

### Modifié

- Il exige `phil/commerce-bundle` 0.5, la version mineure publiée le même soir.
- `GiftCards::issueFor()` stocke d'un coup les cartes qu'il émet, par `addIssuedCards()`, et retourne un
  `GiftCardIssuance` au lieu d'une liste : un `foreach` sur celui-ci parcourt les mêmes cartes qu'auparavant.
- `DoctrineStoredValueRepository` stocke les cartes d'une commande avec un gestionnaire d'entités qui leur est propre
  sur la même connexion, pour qu'un refus laisse ouvert le gestionnaire d'entités de l'application, et que les
  écouteurs de l'application les voient stockées ; `doctrine/dbal` et `doctrine/event-manager` sont exigés.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6) et de chaque
  dépendance de développement (`doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

### Corrigé

- Il exige `phil/commerce-bundle` 0.4, la version publiée le 2026-11-20, à côté de laquelle son exigence de 0.2 ou 0.3
  l'empêchait de s'installer.

### Sécurité

- Deux requêtes qui émettaient les cartes-cadeaux d'une même commande au même moment comptaient chacune les cartes
  déjà émises avant que l'autre ait stocké les siennes, et les émettaient ensemble deux fois : chaque carte est
  maintenant émise sous son rang parmi les cartes de la commande, qu'une contrainte d'unicité garde unique, et la
  requête qui arrive en second n'en émet aucune et retourne les cartes de la première.
- Un chargement ou un octroi rejoué — un message Messenger retenté ou livré deux fois — ajoutait de nouveau sa valeur :
  sous une clé d'idempotence, il est maintenant consigné une seule fois par instrument, par une contrainte d'unicité.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Instrument`, `Movement`, `InstrumentKind`, `MovementKind`, `GiftCardCode`, `StoredValueRefused`.
  `Instrument::assertRedeemable()` et `canTakeValue()` : un instrument vérifie qu'il est actif et non expiré avant de
  vérifier le montant.
- `GiftCards`, qui reçoit les `Payments` du noyau : `issueFor()` refuse une commande dont il reste quelque chose à payer
  (`StoredValueRefused::notPaid()`), et `voidFor()` annule les cartes d'une commande annulée. `IssuedGiftCard`,
  `StoreCredits`.
- `GiftCardOrigin` (`Given`, `Paid`), `Instrument::$origin` et `Instrument::$specificService`, colonnes `origin` et
  `specific_service` : une carte donnée peut expirer, une carte payée seulement quand elle vise un service précis, et
  `Instrument::giftCard()` refuse toute autre expiration ; `GiftCards::give()`, et les arguments `origin` et
  `specificService` de `GiftCards::issue()` ; les cartes qu'émet `issueFor()` sont payées, sans expiration. La
  documentation précise que chaque boutique vérifie la loi qui s'applique.
- `Infrastructure\Pdf\GiftCardPdf` : une carte tout juste émise imprimée sur une page de la taille d'une carte de
  paiement, avec le rédacteur PDF natif de `phil/paged-media`, que le bundle exige ; les libellés et les polices donnés
  par l'application.
- `StoredValuePayments`, qui refuse un instrument annulé, expiré ou vide avant que le paiement du noyau soit créé.
- `GiftCardSellables`, le `SellableResolver` du noyau pour le type `gift_card` ; `StoredValueGateway`, la
  `PaymentGateway` du noyau pour les méthodes `gift_card` et `store_credit`. Un remboursement sur une carte-cadeau
  annulée ou expirée depuis le paiement devient le crédit en magasin du client de la commande, ou est refusé avec un
  message clair ; le port `Application\Port\StoreCreditHolders` nomme ce client pour un remboursement qu'une
  carte-cadeau ne peut pas recevoir.
- `InstrumentRepository`, avec `cardsIssuedFor()`, et `DoctrineStoredValueRepository`.
- `PhilCommerceStoredValueBundle`, alias d'extension `phil_commerce_stored_value` (`gift_card.label`,
  `gift_card.tax_category`, `gift_card.max_value`), qui refuse de se charger sans `PhilCommerceBundle`.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, ses valeurs par défaut n'exigeant aucun fichier de
  configuration.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; le guide d'installation liste
  `ext-mbstring` parmi les prérequis.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
- Les remboursements sous une clé d'idempotence, celle de `PaymentGateway::refund()` du noyau : `StoredValueGateway`
  consigne le remboursement sur le paiement sous sa clé avant de rendre la valeur, pour qu'un remboursement redemandé
  ne rende rien de plus.
