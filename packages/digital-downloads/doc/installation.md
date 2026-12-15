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
`phil_download_pages` and `phil_download_claims` — for the application's migrations. Give it the platform: on MySQL and MariaDB, the text columns
take the `utf8mb4_bin` collation, so that they compare byte by byte, as PostgreSQL and SQLite compare them.

```php
use Phil\DigitalDownloads\Doctrine\DownloadTables;

DownloadTables::configure($schema, $connection->getDatabasePlatform());
```

Dates are written in UTC, as text to the microsecond. A right is unique by order and product, so that an order paid
twice grants once, whatever the isolation level; a request for a free product is unique by address and product, and
taken by its confirmation in one `DELETE`, so that a link confirmed twice grants once.
