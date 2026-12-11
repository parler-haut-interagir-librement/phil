<!-- phil-dev source-sha256=27c8c68fba1d15f7de8206e2d49fc7976f4438a5beb8696ddaed7c5deb0f8823 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\TradeInBundle\PhilTradeInBundle` | Le bundle : sa configuration `phil_trade_in` et ses services. |
| `Application\Buylist` | Fixe, lit et retire les prix de la liste de rachat ; l'offre d'une unité en argent et en crédit. |
| `Application\TradeInDesk` | Offre, inspecte, paie en crédit ou en argent, et refuse les reprises, chaque changement dans une transaction. |
| `Application\PurchaseRegister` | Les reprises payées d'une période dont l'identité du vendeur a été vérifiée. |
| `Application\Port\CreditPayout` | Accorde le crédit d'une reprise, une seule fois sous sa clé. |
| `Application\Port\TradedInStock` | Entre en stock les articles d'une reprise payée ; celui de l'application. |
| `Application\Port\TradeInTransactions` | Exécute un changement dans une transaction du stockage. |
| `Domain\Model\TradeIn` | Une reprise : ses lignes, son statut, son offre, son paiement ou son refus. |
| `Domain\Condition` | `New`, `LikeNew`, `Good`, `Fair`, `Poor`. |
| `Domain\TradeInStatus` | `Quoted`, `Inspected`, `Paid`, `Declined`. |
| `Domain\PayoutMethod` | `Credit` ou `Cash`. |
| `Domain\IdentityPolicy` | `Cash` ou `Always` : quand l'identité du vendeur est exigée. |
| `Domain\ValueObject\BuylistPrice` | Le prix en argent d'un article dans un état, et sa limite d'unités. |
| `Domain\ValueObject\CreditBonus` | La part ajoutée à l'argent pour le crédit, en points de base, arrondie vers le bas. |
| `Domain\ValueObject\Item` | Ce qu'un vendeur déclare : SKU, description, état, quantité. |
| `Domain\ValueObject\Inspection` | Ce que la boutique a trouvé d'une ligne : son état et les unités acceptées. |
| `Domain\ValueObject\TradeInLine` | Une ligne : ce qui a été déclaré et offert, puis ce qui a été inspecté et payé. |
| `Domain\ValueObject\Offer` | L'argent et le crédit d'une reprise, ou d'une unité. |
| `Domain\ValueObject\SellerIdentity` | Le vendeur tel que la boutique l'a vérifié : nom, type et numéro de la pièce, qui a vérifié, quand. |
| `Domain\Repository\TradeInRepository` | Les reprises : par identifiant, par vendeur, payées dans une période. |
| `Domain\Repository\BuylistRepository` | La liste de rachat : un prix par article et par état. |
| `Domain\Exception\TradeInExceptionInterface` | Toutes les exceptions du paquet. |
| `Domain\Exception\InvalidTradeIn` | Une valeur refusée, ou un changement que l'état d'une reprise ne permet pas. |
| `Domain\Exception\TradeInNotFound` | Aucune reprise n'a cet identifiant. |
| `Infrastructure\Doctrine\DbalTradeInRepository`, `DbalBuylistRepository`, `DbalTransactions` | Le stockage `doctrine`. |
| `Infrastructure\Doctrine\TradeInTables`, `TradeInSchemaListener` | Les tables, ajoutées au schéma que l'ORM génère. |
| `Infrastructure\Memory\InMemoryTradeInRepository`, `InMemoryBuylistRepository`, `ImmediateTransactions` | Le stockage `memory`. |
| `Infrastructure\Storage\TradeInDocument` | Une reprise sous forme de son document JSON, lu strictement. |
| `Infrastructure\StoredValue\StoreCreditPayout` | Le crédit accordé comme crédit en magasin de phil/commerce-stored-value-bundle. |

Chaque type ci-dessus vit sous `Phil\TradeInBundle\`.
