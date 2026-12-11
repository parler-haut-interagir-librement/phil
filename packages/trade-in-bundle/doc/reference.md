# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\TradeInBundle\PhilTradeInBundle` | The bundle: its configuration `phil_trade_in` and its services. |
| `Application\Buylist` | Sets, reads and removes the prices of the buylist; the offer of one unit in cash and in credit. |
| `Application\TradeInDesk` | Quotes, inspects, pays in credit or in cash, and declines trade-ins, each change in one transaction. |
| `Application\PurchaseRegister` | The paid trade-ins of a period whose seller's identity was checked. |
| `Application\Port\CreditPayout` | Grants the credit of a trade-in, once under its key. |
| `Application\Port\TradedInStock` | Takes the items of a paid trade-in into stock; the application's. |
| `Application\Port\TradeInTransactions` | Runs a change in one transaction of the store. |
| `Domain\Model\TradeIn` | A trade-in: its lines, its status, its offer, its payment or its decline. |
| `Domain\Condition` | `New`, `LikeNew`, `Good`, `Fair`, `Poor`. |
| `Domain\TradeInStatus` | `Quoted`, `Inspected`, `Paid`, `Declined`. |
| `Domain\PayoutMethod` | `Credit` or `Cash`. |
| `Domain\IdentityPolicy` | `Cash` or `Always`: when the seller's identity is required. |
| `Domain\ValueObject\BuylistPrice` | The cash price of an item in a condition, and its limit of units. |
| `Domain\ValueObject\CreditBonus` | The share added to cash for credit, in basis points, rounded down. |
| `Domain\ValueObject\Item` | What a seller declares: SKU, description, condition, quantity. |
| `Domain\ValueObject\Inspection` | What the shop found of a line: its condition and the units accepted. |
| `Domain\ValueObject\TradeInLine` | A line: what was declared and quoted, then what was inspected and priced. |
| `Domain\ValueObject\Offer` | The cash and the credit of a trade-in, or of one unit. |
| `Domain\ValueObject\SellerIdentity` | The seller as the shop checked them: name, document kind and number, who checked, when. |
| `Domain\Repository\TradeInRepository` | The trade-ins: by identifier, by seller, paid in a period. |
| `Domain\Repository\BuylistRepository` | The buylist: one price per item and condition. |
| `Domain\Exception\TradeInExceptionInterface` | Every exception of the package. |
| `Domain\Exception\InvalidTradeIn` | A value refused, or a change the state of a trade-in does not allow. |
| `Domain\Exception\TradeInNotFound` | No trade-in has the identifier. |
| `Infrastructure\Doctrine\DbalTradeInRepository`, `DbalBuylistRepository`, `DbalTransactions` | The `doctrine` store. |
| `Infrastructure\Doctrine\TradeInTables`, `TradeInSchemaListener` | The tables, added to the schema the ORM generates. |
| `Infrastructure\Memory\InMemoryTradeInRepository`, `InMemoryBuylistRepository`, `ImmediateTransactions` | The `memory` store. |
| `Infrastructure\Storage\TradeInDocument` | A trade-in as its JSON document, read strictly. |
| `Infrastructure\StoredValue\StoreCreditPayout` | The credit granted as a store credit of phil/commerce-stored-value-bundle. |

Every type above lives under `Phil\TradeInBundle\`.
