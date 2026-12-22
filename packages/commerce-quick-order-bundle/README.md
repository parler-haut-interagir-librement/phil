# phil/commerce-quick-order-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/commerce-quick-order-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/commerce-quick-order-bundle)

**Let regular buyers order in seconds: paste or scan SKUs, GTINs or ISBNs, preview every line before the cart, keep
shopping lists, buy a past order again.**

phil/commerce-quick-order-bundle fills a cart of `phil/commerce-bundle` from many lines at once: a list pasted from a
spreadsheet, codes read by a barcode scanner, a named shopping list, or a past order bought again. It is made for the
bookshops and stores that buy in bulk, and for the till.

- **A preview first, which writes nothing**: each line comes back with its status — resolved, ambiguous, unknown,
  unavailable, quantity refused, unreadable, needs options —, the units the cart holds and those it would hold.
- **Nothing the buyer sends is trusted**: a code is looked up again at apply, a choice among ambiguous candidates must
  be one of them, and the price is the one the core's resolvers give.
- **One bad line never sinks the others**, each reported by the number the buyer sees in their own text.
- **"Set to" or "add"**: pasting the same list twice in "set to" leaves the cart as the first paste did.
- **Codes looked up in the catalogue**: a product's SKU, then a GTIN or an ISBN through the application's GTIN index.
- **Named shopping lists**, kept per customer or per account its buyers share: made from the cart, a past order or a
  paste, renamed, duplicated, copied from one to another with what became of each line, and loaded into the cart
  after a preview of the collisions with what it already holds.
- **Buying a past order again** goes through the same preview, never a button that orders blindly.

It is a Symfony bundle on `phil/commerce-bundle`, `phil/commerce-catalog-bundle`, `phil/barcode` and Doctrine DBAL.

## Status

| Part | State |
|---|---|
| `QuickOrder::preview()` and `apply()`: a paste, line by line, "set to" or "add", the choice of an ambiguous code | Implemented and tested |
| `QuickOrder::scan()`: one unit of a scanned code | Implemented and tested |
| `QuickOrder::previewReorder()` and `reorder()`: a past order of the customer, bought again | Implemented and tested |
| `QuickOrder::previewList()` and `load()`: a shopping list loaded into the cart | Implemented and tested |
| `ShoppingLists`: create, from the cart, a past order or a preview, rename, change, duplicate, copy, remove | Implemented and tested |
| `CatalogCodeLookup`: SKU, then GTIN and ISBN through `GtinIndex`, the catalogue's `DbalGtinIndex` by default | Implemented and tested |
| Pastes and scans held to each buyer's rate by default, a paste weighing its lines, by the limiters of `phil/rate-limit-bundle` | Implemented and tested |
| Stores in memory and through Doctrine DBAL, versioned, with their table added to the ORM's schema | Implemented and tested |
| The bundle: configuration and services | Implemented and tested |
| A fuzz target on pastes, and a benchmark | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, registering the bundle, the table, the GTIN index and the rate limits. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Quick order](doc/quick-order.md) | Pasting, scanning, the preview and its statuses, applying, buying a past order again. |
| [Shopping lists](doc/shopping-lists.md) | Owners, limits, making, changing, copying and loading a list. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, and testing code that orders quickly. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/commerce-quick-order-bundle
```

```php
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\CommerceQuickOrderBundle\Domain\PasteMode;

$preview = $quickOrder->preview($cart, $pasted, PasteMode::SetTo);
// Show $preview->lines; let the buyer choose among the candidates of each ambiguous line.

$applied = $quickOrder->apply($cart, $pasted, PasteMode::SetTo, $now, $choices);
// Show $applied; then commit the cart.
```

## Requirements

PHP 8.5 or later with `ext-mbstring` and `ext-sodium`, Symfony 8.2.2, `phil/commerce-bundle`,
`phil/commerce-catalog-bundle`, `phil/barcode`, Doctrine DBAL and ORM.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
