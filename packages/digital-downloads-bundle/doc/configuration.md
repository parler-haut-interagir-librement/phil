# Configuration

The bundle's configuration lives under `phil_digital_downloads`:

```yaml
# config/packages/phil_digital_downloads.yaml
phil_digital_downloads:
    enabled: true
    catalog: App\Shop\DownloadCatalog
    link_lifetime: 900
    confirmation_lifetime: 86400
    store: doctrine
    connection: default
    pages:
        enabled: true
        from: shop@example.org
        public_origin: https://shop.example.org
        layout: '@PhilDigitalDownloads/layout.html.twig'
        directory: '%kernel.project_dir%/var/downloads'
        reader: ~
        stamp_cache: cache.app
        stamp_ttl: 86400
    commerce:
        enabled: true
        recipients: App\Shop\OrderRecipients
        sellable_types: [download]
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `catalog` | none, required | The service of the products on sale, an implementation of `Phil\DigitalDownloads\Contract\Catalog`. |
| `link_lifetime` | `900` | How long a download link works, in seconds, from 60 to 86 400. |
| `confirmation_lifetime` | `86400` | How long the link that confirms a request for a free product works, in seconds, from 600 to 604 800. |
| `store` | `doctrine` | Where the rights, the download pages and the requests for free products are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `pages.enabled` | `false` | Registers the controllers of `config/routes.php` and the emails. |
| `pages.from` | none, required with `pages` | The address the emails are sent from. |
| `pages.public_origin` | none | The canonical address of the site, a scheme, a host and a port, that the links of the emails point to. `null`, or an empty string, takes the host of the request. See below. |
| `pages.layout` | `@PhilDigitalDownloads/layout.html.twig` | The template the pages extend, which defines the blocks `title` and `downloads`. |
| `pages.directory` | none | The directory that holds the files under their storage keys; a file without a mark is served by `BinaryFileResponse`. |
| `pages.reader` | none | Instead of `directory`, the service that reads the files, an implementation of `Phil\DigitalDownloads\Contract\FileReader`. One of the two is required. |
| `pages.stamp_cache` | none | The cache pool that keeps the stamped PDF, an implementation of `Symfony\Contracts\Cache\CacheInterface`; without it, each download stamps again. |
| `pages.stamp_ttl` | `86400` | How long a stamped PDF, which names its buyer, stays in that pool, in seconds, 60 at least. |
| `commerce.enabled` | `false` | Grants the downloads of the orders of `phil/commerce-bundle`, which has to be installed. |
| `commerce.recipients` | none, required with `commerce` | The service that gives the address of the buyer of an order, an implementation of `Application\Port\Recipients`. With `pages`, the buyer gets their page by email. |
| `commerce.sellable_types` | `[download]` | The types of sellable whose order lines are downloads; the identifier of the sellable is the product. |

The bundle signs the links with the `uri_signer` service of FrameworkBundle, and reads the time from its `clock`.

## The address of the emailed links

The emails carry secret links: whoever opens one holds the files of the address. A link generated on the host of the
request follows a forged `Host` header, and hands the secret to the site it names. Set `pages.public_origin` to the
canonical address of the site, which may come from an environment variable, or list the hosts the site answers in
`framework.trusted_hosts`.

With `pages`, the bundle refuses to boot in the `prod` environment when neither is set, console commands included.
`http://localhost` is accepted in debug only. The links of the files, on the download page, stay on the address the page
was opened at.

## The tables

With the `doctrine` store, the schema listener adds `phil_download_entitlements`, `phil_download_pages` and
`phil_download_claims` to the schema the ORM generates for the connection: `doctrine:migrations:diff` writes the
migration that creates them.
