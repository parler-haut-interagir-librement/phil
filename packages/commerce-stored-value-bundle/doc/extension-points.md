# Extension points

What the module plugs into `phil/commerce-bundle`, and what an application implements, configures or relies on. The
ports of the core and their contracts are described there.

## The core's ports it implements

| Port | Service | Tag |
|---|---|---|
| `SellableResolver` | `GiftCardSellables`, for the type `gift_card` | `phil_commerce.sellable_resolver` |
| `PaymentGateway` | `StoredValueGateway`, for the methods `gift_card` and `store_credit` | `phil_commerce.payment_gateway` |

See [Scope](scope.md).

## `StoreCreditHolders`

`Phil\CommerceStoredValueBundle\Application\Port\StoreCreditHolders` — who an order's customer is, for store credit:
the module knows a gift card by its code, not by whoever holds it. Registered under the interface, it is autowired
into `StoredValueGateway`; without it, a refund that cannot go back to its card — voided, expired — is refused.

| Method | Contract |
|---|---|
| `holderOf(string $orderNumber): ?string` | The customer, named as `StoreCredits` names them, or `null` when the order has none known |

## `GiftCardCodeSender`

`Phil\CommerceStoredValueBundle\Application\Contract\GiftCardCodeSender` — sends the code of a newly issued card.
`code_mail` registers `MailerGiftCardCodeSender` under it; an application with templates of its own implements it,
registers it under the interface, and declares `GiftCardCodes` with autowiring.

| Method | Contract |
|---|---|
| `send(IssuedGiftCard $card, GiftCardRecipient $recipient, string $locale): void` | Sends `$card->code` to the recipient, never logs it, and never queues it where it is kept unprotected |

## Repositories

`InstrumentRepository` is a public alias of `DoctrineStoredValueRepository`; a store of the application's own finds a
card by the hash of its code only — a code is never kept in clear. It also keeps value from being created twice:

| Method | Contract |
|---|---|
| `addIssuedCards(array $cards): bool` | Stores at once, all or none, the cards an order issues with their `Issued` movements; returns `false`, storing none, when a card of the same order and rank (`Movement::$issuedUnit`) is already stored — a check the store makes atomic, by a unique constraint or a lock, never by reading first |
| `movementUnderKey(string $instrument, string $idempotencyKey): ?Movement` | The movement an instrument recorded under that key; the store refuses a second one |

`StoredValueLedger` is a public alias of the same adapter; a store of the application's own sums each instrument's
movements up to the moment, included, in one read:

| Method | Contract |
|---|---|
| `balancesAt(DateTimeImmutable $at): list<InstrumentBalance>` | Each instrument whose movements up to `$at` leave a balance other than zero, with its kind, origin and expiry |

`GiftCardBatchRepository` is a public alias of the same adapter; a store of the application's own keeps the batches,
their labels unique, and finds their cards:

| Method | Contract |
|---|---|
| `addBatch(GiftCardBatch $batch, array $cards): bool` | Stores at once, all or none, the batch and its cards with their `Issued` movements; returns `false`, storing none, when a batch of the same label is already stored — a check the store makes atomic, by a unique constraint or a lock, never by reading first |
| `batchLabelled(string $label): ?GiftCardBatch` | The batch stored under the label, if any |
| `cardsInBatch(GiftCardBatch $batch): list<Instrument>` | The gift cards of the batch, whatever their state, oldest first |

`StoreCreditRecords` is a public alias of the same adapter; a store of the application's own answers the access and
erasure requests of a customer with it:

| Method | Contract |
|---|---|
| `storeCreditsOf(string $holder): list<Instrument>` | The store credits of a customer, one per currency, by currency |
| `eraseHolder(string $holder): void` | Replaces the customer by a random pseudonym, the same on each of their credits, and clears the notes of their movements and the order numbers that start with `no-receipt:`; the balances stay |

With `phil/privacy-bundle`, `StoreCreditPrivacy` is tagged `phil_privacy.exporter` and `phil_privacy.eraser` — see
[Personal data](stored-value.md#personal-data).

## Configuration

| Option | What it extends |
|---|---|
| `gift_card.label` | How a gift card line reads in an order |
| `gift_card.tax_category` | The tax category of a gift card sold |
| `gift_card.max_value` | The highest value a gift card is sold at, in minor units |
| `code_mail` | Whether the codes are sent by email through Symfony Mailer, from which address, in the name of which shop, sealed with which secret until sent |

## Services

`GiftCards`, `GiftCardBatches`, `StoreCredits`, `StoredValuePayments` and `StoredValueLiability` issue, load, spend and
read; public — see [Stored value](stored-value.md). `GiftCardCodes`, public, sends the codes when `code_mail` is
enabled.
