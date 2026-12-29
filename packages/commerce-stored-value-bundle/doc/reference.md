# Reference

Every public type of the module.

| Type | Kind | Role |
|---|---|---|
| `PhilCommerceStoredValueBundle` | `final class`, `AbstractBundle` | Alias `phil_commerce_stored_value`; `gift_card`, `code_mail`; refuses to load without `PhilCommerceBundle` |
| `Domain\Model\Instrument` | `final class`, Doctrine entity | A gift card or a store credit, its balance; the batch of a card |
| `Domain\Model\GiftCardBatch` | `final class`, Doctrine entity | A batch of gift cards: its label, unique, its moment, its number of cards |
| `Domain\Model\Movement` | `final class`, Doctrine entity | One change of a balance; the rank of a card its order issued, an idempotency key |
| `Domain\Instrument\InstrumentKind` | enum | `GiftCard`, `StoreCredit` |
| `Domain\Instrument\GiftCardOrigin` | enum | `Given`, `Paid`: whether a gift card may expire |
| `Domain\Instrument\MovementKind` | enum | `Issued`, `Loaded`, `Granted`, `Redeemed`, `Restored`, `Voided` |
| `Domain\ValueObject\GiftCardCode` | `final readonly class` | A code: generated, read, hashed |
| `Domain\Exception\StoredValueRefused` | `final class`, `DomainError` | An operation refused: unknown, voided, expired, insufficient, an order not paid, a refund with nowhere to go, a batch label taken or unknown |
| `Domain\Repository\InstrumentRepository` | interface | Instruments and movements |
| `Application\GiftCards` | `final readonly class` | Issuing, loading, voiding, finding a card; voiding a cancelled order's cards |
| `Application\GiftCardBatches` | `final readonly class` | Issuing up to 1,000 cards under a label, finding the batch, listing its cards, voiding those still active |
| `Application\Port\StoreCreditHolders` | interface | The customer of an order, for a refund a voided or expired card cannot take |
| `Application\IssuedGiftCard` | `final readonly class` | A card just issued, and its code |
| `Application\GiftCardIssuance` | `final readonly class`, iterable over the cards issued now | What `GiftCards::issueFor()` did: the cards issued now, with their codes, and every card of the order |
| `Application\GiftCardCodes` | `final readonly class` | Sends the codes of the cards issued now |
| `Application\GiftCardRecipient` | `final readonly class` | The buyer or the person a card is for, by email; the buyer's name and message |
| `Application\Contract\GiftCardCodeSender` | interface | Sends the code of a newly issued card |
| `Application\StoredValueLiability` | `final readonly class` | The value held at a moment, per currency, kind and origin |
| `Application\LiabilityLine` | `final readonly class` | One line of it: outstanding, expired, how many instruments |
| `Application\InstrumentBalance` | `final readonly class` | One instrument's balance at a moment, its kind, origin and expiry |
| `Application\Contract\StoredValueLedger` | interface | The balances of the instruments at a moment |
| `Application\Contract\GiftCardBatchRepository` | interface | Batches of gift cards, their labels unique, and their cards |
| `Application\Contract\StoreCreditRecords` | interface | The store credits of a customer, read and erased for their data requests |
| `Application\StoreCredits` | `final readonly class` | Granting credit, balances |
| `Application\StoredValuePayments` | `final readonly class` | Paying with a card or credit |
| `Application\GiftCardSellables` | `final readonly class`, the core's `SellableResolver` | The sellable type `gift_card` |
| `Application\StoredValueGateway` | `final readonly class`, the core's `PaymentGateway` | The methods `gift_card` and `store_credit` |
| `Infrastructure\Doctrine\BinaryKeysListener` | `final readonly class` | The holders, the order numbers and the idempotency keys in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata` |
| `Infrastructure\Doctrine\DoctrineStoredValueRepository` | `final readonly class` | The repository and the ledger on the entity manager |
| `Infrastructure\Mailer\MailerGiftCardCodeSender` | `final readonly class` | The code of a card by Symfony Mailer, in English or in French, sealed until sent |
| `Infrastructure\Mailer\GiftCardCodeSeal` | `final readonly class` | Seals a code for its recipient, `pcsv.v1.xchacha20poly1305.`, and opens it |
| `Infrastructure\Mailer\GiftCardCodeUnsealer` | `final readonly class`, listener of `MessageEvent` | Opens the sealed code in the transport that sends the email |
| `Infrastructure\Privacy\StoreCreditPrivacy` | `final readonly class`, `PersonalDataExporter` and `PersonalDataEraser` of `phil/privacy-bundle` | A customer's store credit in the export and the erasure of their data |
| `Infrastructure\Pdf\GiftCardPdf` | `final readonly class` | A card just issued as a PDF the size of a payment card |

See [scope.md](scope.md) for what is not started.
