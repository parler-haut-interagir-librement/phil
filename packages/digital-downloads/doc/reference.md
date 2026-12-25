# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Downloads` | Grants the files of a product, revokes the rights of an order or gives them back, issues the download pages, signs the links and checks the downloads. |
| `Giveaways` | Gives the free products against a confirmed address: `request()`, `claim()`, `withdraw()`, `confirm()`, `purge()` and `orderOf()`. |
| `FileContents` | The bytes a delivery serves: as stored, or stamped with its mark. |
| `Product` | What a sale or a giveaway grants: its files, whether it is free, and whether its PDF are stamped, by default only when free; `file()` and `onSale()`. |
| `Claim` | A request for a free product, waiting for its confirmation: the address, the product, the hash of its secret and its date. |
| `File` | A file of a product, at its current version, in one or more formats; `format()`, `revised()` and `withdraw()`. |
| `Format` | One format of a file: its name, storage key, media type, file name and size; `isPdf()`, by the media type or the `.pdf` extension. |
| `Entitlement` | The right a sale gave, its files fixed at purchase; `isRevoked()`, `covers()` and `filesOf()`. |
| `Shelf` | What a download page shows: the address and its purchases. |
| `Holding` | One purchase on a page: the right, its product and the files the buyer may download. |
| `Delivery` | What a valid link delivers: the right, the file, the format and the mark; `cacheKey()`. |
| `Email` | Normalizes an address: trimmed, its domain lowercased and its local part kept as received, of the form name@domain, 254 bytes at most. |
| `Identifier` | Checks an identifier of an order, a product or a file: up to 128 letters, digits, `_`, `.`, `:` or `-`. |
| `Contract\Catalog` | The application's products, by identifier. |
| `Contract\EntitlementStore` | Where the rights and the download pages are kept. |
| `Contract\ClaimStore` | Where the requests for free products wait for their confirmation. |
| `Contract\FileReader` | Reads the bytes of a storage key, for those that are stamped. |
| `Memory\InMemoryCatalog` | A catalogue in memory, for tests and for a few products in code. |
| `Memory\InMemoryEntitlementStore` | The rights and pages in memory, for tests; resettable. |
| `Memory\InMemoryClaimStore` | The requests for free products in memory, for tests; resettable. |
| `Doctrine\DbalEntitlementStore` | The rights and pages in two tables, through Doctrine DBAL. |
| `Doctrine\DbalClaimStore` | The requests for free products in their table, through Doctrine DBAL. |
| `Doctrine\DownloadTables` | Adds the three tables to a schema, for the application's migrations. |
| `Doctrine\KeyMigration` | Moves the rights 0.1 kept under the address in lowercase to the address of their order; `plan()` and `apply()`. |
| `Doctrine\KeyPlan` | What a migration of the keys moves, the keys two mailboxes share and the orders without an address of their key. |
| `Exception\DownloadsException` | Every exception of the package. |
| `Exception\InvalidDownload` | A value that breaks the package's rules: an identifier, an address, a file, a product, a lifetime. |
| `Exception\DownloadRefused` | A link or a download refused: expired, altered, revoked, or naming what is no longer there. |
