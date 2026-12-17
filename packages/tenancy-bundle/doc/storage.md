# Files per tenant

A Flysystem storage that `storage.filesystems` lists is scoped to the active tenant: each tenant reads and writes its
own directory of the storage, and a listing shows that directory only. The same path in two tenants names two files.
With no tenant active, every call fails closed. The storages the list leaves out stay as they are: put the files every
tenant shares in one of them.

```yaml
# config/packages/phil_tenancy.yaml
phil_tenancy:
    storage:
        filesystems: [default.storage]
```

The ids are those of `FilesystemOperator` services, such as the storages of `league/flysystem-bundle`. Each one is
decorated by `TenantScopedFilesystem`, under `phil_tenancy.storage.<id>`, and every service that receives it receives
the scoped one. Listing an id needs `league/flysystem`; without it, the container does not compile.

```php
use League\Flysystem\FilesystemOperator;

final readonly class InvoiceArchive
{
    public function __construct(
        private FilesystemOperator $defaultStorage,
    ) {
    }

    /**
     * Written in the directory of the active tenant: the path is the same in every tenant.
     */
    public function keep(string $number, string $pdf): void
    {
        $this->defaultStorage->write('invoices/'.$number.'.pdf', $pdf);
    }
}
```

Type the argument with `FilesystemOperator`, `FilesystemReader` or `FilesystemWriter`: the decorator is not a
`League\Flysystem\Filesystem`, and has no `publicUrl()`, `temporaryUrl()` or `checksum()`. A public or temporary
address is built by the application, from the path in the decorated storage, once it has checked who asks.

## The directory of a tenant

| Reference | Directory |
|---|---|
| At most 64 lowercase letters, digits, hyphens and underscores | `tenant.<reference>`, such as `tenant.acme` |
| Anything else | `tenant-` followed by the hexadecimal SHA-256 of the reference |

References are compared byte for byte, while the file systems of macOS and Windows fold case: `Acme` and `acme` are two
tenants, and would share a readable directory there. A reference with an uppercase letter is therefore hashed, as is
one with a dot, a separator, a space or any other character a file system or an object store may refuse. The two forms
never meet, one after a dot and the other after a hyphen.

`TenantDirectory::of()` gives the directory of a tenant, for a migration or a script that works on the decorated
storage directly.

## What a call does

| Call | In a tenant | In no tenant |
|---|---|---|
| Read, write, delete, metadata, visibility | On the path in the tenant's directory | `NoActiveTenant` |
| `listContents()` | The tenant's directory, paths relative to it | `NoActiveTenant` |
| `move()`, `copy()` | Both paths in the tenant's directory | `NoActiveTenant` |
| `deleteDirectory('')` | The tenant's directory, nothing else | `NoActiveTenant` |

A path is normalized before the tenant's directory is put in front of it: `reports/../a.txt` is `a.txt` of the
tenant, and a path that climbs above the tenant's directory, such as `../tenant.other/a.txt`, is refused with
Flysystem's `PathTraversalDetected`, before the decorated storage is reached. A path with a control character is
refused with `CorruptedPathDetected`.

The tenant is read from `TenantContext` on every call, never kept from one call to the next: a worker that handles a
message of one tenant, then one of another, writes each message's files in its own tenant's directory
([integrations.md](integrations.md#messenger)), and a command run with `--tenant` writes in that tenant's.

## Limits

- The decorated storage itself is not scoped: a service that receives it under another id, or the adapter, reaches
  every tenant's directory. Give the application's services the id the list names.
- The directory is a prefix of the paths, not a permission of the storage: a bucket shared by every tenant stays one
  bucket. A tenant whose files must sit in a bucket or a disk of its own gets a storage of its own.
- The directory of a tenant that leaves stays behind: delete it with `deleteDirectory('')` in that tenant, or with the
  directory `TenantDirectory::of()` gives on the decorated storage.
