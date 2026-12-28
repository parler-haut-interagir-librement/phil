# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\ContentTransferBundle\PhilContentTransferBundle` | The bundle: its configuration `phil_content_transfer` and its services. |
| `Phil\ContentTransferBundle\Application\ContentTransfers` | Receives a package, previews it and imports it. |
| `Phil\ContentTransferBundle\Application\PackagePuller` | Pulls a package from a configured source site. |
| `Phil\ContentTransferBundle\Application\PackageSource` | A source site: its export, its identifier, its token; `carriesTokenSafely()`, whether its token may go to an address. |
| `Phil\ContentTransferBundle\Application\Receipt` | A package received, and the outcome of its import. |
| `Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface` | The packages received, each with its document until imported. |
| `Phil\ContentTransferBundle\Application\InMemoryReceiptStore` | The receipts in memory. |
| `Phil\ContentTransferBundle\Application\Exception\ContentTransferBundleExceptionInterface` | Every exception of the bundle. |
| `Phil\ContentTransferBundle\Application\Exception\PullFailed` | A package could not be pulled. |
| `Phil\ContentTransferBundle\Application\Exception\ForeignPackage` | A package names another site than the one expected. |
| `Phil\ContentTransferBundle\Application\Exception\ReceiptNotFound` | No package to import under this identifier. |
| `Phil\ContentTransferBundle\Application\Exception\StoredReceiptUnreadable` | A row of the receipts the bundle never wrote. |
| `Phil\ContentTransferBundle\Application\Exception\IdentityCollision` | The identity map's table compares the identifier as equal to another's, in a padding collation. |
| `Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalIdentityMap` | The identity map on Doctrine DBAL. |
| `Phil\ContentTransferBundle\Infrastructure\Doctrine\DbalReceiptStore` | The receipts on Doctrine DBAL. |
| `Phil\ContentTransferBundle\Infrastructure\Doctrine\ContentTransferTables` | The two tables, described once. |
| `Phil\ContentTransferBundle\Infrastructure\Doctrine\ContentTransferSchemaListener` | Adds the tables to the schema the ORM generates. |
| `Phil\ContentTransferBundle\Infrastructure\Http\ExportController` | The export of the source site, behind bearer tokens. |
| `Phil\ContentTransferBundle\Infrastructure\Console\PullCommand` | The command `phil:content-transfer:pull`. |
| `Phil\ContentTransferBundle\Infrastructure\Console\ReceiveCommand` | The command `phil:content-transfer:receive`. |
| `Phil\ContentTransferBundle\Infrastructure\Console\ImportCommand` | The command `phil:content-transfer:import`. |
| `Phil\ContentTransferBundle\Infrastructure\Console\PurgeCommand` | The command `phil:content-transfer:purge`. |
| `Phil\ContentTransferBundle\Infrastructure\DependencyInjection\ConfiguredRules` | The import rules of the configuration. |
| `Phil\ContentTransferBundle\Infrastructure\DependencyInjection\RequirementsPass` | Stops the build when a side that is on lacks its site. |

## Services

| Service | Public | What it is |
|---|---|---|
| `Phil\ContentTransferBundle\Application\ContentTransfers` | yes | The target site's transfers, when the import is on. |
| `Phil\ContentTransferBundle\Application\PackagePuller` | yes | The pull, when the import is on. |
| `Phil\ContentTransfer\Contract\IdentityMapInterface` | yes | An alias to the identity map of the store. |
| `Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface` | yes | An alias to the receipts of the store. |
| `phil_content_transfer.rules` | no | The configured `Rules`. |
| `phil_content_transfer.http_client` | no | The `SafeHttpClient` of the pulls. |
| `phil_content_transfer.origin` | no | This site's `Origin`, when the export is on. |
| `Phil\ContentTransferBundle\Infrastructure\Http\ExportController` | yes | The export, when it is on. |
