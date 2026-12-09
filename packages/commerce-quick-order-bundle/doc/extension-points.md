# Extension points

## `Application\Port\CodeLookup`

Tells what answers to a code typed, pasted or scanned. `Infrastructure\Catalog\CatalogCodeLookup` answers for the
catalogue's products; an application that sells other things — tickets, gift cards — gives its own and names it in
`code_lookup`. It returns no reference when nothing answers, several when the buyer must choose.

## `Application\Port\GtinIndex`

Finds the SKUs of the products printed with a GTIN, for `CatalogCodeLookup`. The application gives it from wherever
its catalogue keeps the codes and names it in `gtin_index`; `Infrastructure\Memory\InMemoryGtinIndex` holds them in
memory. A GTIN is compared by its fourteen digits, so an EAN-13, its UPC-A and the ISBN printed as it find the same
products.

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
