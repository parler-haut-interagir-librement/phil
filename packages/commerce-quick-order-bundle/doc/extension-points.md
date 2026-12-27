# Extension points

## `Application\Port\CodeLookup`

Tells what answers to a code typed, pasted or scanned. `Infrastructure\Catalog\CatalogCodeLookup` answers for the
catalogue's products; an application that sells other things — tickets, gift cards — gives its own and names it in
`code_lookup`. It returns no reference when nothing answers, several when the buyer must choose. It receives the cart as
well, so that a sellable reserved to others is passed over before another reading of the code is tried.

## `Application\Port\BuyerAdmission`

Tells whether the buyer of a cart may know that a sellable exists; one it does not admit gets the answer of an unknown
code. `Infrastructure\Catalog\CatalogAdmission` asks the catalogue's reserved sales, and admits everyone without the
catalogue. An application with reserved sales of its own aliases the port to its service, which answers for the
catalogue's products too. `QuickOrder` asks it for whatever a `CodeLookup` returns, and for the lines of the lists and
the past orders; `ShoppingLists` asks it for the lines it copies from one list to another.

## `Application\Port\GtinIndex`

Finds the SKUs of the products printed with a GTIN, for `CatalogCodeLookup`. `phil/commerce-catalog-bundle` declares
its `DbalGtinIndex` when this bundle is registered; an application that keeps the codes elsewhere names its own in
`gtin_index`; `Infrastructure\Memory\InMemoryGtinIndex` holds them in memory. A GTIN is compared by its fourteen digits, so an EAN-13, its UPC-A and the ISBN printed as it find the same
products.

## `Application\Port\QuickOrderThrottle`

Holds the buyer to a rate before `QuickOrder` looks a paste or a scan up: `hold(ThrottledAction $action, int $amount = 1)`
counts one action and throws past the rate, before anything is looked up. `$amount` is what the action weighs: a
paste, its non-blank lines, one at least; a scan, one. `Infrastructure\RateLimit\RateLimitThrottle` counts against the
limiters of `phil/rate-limit-bundle` that `rate_limits` names; an application that limits its own way passes its own to
`QuickOrder`.

## `Domain\Contract\ShoppingListRepository`

Keeps the shopping lists. `Infrastructure\Doctrine\DbalShoppingLists` and `Infrastructure\Memory\InMemoryShoppingLists`
answer to the same contract tests: a list reads back as saved, each save moves its version on, and a save over a newer
version is refused with `QuickOrderRefused`.

## The core's resolvers

`QuickOrder` and `ShoppingLists` ask the services tagged `phil_commerce.sellable_resolver` what a reference sells,
and `QuickOrder` asks `SellableOffers` whether the cart's channel sells it: what the core already knows, never a list
of the bundle's own.

## Stability

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.
