<!-- phil-dev source-sha256=fd7cbb28683bead8f6e7245fd92cf6b16e4462d97e454c0b9a3c3561242424e1 -->
# Référence

Chaque type public du module.

| Type | Sorte | Rôle |
|---|---|---|
| `PhilCommerceStoredValueBundle` | `final class`, `AbstractBundle` | Alias `phil_commerce_stored_value` ; `gift_card`, `code_mail` ; refuse de se charger sans `PhilCommerceBundle` |
| `Domain\Model\Instrument` | `final class`, entité Doctrine | Une carte-cadeau ou un crédit en magasin, son solde ; le lot d'une carte |
| `Domain\Model\GiftCardBatch` | `final class`, entité Doctrine | Un lot de cartes-cadeaux : son étiquette, unique, son moment, son nombre de cartes |
| `Domain\Model\Movement` | `final class`, entité Doctrine | Un changement d'un solde ; le rang d'une carte émise par sa commande, une clé d'idempotence |
| `Domain\Instrument\InstrumentKind` | énumération | `GiftCard`, `StoreCredit` |
| `Domain\Instrument\GiftCardOrigin` | énumération | `Given`, `Paid` : si une carte-cadeau peut expirer |
| `Domain\Instrument\MovementKind` | énumération | `Issued`, `Loaded`, `Granted`, `Redeemed`, `Restored`, `Voided` |
| `Domain\ValueObject\GiftCardCode` | `final readonly class` | Un code : généré, lu, réduit à son empreinte |
| `Domain\Exception\StoredValueRefused` | `final class`, `DomainError` | Une opération refusée : inconnu, annulé, expiré, insuffisant, une commande non payée, un remboursement sans destination, une étiquette de lot déjà prise ou inconnue |
| `Domain\Repository\InstrumentRepository` | interface | Les instruments et les mouvements |
| `Application\GiftCards` | `final readonly class` | Émettre, recharger, annuler, trouver une carte ; annuler les cartes d'une commande annulée |
| `Application\GiftCardBatches` | `final readonly class` | Émettre jusqu'à 1 000 cartes sous une étiquette, trouver le lot, lister ses cartes, annuler celles encore actives |
| `Application\Port\StoreCreditHolders` | interface | Le client d'une commande, pour un remboursement qu'une carte annulée ou expirée ne peut pas prendre |
| `Application\IssuedGiftCard` | `final readonly class` | Une carte tout juste émise, et son code |
| `Application\GiftCardIssuance` | `final readonly class`, itérable sur les cartes émises maintenant | Ce qu'a fait `GiftCards::issueFor()` : les cartes émises maintenant, avec leurs codes, et chaque carte de la commande |
| `Application\GiftCardCodes` | `final readonly class` | Envoie les codes des cartes émises à l'instant |
| `Application\GiftCardRecipient` | `final readonly class` | L'acheteur ou la personne à qui une carte est destinée, par courriel ; le nom et le message de l'acheteur |
| `Application\Contract\GiftCardCodeSender` | interface | Envoie le code d'une carte qui vient d'être émise |
| `Application\StoredValueLiability` | `final readonly class` | La valeur portée à un moment, par devise, sorte et origine |
| `Application\LiabilityLine` | `final readonly class` | Une de ses lignes : en cours, échue, combien d'instruments |
| `Application\InstrumentBalance` | `final readonly class` | Le solde d'un instrument à un moment, sa sorte, son origine et son échéance |
| `Application\Contract\StoredValueLedger` | interface | Les soldes des instruments à un moment |
| `Application\Contract\GiftCardBatchRepository` | interface | Les lots de cartes-cadeaux, leurs étiquettes uniques, et leurs cartes |
| `Application\Contract\StoreCreditRecords` | interface | Les crédits en magasin d'un client, lus et effacés pour ses demandes |
| `Application\StoreCredits` | `final readonly class` | Accorder du crédit, les soldes |
| `Application\StoredValuePayments` | `final readonly class` | Payer avec une carte ou du crédit |
| `Application\GiftCardSellables` | `final readonly class`, le `SellableResolver` du noyau | Le type de vendable `gift_card` |
| `Application\StoredValueGateway` | `final readonly class`, le `PaymentGateway` du noyau | Les méthodes `gift_card` et `store_credit` |
| `Infrastructure\Doctrine\BinaryKeysListener` | `final readonly class` | Les titulaires, les numéros de commande et les clés d'idempotence en `utf8mb4_bin` sur MySQL et MariaDB, au `loadClassMetadata` de l'ORM |
| `Infrastructure\Doctrine\DoctrineStoredValueRepository` | `final readonly class` | Le dépôt et le grand livre sur le gestionnaire d'entités |
| `Infrastructure\Mailer\MailerGiftCardCodeSender` | `final readonly class` | Le code d'une carte par Symfony Mailer, en anglais ou en français, scellé jusqu'à l'envoi |
| `Infrastructure\Mailer\GiftCardCodeSeal` | `final readonly class` | Scelle un code pour son destinataire, `pcsv.v1.xchacha20poly1305.`, et l'ouvre |
| `Infrastructure\Mailer\GiftCardCodeUnsealer` | `final readonly class`, écouteur de `MessageEvent` | Ouvre le code scellé dans le transport qui envoie le courriel |
| `Infrastructure\Privacy\StoreCreditPrivacy` | `final readonly class`, `PersonalDataExporter` et `PersonalDataEraser` de `phil/privacy-bundle` | Le crédit en magasin d'un client dans l'export et l'effacement de ses données |
| `Infrastructure\Pdf\GiftCardPdf` | `final readonly class` | Une carte tout juste émise en PDF de la taille d'une carte de paiement |

Voir [scope.md](scope.md) pour ce qui n'est pas commencé.
