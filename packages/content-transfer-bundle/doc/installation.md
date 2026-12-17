# Installation

## Requirements

PHP 8.5 or later, Symfony 8.2.2 or later, Doctrine DBAL 4.6 or later with DoctrineBundle. `symfony/console` gives the
commands; `doctrine/orm` adds the tables to the schema it generates.

## Installing

```sh
composer require phil/content-transfer-bundle
```

The Flex recipe registers `Phil\ContentTransferBundle\PhilContentTransferBundle` and writes
`config/packages/phil_content_transfer.yaml`, with the import on and the export off.

## The application's sites

The library reads and writes no record itself. On the target site, the application implements
`Phil\ContentTransfer\Contract\TargetSiteInterface`, which finds, creates and updates its records, and names it in
`import.target`. On the source site, it implements `Phil\ContentTransfer\Contract\SourceSiteInterface`, which reads its
records as items, and names it in `export.source`. The container does not build while a side that is on lacks its
site. A site that only exports sets `import.enabled` to false.

## The tables

With the ORM, `bin/console doctrine:migrations:diff` writes the migration that creates
`phil_content_transfer_identities` and `phil_content_transfer_receipts`. Without it, create them from
`ContentTransferTables::configure()`. On MySQL, the `max_allowed_packet` of the server must let the largest package
in: 64 MiB.

## The export's route

The source site mounts the export by hand once `export.enabled` is true:

```yaml
# config/routes/phil_content_transfer.yaml
phil_content_transfer:
    resource: '@PhilContentTransferBundle/config/routes.php'
    prefix: /content-transfer
```

The export is then `GET /content-transfer/export`. It authenticates by its own tokens: the firewall lets it through
without a session.
