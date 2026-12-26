# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\OwnershipTransferBundle\PhilOwnershipTransferBundle` | The bundle: its configuration `phil_ownership_transfer` and its services. |
| `Phil\OwnershipTransferBundle\Application\Contract\MemberDirectoryInterface` | The member signed in, and the recipient an owner names. |
| `Phil\OwnershipTransferBundle\Application\Message\ExpireOffers` | The message that ends the offers whose time ran out. |
| `Phil\OwnershipTransferBundle\Application\Exception\OwnershipTransferBundleExceptionInterface` | Every exception of the bundle. |
| `Phil\OwnershipTransferBundle\Application\Exception\StoredTransferUnreadable` | A row of the table the bundle never wrote. |
| `Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalOwnershipTransferStore` | The store on Doctrine DBAL. |
| `Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalTransaction` | The transaction, on the store's connection, that moves a resource and records it. |
| `Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferTables` | The table and its indexes, described once. |
| `Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferSchemaListener` | Adds the table to the schema the ORM generates. |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\OfferController` | The member's offers, and one offer to accept, decline or cancel. |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\ResourceController` | The page of a resource for its owner, the offer, and the forced transfer. |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\Access` | The member signed in, and the sudo mode. |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\TransferGuard` | The CSRF token of the forms. |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\Pages` | The pages rendered in their layout. |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\Refusal` | Why a form was refused: its message and its status. |
| `Phil\OwnershipTransferBundle\Infrastructure\Security\TokenMemberDirectory` | The default directory, on the Symfony user. |
| `Phil\OwnershipTransferBundle\Infrastructure\Messenger\ExpireOffersHandler` | Ends the offers whose time ran out, on `ExpireOffers`. |
| `Phil\OwnershipTransferBundle\Infrastructure\Scheduler\OwnershipTransferSchedule` | The schedule `phil_ownership_transfer`. |
| `Phil\OwnershipTransferBundle\Infrastructure\Console\ExpireCommand` | The command `phil:ownership-transfer:expire`. |
| `Phil\OwnershipTransferBundle\Infrastructure\Privacy\OwnershipTransferPrivacy` | The module `ownership_transfer` of phil/privacy-bundle. |
| `Phil\OwnershipTransferBundle\Infrastructure\DependencyInjection\RequirementsPass` | Stops the build without an owner registry, or with pages and no CSRF protection or Security. |

## Services

| Service | Public | What it is |
|---|---|---|
| `Phil\OwnershipTransfer\OwnershipTransfers` | yes | The library's service |
| `Phil\OwnershipTransfer\Contract\OwnershipTransferStoreInterface` | yes | Alias of the store |
| `Phil\OwnershipTransfer\Contract\TransferPolicyInterface` | yes | Alias of the policy |
| `Phil\OwnershipTransfer\Contract\OwnerRegistryInterface` | yes, when `owners` names it | Alias of the application's registry |
| `Phil\OwnershipTransferBundle\Infrastructure\Http\OfferController`, `ResourceController` | yes | The pages |
