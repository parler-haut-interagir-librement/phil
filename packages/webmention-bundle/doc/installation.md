# Installation

```sh
composer require phil/webmention-bundle
```

Symfony Flex registers the bundle and copies `config/packages/phil_webmention.yaml`, its options commented, and
`config/routes/phil_webmention.yaml`, the route below. Without Flex, register it in `config/bundles.php`:

```php
Phil\WebmentionBundle\PhilWebmentionBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with the DOM, libxml, mbstring, sodium and URI extensions, Symfony 8.2.2 or later
with Doctrine DBAL 4, and a PSR-20 clock service: FrameworkBundle registers one when `symfony/clock` is installed.

## The route

The endpoint is a route of the bundle, at the address the application gives it:

```yaml
# config/routes/phil_webmention.yaml
phil_webmention:
    resource: '@PhilWebmentionBundle/config/routes.php'
    prefix: /webmention
```

It takes a `POST` only. The bundle names it on the HTML pages of its hosts by a `Link` header; a page that names it
in its `head` too may write `<link rel="webmention" href="{{ url('phil_webmention_receive') }}">`.

## The table

With `store: doctrine`, the default, the mentions live in the table `phil_webmention_mentions` of the connection
`connection` names. The bundle adds it to the schema the ORM generates: `doctrine:migrations:diff` writes the migration
that creates it.

## The verification

The endpoint keeps the mentions; `phil:webmention:verify` reads their sources. Run it often, every minute for example,
from cron or Symfony Scheduler:

```sh
bin/console phil:webmention:verify --limit=50
```

A mention waits for this command before it can be shown. The worker that runs it should be the one that may reach
other sites: the endpoint itself never does.

## The purge

`phil:webmention:purge` erases the rejected and gone mentions older than `retention_days`. Run it once a day:

```sh
bin/console phil:webmention:purge
```
