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

With the `doctrine` store, `doctrine:migrations:diff` writes the migration of the three tables. Purge the requests for
free products never confirmed once a day, from a cron job or Symfony Scheduler:

```sh
bin/console phil:digital-downloads:purge
```
