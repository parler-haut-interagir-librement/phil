# phil/digital-downloads-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/digital-downloads-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/digital-downloads-bundle)

**Wires phil/digital-downloads into Symfony: its stores and services, the download page, the files and the free
products against a confirmed address, with their routes and emails, and the purchases of phil/commerce-bundle.**

phil/digital-downloads-bundle is a Symfony bundle. It registers `Downloads` and `Giveaways` of
`phil/digital-downloads` on the catalogue of the application, and keeps the rights, the download pages and the requests
for free products in three tables. With `pages`, it serves the download page at its secret address, the files behind
their signed links, and the form that gives a free product to an address once it confirms, by double opt-in; it sends
the emails of the confirmation and of the page. With `phil/commerce-bundle`, it grants the files of a paid order to its
buyer, emails them their page, and revokes the files once the order is refunded in full or cancelled.

## Status

| Part | State |
|---|---|
| `PhilDigitalDownloadsBundle` and its configuration `phil_digital_downloads` | Implemented and tested |
| `Downloads`, its stores in Doctrine DBAL or in memory, and the schema listener | Implemented and tested |
| `Giveaways`, its stores, and the command that purges the requests never confirmed | Implemented and tested |
| The routes of the download page, of the files and of the free products, their pages and emails | Implemented and tested |
| `CommercePurchases`, the bridge with `phil/commerce-bundle`, which emails the page | Implemented and tested |
| `phil:digital-downloads:migrate-keys`: the rights of `phil/digital-downloads` 0.1 moved to the address of their order | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Extension points](doc/extension-points.md) | The services to replace, the tags to add to, and when they are stable. |
| [Pages](doc/pages.md) | The routes, the double opt-in of the free products, the emails, the templates and the files. |
| [Testing](doc/testing.md) | The bundle's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\DigitalDownloadsBundle\PhilDigitalDownloadsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_digital_downloads.yaml
phil_digital_downloads:
    catalog: App\Shop\DownloadCatalog
    pages:
        enabled: true
        from: shop@example.org
        directory: '%kernel.project_dir%/var/downloads'
    commerce:
        enabled: true
        recipients: App\Shop\OrderRecipients
```

```yaml
# config/routes/phil_digital_downloads.yaml
phil_digital_downloads:
    resource: '@PhilDigitalDownloadsBundle/config/routes.php'
    prefix: /downloads
```

Sell a file as a sellable of type `download` whose identifier is the product of the catalogue: once the order is paid,
its buyer gets the address of their download page by email. Mark a product `free` in the catalogue, and link to
`/downloads/free/{product}`: whoever gives their address and confirms it gets the files.

## Requirements

PHP 8.5 or later and Symfony 8.2.2 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
