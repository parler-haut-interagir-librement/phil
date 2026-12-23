# Data keys per tenant

Symfony's KeyManagement encrypts a column at rest with `#[Encrypted]`. With its data key store, the rows of a column
share a data key, kept wrapped in a table of the database. In a database shared by several tenants, every tenant then
shares that key: the values of one tenant cannot be erased without rewriting them row by row.

With the data key store configured, the bundle gives each tenant its own data keys. The encrypted columns of a
`#[TenantScoped]` entity are encrypted under a data key of their tenant **and** of their column. When a tenant leaves,
destroying its data keys leaves its encrypted values unreadable, while the other tenants keep reading theirs.

```bash
composer require symfony/doctrine-orm-key-management
```

```yaml
# config/packages/key_management.yaml
key_management:
    clients:
        main: '%env(KMS_DSN)%'
    store:
        key_id: '%env(KMS_KEY_ID)%'
```

```php
#[ORM\Entity]
#[TenantScoped]
class Customer
{
    #[ORM\Column(length: 255)]
    #[Encrypted]                      // scope derived from the table and the column
    public string $phone;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Encrypted(key: 'customer.note')] // scope named by the column
    public ?string $note = null;
}
```

Nothing else is needed: `phil_tenancy.tenant_keys` is on by default, and takes effect when `key_management.store` is
configured and the Doctrine ORM bridge of KeyManagement is installed. Turn it off with `tenant_keys: false`.

## The scope of each data key

KeyManagement's data key store keeps one data key per **scope**. A column marked `#[Encrypted]` has the key it names
for scope, or, without one, a scope Symfony derives from its schema, table and column. The bundle decorates Symfony's
store-backed encrypter (`key_management.stored_envelope_encrypter`) with `TenantScopedEnvelopes`:

| Column | Scope of its data key |
|---|---|
| A column of a `#[TenantScoped]` entity | `tenant:<SHA-256 of the tenant reference>:<scope of the column>` |
| A column of an entity every tenant shares | the scope of the column, unchanged |

- **Tenant × column.** Each tenant has one data key per encrypted column, never one key for all its columns: the scope
  of a column still separates its values from those of another column of the same tenant.
- **A fixed prefix.** The tenant reference is hashed, so that every scope of a tenant starts with the same prefix of
  72 bytes, which no scope of another tenant extends, and so that the table of the data keys does not list the
  tenants. A column scope that would make the whole longer than the 191 bytes of the store's `scope` column is
  replaced by `#` and its own SHA-256.
- **Read from the mapping.** `TenantEncryptedColumns` reads the encrypted columns of every entity manager once, on the
  first encryption, and keeps them: the mapping is the same for every request and every message.
  Out of debug mode, they are also kept in `cache.system` for the next process, under a key that carries the build of
  the container; `cache:clear` reads the mapping again.
- **One key, one kind of entity.** A key named by a column of a tenant-scoped entity and by a column of an entity
  every tenant shares stops the first encryption with `MisconfiguredTenantScope`: give each column a key of its own.

## Writing in the right tenant

The encrypter receives the value and the scope of its column, never the entity. It therefore encrypts under the key
of the **active** tenant, and two refusals keep that key the entity's own:

- `TenantScopedEnvelopes` refuses, with `TenantKeyRefused`, to encrypt a value of a tenant-scoped entity while no
  tenant is active. Nothing is written under the key of the column alone.
- `TenantKeyGuard`, a listener of every flush, refuses with `TenantKeyRefused` a flush that inserts or updates a value,
  other than `null`, in an encrypted column of a tenant-scoped entity whose tenant is not the active one. It applies
  even when the Doctrine filter is disabled for work across tenants, where `TenantWriteGuard` steps aside.

A fixture, a migration or an import enters the tenant of each entity it writes:

```php
$tenants->within(TenantId::fromString($row['tenant']), function () use ($manager, $row): void {
    $manager->persist(new Customer($row['tenant'], $row['phone']));
    $manager->flush();
});
```

A value is decrypted with the data key its envelope refers to, whatever tenant is active, or none: reading stays the
job of the filter and of the row-level security.

## Destroying the keys of a tenant

```php
$destroyed = $tenantDataKeys->destroy(TenantId::fromString('retail'));
```

```bash
php bin/console phil:tenancy:keys:destroy retail
```

`TenantDataKeys::destroy()` deletes, from the table of the store, every data key whose scope starts with the prefix of
the tenant, returns how many it deleted, and makes the store of the process forget the keys it holds. The command asks
for confirmation; `--force` skips the question, and without it a run that cannot ask destroys nothing.

Afterwards, reading an encrypted value of the tenant throws Symfony's `DataKeyNotFoundException`, in this process and
in every other. Its other columns, and every value of the other tenants and of the shared entities, are untouched.
Writing for the tenant again creates new data keys.

What the destruction reaches, and what it does not:

| | Effect |
|---|---|
| The live database | The data keys are gone: the encrypted values of the tenant cannot be decrypted |
| Another process | Forgets the keys it held at its next reset (`kernel.reset`), after the request or message it is handling |
| A backup taken before | Still holds the data keys, and with them the values, until it expires |
| A blind index (`#[BlindIndexed]`) | Untouched: its key is not the tenant's; delete the rows, or clear the indexed columns |
| A column in the clear | Untouched |

The effect is therefore a revocation of access to the encrypted values in the live database, not an anonymisation of
every copy. To make it an erasure, keep the backups that hold the table of the data keys for no longer than the delay
promised to a tenant that leaves, then delete or clear the rows of the tenant as well.

## Values written before

A value keeps the data key it was written with. Values encrypted under the key of their column, before the tenant keys
were on, stay readable, but destroying the keys of their tenant does not reach them. Doctrine writes only the values
that changed, so move them to the keys of their tenant by writing each one again through the connection, with the type
of its column, in the tenant of its row:

```php
$tenants->within($tenant, function () use ($manager, $customer): void {
    $metadata = $manager->getClassMetadata(Customer::class);
    $manager->getConnection()->update('customer', ['phone' => $customer->phone], ['id' => $customer->id], ['phone' => $metadata->getTypeOfField('phone')]);
});
```
