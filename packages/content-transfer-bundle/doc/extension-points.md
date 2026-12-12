# Extension points

## What the application implements

| Interface | Side | Role |
|---|---|---|
| `Phil\ContentTransfer\Contract\TargetSiteInterface` | target | Finds, creates and updates the application's records from the items. |
| `Phil\ContentTransfer\Contract\SourceSiteInterface` | source | Reads the application's records as items, only those that may leave the site. |

They are named by `import.target` and `export.source`, or aliased by the application.

## What it may replace

| Service | Default | Replaced by |
|---|---|---|
| `Phil\ContentTransfer\Contract\IdentityMapInterface` | `DbalIdentityMap`, or `InMemoryIdentityMap` with `store: memory` | an alias to another implementation |
| `Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface` | `DbalReceiptStore`, or `InMemoryReceiptStore` | an alias to another implementation |
| `phil_content_transfer.http_client` | a `SafeHttpClient` on the application's `http_client` | a service of the same id |

## What it calls

`ContentTransfers` (`receive()`, `preview()`, `import()`) and `PackagePuller` (`pull()`, `sources()`) are public
services: a page of the application, or a message handler, drives a transfer with them as the commands do. The
exceptions of the bundle implement `ContentTransferBundleExceptionInterface`; those of the library,
`ContentTransferExceptionInterface`.

## Stability

Until the first release, the services and their arguments may change; the interfaces and the configuration keep
their meaning.
