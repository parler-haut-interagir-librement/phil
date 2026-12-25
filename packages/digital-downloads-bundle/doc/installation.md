# Installation

```sh
composer require phil/digital-downloads-bundle
```

The Flex recipe registers the bundle and writes `config/packages/phil_digital_downloads.yaml`, with the catalog to
write and the pages commented. Without Flex, register the bundle in `config/bundles.php`:

```php
Phil\DigitalDownloadsBundle\PhilDigitalDownloadsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later and Symfony 8.2.2 or later, with FrameworkBundle for its `uri_signer` and `clock`
services, and DoctrineBundle for the `doctrine` store. The pages need TwigBundle, Symfony Mailer, the router, the
translator and the CSRF protection of FrameworkBundle (`framework.csrf_protection: true`; the bundle's token is
stateless and opens no session). The bridge with the commerce needs `phil/commerce-bundle`:

```sh
composer require phil/commerce-bundle
```

In production, the pages also need the canonical address of the site in `pages.public_origin`, or
`framework.trusted_hosts`: see [Configuration](configuration.md).

With the `doctrine` store, `doctrine:migrations:diff` writes the migration of the three tables. Purge the requests for
free products never confirmed once a day, from a cron job or Symfony Scheduler:

```sh
bin/console phil:digital-downloads:purge
```

An application that sold with `phil/digital-downloads` 0.1 moves its rights, once, to the address of their order: up
to 0.1.1 they were kept under the address wholly in lowercase. With `commerce`, the command asks `Recipients` the
address of each order, says what it would move, and moves it with `--force`:

```sh
bin/console phil:digital-downloads:migrate-keys
bin/console phil:digital-downloads:migrate-keys --force
```

A key whose orders give two addresses, such as `Zoe@example.org` and `zoe@example.org`, is shared by two mailboxes: the
command moves none of its rights, lists it, and ends in failure, for a person to decide who owns which. The rights of
the free products, and of the orders whose address `Recipients` does not give, stay where they are. A buyer whose
rights moved asks for their download page again.
