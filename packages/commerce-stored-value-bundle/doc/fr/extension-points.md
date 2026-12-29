<!-- phil-dev source-sha256=df269995a2978ad7b0f0af3bcff10cf868c8a961cea23c423ce34e07fb74e9f1 -->
# Points d'extension

Ce que le module branche dans `phil/commerce-bundle`, et ce qu'une application implémente, configure ou utilise. Les
ports du noyau et leurs contrats y sont décrits.

## Les ports du noyau qu'il implémente

| Port | Service | Étiquette |
|---|---|---|
| `SellableResolver` | `GiftCardSellables`, pour le type `gift_card` | `phil_commerce.sellable_resolver` |
| `PaymentGateway` | `StoredValueGateway`, pour les méthodes `gift_card` et `store_credit` | `phil_commerce.payment_gateway` |

Voir [Portée](scope.md).

## `StoreCreditHolders`

`Phil\CommerceStoredValueBundle\Application\Port\StoreCreditHolders` — qui est le client d'une commande, pour le crédit
en magasin : le module connaît une carte-cadeau par son code, pas par la personne qui la détient. Enregistré sous
l'interface, il est injecté automatiquement dans `StoredValueGateway` ; sans lui, un remboursement qui ne peut pas
retourner à sa carte — annulée, expirée — est refusé.

| Méthode | Contrat |
|---|---|
| `holderOf(string $orderNumber): ?string` | Le client, nommé comme `StoreCredits` le nomme, ou `null` quand la commande n'en a aucun de connu |

## `GiftCardCodeSender`

`Phil\CommerceStoredValueBundle\Application\Contract\GiftCardCodeSender` — envoie le code d'une carte qui vient
d'être émise. `code_mail` enregistre `MailerGiftCardCodeSender` sous cette interface ; une application qui a ses propres
gabarits l'implémente, l'enregistre sous l'interface, et déclare `GiftCardCodes` avec l'injection automatique.

| Méthode | Contrat |
|---|---|
| `send(IssuedGiftCard $card, GiftCardRecipient $recipient, string $locale): void` | Envoie `$card->code` au destinataire, ne le journalise jamais, et ne le met jamais en file là où il serait gardé sans protection |

## Dépôts

`InstrumentRepository` est un alias public de `DoctrineStoredValueRepository` ; un stockage propre à l'application ne
trouve une carte que par l'empreinte de son code — un code n'est jamais gardé en clair. Il empêche aussi qu'une valeur soit créée deux fois :

| Méthode | Contrat |
|---|---|
| `addIssuedCards(array $cards): bool` | Stocke d'un coup, en entier ou pas du tout, les cartes qu'une commande émet avec leurs mouvements `Issued` ; retourne `false`, sans rien stocker, quand une carte de la même commande et du même rang (`Movement::$issuedUnit`) est déjà stockée — une vérification que le stockage rend atomique, par une contrainte d'unicité ou un verrou, jamais en lisant d'abord |
| `movementUnderKey(string $instrument, string $idempotencyKey): ?Movement` | Le mouvement qu'un instrument a enregistré sous cette clé ; le stockage en refuse un second |

`StoredValueLedger` est un alias public du même adaptateur ; un stockage propre à l'application additionne les
mouvements de chaque instrument jusqu'au moment, inclus, en une seule lecture :

| Méthode | Contrat |
|---|---|
| `balancesAt(DateTimeImmutable $at): list<InstrumentBalance>` | Chaque instrument dont les mouvements jusqu'à `$at` laissent un solde autre que zéro, avec sa sorte, son origine et son échéance |

`GiftCardBatchRepository` est un alias public du même adaptateur ; un stockage propre à l'application garde les lots,
leurs étiquettes uniques, et trouve leurs cartes :

| Méthode | Contrat |
|---|---|
| `addBatch(GiftCardBatch $batch, array $cards): bool` | Stocke d'un coup, tout ou rien, le lot et ses cartes avec leurs mouvements `Issued` ; renvoie `false`, sans rien stocker, quand un lot de même étiquette est déjà stocké — une vérification que le stockage rend atomique, par une contrainte unique ou un verrou, jamais en lisant d'abord |
| `batchLabelled(string $label): ?GiftCardBatch` | Le lot stocké sous l'étiquette, s'il y en a un |
| `cardsInBatch(GiftCardBatch $batch): list<Instrument>` | Les cartes-cadeaux du lot, quel que soit leur état, de la plus ancienne à la plus récente |

`StoreCreditRecords` est un alias public du même adaptateur ; un stockage propre à l'application répond par lui aux
demandes d'accès et d'effacement d'un client :

| Méthode | Contrat |
|---|---|
| `storeCreditsOf(string $holder): list<Instrument>` | Les crédits en magasin d'un client, un par devise, par devise |
| `eraseHolder(string $holder): void` | Remplace le client par un pseudonyme aléatoire, le même sur chacun de ses crédits, et vide les notes de leurs mouvements et les numéros de commande qui commencent par `no-receipt:` ; les soldes restent |

Avec `phil/privacy-bundle`, `StoreCreditPrivacy` porte les étiquettes `phil_privacy.exporter` et `phil_privacy.eraser` —
voir [Données personnelles](stored-value.md#données-personnelles).

## Configuration

| Option | Ce qu'elle étend |
|---|---|
| `gift_card.label` | Le libellé d'une ligne de carte-cadeau dans une commande |
| `gift_card.tax_category` | La catégorie de taxe d'une carte-cadeau vendue |
| `gift_card.max_value` | La valeur la plus élevée à laquelle une carte-cadeau est vendue, en unités mineures |
| `code_mail` | Si les codes sont envoyés par courriel par Symfony Mailer, de quelle adresse, au nom de quelle boutique, scellés avec quel secret jusqu'à l'envoi |

## Services

`GiftCards`, `GiftCardBatches`, `StoreCredits`, `StoredValuePayments` et `StoredValueLiability` émettent, rechargent,
dépensent et lisent ; publics — voir [Valeur stockée](stored-value.md). `GiftCardCodes`, public, envoie les codes quand `code_mail` est
activé.
