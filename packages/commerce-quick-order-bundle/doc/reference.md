# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `PhilCommerceQuickOrderBundle` | The bundle: its configuration `phil_commerce_quick_order` and its services. |
| `Application\QuickOrder` | Previews and applies a paste, a scan, a past order or a shopping list to a cart. |
| `Application\ShoppingLists` | Makes, changes, copies and removes the shopping lists of an owner. |
| `Application\Port\CodeLookup` | What answers to a code; implemented by `CatalogCodeLookup`. |
| `Application\Port\BuyerAdmission` | Whether the buyer of a cart may know that a sellable exists; implemented by `CatalogAdmission`. |
| `Application\Port\GtinIndex` | The SKUs printed with a GTIN; implemented by `InMemoryGtinIndex`, by the catalogue's `DbalGtinIndex`, or by the application. |
| `Application\Port\QuickOrderThrottle` | Holds pastes and scans to the buyer's rate; implemented by `RateLimitThrottle`. |
| `Domain\PasteMode` | `SetTo` or `Add`: what a quantity does to the line in the cart. |
| `Domain\LineStatus` | What became of a line once checked: resolved, ambiguous, unknown, unavailable, quantity refused, unreadable, needs options. |
| `Domain\ThrottledAction` | What the throttle counts: a paste or a scan. |
| `Domain\LineOutcome` | What applying a line did: added, changed, unchanged, refused. |
| `Domain\QuickOrderPreview` | The lines of a preview, with `resolved()` and `problems()`. |
| `Domain\QuickOrderLine` | One line of a preview: number, code, quantity, status, candidates, description, units held and to hold, minimum, maximum, step. |
| `Domain\AppliedLine` | One line applied: number, code, outcome, status, sellable, units held now, units asked for, minimum, maximum, step, the rule's messages. |
| `Domain\Paste\PastedText` | Reads a paste into lines, within its limits. |
| `Domain\Paste\PastedLine` | One line of a paste as read: number, code, quantity, or why not. |
| `Domain\Quantity` | The units a line holds: 1 to 9 999. |
| `Domain\ShoppingList` | A named list of an owner: up to 500 lines, versioned. |
| `Domain\ShoppingListLine` | One line of a list: a sellable and its units. |
| `Domain\CreatedList` | A list made from a cart, an order or a preview, with what it left out. |
| `Domain\CopiedLine` | One line copied between lists, with its `CopyOutcome`. |
| `Domain\CopyOutcome` | Added, already present, not found, list full. |
| `Domain\Contract\ShoppingListRepository` | Keeps the shopping lists. |
| `Domain\Exception\QuickOrderRefused` | A paste, a list or an order refused as a whole. |
| `Domain\Exception\QuickOrderExceptionInterface` | Every exception of the package. |
| `Infrastructure\Catalog\CatalogCodeLookup` | Looks a code up in the catalogue: SKU, then GTIN or ISBN. |
| `Infrastructure\Catalog\CatalogAdmission` | Admits the buyers the catalogue's reserved sales admit. |
| `Infrastructure\Memory\InMemoryGtinIndex` | GTINs held in memory. |
| `Infrastructure\RateLimit\RateLimitThrottle` | Pastes and scans counted against the limiters of `phil/rate-limit-bundle`. |
| `Infrastructure\DependencyInjection\QuickOrderRateLimitPass` | Stops the build when `rate_limits` names a limiter not declared. |
| `Infrastructure\Memory\InMemoryShoppingLists` | Shopping lists held in memory, for tests. |
| `Infrastructure\Doctrine\DbalShoppingLists` | Shopping lists through Doctrine DBAL. |
| `Infrastructure\Doctrine\QuickOrderTables` | The table `phil_quick_order_lists`, for migrations. |
| `Infrastructure\Doctrine\QuickOrderSchemaListener` | Adds the table to the schema the ORM generates. |

`Domain\WantedLine` is internal: what `QuickOrder` reads from a paste, a list or an order.
