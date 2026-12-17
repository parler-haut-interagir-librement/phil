# Installation

```sh
composer require phil/digital-downloads
```

The package needs PHP 8.5 or later with the extensions `mbstring` and `sodium`, `doctrine/dbal` 4.6,
`symfony/http-foundation` 8.2, `psr/clock` and `phil/pdf-watermark`.

## The services

`Downloads` takes four services and a lifetime:

| Argument | What to give |
|---|---|
| `store` | `DbalEntitlementStore` on the application's connection, or `InMemoryEntitlementStore` in tests |
| `catalog` | The application's `Contract\Catalog`, or `InMemoryCatalog` when the products live in its code |
| `signer` | A `UriSigner` on the application's secret; Symfony's `uri_signer` service will do |
| `clock` | A PSR-20 clock: Symfony's `clock` service, a `MockClock` in tests |
| `lifetime` | How long a link works, in seconds: 900 by default, from 60 to 86 400 |

`Giveaways` takes `Downloads`, the catalogue, a `Contract\ClaimStore` — `DbalClaimStore` on the same connection, or
`InMemoryClaimStore` in tests —, the clock, and how long a confirmation link works: 86 400 seconds by default, from 600
to 604 800.

`FileContents` takes the application's `Contract\FileReader`, which reads the bytes of a storage key, and a
`Watermarker` if the default line does not suit.

```yaml
services:
    Phil\DigitalDownloads\Doctrine\DbalEntitlementStore: ~
    Phil\DigitalDownloads\Contract\EntitlementStore: '@Phil\DigitalDownloads\Doctrine\DbalEntitlementStore'
    Phil\DigitalDownloads\Downloads:
        arguments:
            $signer: '@uri_signer'
            $lifetime: 900
    Phil\DigitalDownloads\Doctrine\DbalClaimStore: ~
    Phil\DigitalDownloads\Contract\ClaimStore: '@Phil\DigitalDownloads\Doctrine\DbalClaimStore'
    Phil\DigitalDownloads\Giveaways: ~
    Phil\DigitalDownloads\FileContents: ~
```

## The tables

`DownloadTables::configure()` adds the three tables the schema lacks — `phil_download_entitlements`,
`phil_download_pages` and `phil_download_claims` — for the application's migrations. Give it the platform: on MySQL and
MariaDB, the text columns take the `utf8mb4_bin` collation, so that they compare byte by byte, as PostgreSQL and SQLite
compare them.

```php
use Phil\DigitalDownloads\Doctrine\DownloadTables;

DownloadTables::configure($schema, $connection->getDatabasePlatform());
```

Dates are written in UTC, as text to the microsecond. A right is unique by order and product, so that an order paid
twice grants once, whatever the isolation level; a request for a free product is unique by address and product, and
taken by its confirmation in one `DELETE`, so that a link confirmed twice grants once.

## Moving the rights of 0.1

Up to 0.1.1, a right was kept under its address wholly in lowercase; since 0.2.0, under the address as the shop
received it, its domain in lowercase, since two mailboxes may differ by the case of their local part alone. A buyer
whose address has capitals no longer finds the rights of 0.1 on their page. `KeyMigration` moves them, once, after the
upgrade:

```php
use Phil\DigitalDownloads\Doctrine\KeyMigration;

$migration = new KeyMigration($connection);
$plan = $migration->plan(fn (string $order): ?string => $orders->find($order)?->email);

if (!$plan->isRefused()) {
    $migration->apply($plan);
}
```

`plan()` changes nothing. It asks the address of each order once, and matches it to the key of its rights:

- **A key whose orders give one address** moves to it, in `moves`.
- **A key whose orders give two addresses or more**, such as `Zoe@example.org` and `zoe@example.org`, is shared by two
  mailboxes, in `shared`: none of its rights moves, and a person decides who owns which.
- **An order whose address the shop does not give**, or gives one of another key, stays where it is, in `unknown`: the
  free products, whose orders `Giveaways::orderOf()` made from the address in lowercase, are among them.

`apply()` moves the rights of `moves` in one transaction; one whose key changed since the plan stays. The download
pages and the requests for free products stay under their key: a buyer whose rights moved asks for their page again.
With phil/digital-downloads-bundle, the command `phil:digital-downloads:migrate-keys` does it.
