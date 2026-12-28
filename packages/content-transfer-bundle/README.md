# phil/content-transfer-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/content-transfer-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/content-transfer-bundle)

**Move content between Symfony sites: packages pulled from another site's API safely, kept in Doctrine until
imported, and an identity map that updates instead of copying.**

phil/content-transfer-bundle brings the transfers of `phil/content-transfer` into a Symfony application, on both
sides. The **target site** pulls a package from the export of a source site it knows by name, or receives it from a
file; the package is read without trust, kept in a Doctrine DBAL table with where it came from, then previewed item by
item and imported with the application's target site. The **identity map**, in another table, remembers for each
source site which record came from which item: a second transfer of the same content updates it instead of copying it
twice, and an import that stopped halfway carries on.

The pull goes through phil/safe-http: no private network, each redirect checked, the time and the bytes bounded, the
token sent to the source's own host only. A package must carry the identifier of the site it was pulled from, so that
one site cannot write into the identity map of another. Once imported, a package is let go and its receipt keeps what
the import did; the configuration may keep it instead.

The **source site** answers the pulls with an export behind bearer tokens, one per target site, which follows the
references of the items asked for to the depth allowed. The application's source site gives only what may leave the
site.

The commands `phil:content-transfer:pull`, `phil:content-transfer:receive` and `phil:content-transfer:import` drive
the target site's side, and `phil:content-transfer:purge`, run every day, deletes the packages and receipts too old;
every service holds no state between requests and runs in a worker.

## Status

| Part | State |
|---|---|
| `PhilContentTransferBundle` and its configuration `phil_content_transfer` | Implemented and tested |
| The identity map in Doctrine DBAL, identifiers compared byte by byte, its table in the ORM schema | Implemented and tested |
| The packages received, kept until imported, with their origin, digest and the outcome of their import | Implemented and tested |
| The pull from a source site's export through phil/safe-http, the package checked against its site | Implemented and tested |
| The preview and the import with the configured rules, the package let go after it | Implemented and tested |
| The export behind bearer tokens, to a depth the configuration bounds | Implemented and tested |
| The commands to pull, receive from a file, preview and import | Implemented and tested |
| The Flex recipe; the tables on MySQL 8.4 and PostgreSQL 17 | Implemented and tested |
| Pages to preview and import, rights by member, imports by message | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the application's sites, the tables, the export's route. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Transfers](doc/transfers.md) | Pulling, receiving, previewing and importing; the export; what is trusted and what is not. |
| [Storage](doc/storage.md) | The two tables, their columns and keys, and what is kept after an import. |
| [Extension points](doc/extension-points.md) | The interfaces the application implements and the services it may replace. |
| [Testing](doc/testing.md) | The bundle's tests, and how to test an application that transfers content. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/content-transfer-bundle
```

The Flex recipe registers the bundle and writes `config/packages/phil_content_transfer.yaml`. The application writes
its target site, an implementation of `Phil\ContentTransfer\Contract\TargetSiteInterface`, and names the sites it
pulls from:

```yaml
phil_content_transfer:
    import:
        target: App\Transfer\TargetSite
        rules:
            kinds:
                author: attach
        sources:
            site-a:
                url: 'https://site-a.example/content-transfer/export'
                origin: site-a.example
                token: '%env(SITE_A_TRANSFER_TOKEN)%'
```

```sh
bin/console phil:content-transfer:pull site-a page:42 --depth=2
bin/console phil:content-transfer:import 01JD5Z… --dry-run
bin/console phil:content-transfer:import 01JD5Z…
```

## Requirements

PHP 8.5 or later, Symfony 8.2.2 or later, Doctrine DBAL 4.6 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
