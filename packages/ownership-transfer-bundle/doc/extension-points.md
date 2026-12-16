# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## Services to give or replace

| Service | Default | To |
|---|---|---|
| `Phil\OwnershipTransfer\Contract\OwnerRegistryInterface` | none: the application gives it | Say who owns a resource and move it |
| `Phil\OwnershipTransfer\Contract\TransferPolicyInterface` | `NamedAdministrators` on `administrators` and `kept_roles` | Refuse a recipient, choose the roles kept, let a role of the application force |
| `Phil\OwnershipTransfer\Contract\OwnershipTransferStoreInterface` | `DbalOwnershipTransferStore`, or `InMemoryOwnershipTransferStore` | Keep the transfers elsewhere |
| `Phil\OwnershipTransferBundle\Application\Contract\MemberDirectoryInterface` | `TokenMemberDirectory` | Name the member signed in, and find the recipient from a handle or a username |

Name the first, second and fourth in the configuration (`owners`, `policy`, `members`), or alias the interface to your
service.

## Events

The library dispatches its events on the Symfony event dispatcher, with identifiers only — the transfer and the
resource's key: `TransferOffered`, `TransferDeclined`, `TransferCancelled`, `TransferExpired` and
`OwnershipTransferred`, whose `forced` says whether an administrator moved it. Telling the recipient of an offer,
telling the former owner, redirecting the old addresses of a resource and writing the audit trail are listeners of the
application on these events.

## Messages

| Message | Handled by | Sent by |
|---|---|---|
| `Phil\OwnershipTransferBundle\Application\Message\ExpireOffers` | `ExpireOffersHandler` | The schedule `phil_ownership_transfer` |

## Templates and translations

Override a template under `templates/bundles/PhilOwnershipTransferBundle/`, or give the pages your layout through
`layout`. The messages are in the domain `phil_ownership_transfer`.
