# Installation

```sh
composer require phil/ownership-transfer-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_ownership_transfer.yaml` and
`config/routes/phil_ownership_transfer.yaml`. Without Flex, register the bundle in `config/bundles.php`:

```php
Phil\OwnershipTransferBundle\PhilOwnershipTransferBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2.2 or later, Twig 3.32.1 or later and Doctrine DBAL 4.6 or later.

## The owner registry

The library never keeps ownership itself: the application says who owns a resource and moves it once a transfer is
accepted or forced, through a service implementing `Phil\OwnershipTransfer\Contract\OwnerRegistryInterface`. Name it in
`phil_ownership_transfer.owners`, or alias the interface to it; without either, the container refuses to build and says
so.

`transfer()` is called once per transfer, before the library records it: when it throws, nothing is recorded. It makes
the recipient the owner and leaves the former owner the role given, such as `editor` or `viewer`, or none.

Write the owner on the DBAL connection `phil_ownership_transfer.connection` names, `default` unless you change it, or
through the entity manager that uses it, flushed before `transfer()` returns. The bundle opens a transaction of that
connection around `transfer()` and the record of the transfer: both happen or neither does, and the events leave once
it is committed. A registry on another connection, or `store: memory`, has no such guarantee.

## The table

The transfers live in the table `phil_ownership_transfers` of the configured Doctrine connection. With doctrine/orm
installed, the bundle adds it to the schema the ORM generates, so that the next migration creates it:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, create it from `OwnershipTransferTables::configure()`; [Storage](storage.md) describes its columns.

## The routes

```yaml
# config/routes/phil_ownership_transfer.yaml
phil_ownership_transfer:
    resource: '@PhilOwnershipTransferBundle/config/routes.php'
    prefix: /transfers
```

The pages need symfony/security-bundle with a firewall, and `framework.csrf_protection`. The sudo mode sends a member
to the firewall's re-authentication entry point, which `form_login` and the authenticators of phil/identity-provider-bundle
provide; [Pages](pages.md) explains it.

## The expiry

An expired offer is never answered, whether or not the expiry ran. To send `TransferExpired` on time, turn the schedule
on and consume it:

```sh
bin/console messenger:consume scheduler_phil_ownership_transfer
```

Or run `bin/console phil:ownership-transfer:expire` from a cron job.
