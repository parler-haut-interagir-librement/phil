# Installation

```sh
composer require phil/share-links-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\ShareLinksBundle\PhilShareLinksBundle::class => ['all' => true],
```

Import the routes the application uses, under the prefixes it chooses:

```yaml
# config/routes/phil_share_links.yaml
phil_share_links:
    resource: '@PhilShareLinksBundle/config/routes.php'
    prefix: /s
phil_share_links_manage:
    resource: '@PhilShareLinksBundle/config/routes/manage.php'
    prefix: /admin/share-links
```

With the default `store: doctrine`, generate the migration of the three tables with
`bin/console doctrine:migrations:diff`.

The package needs PHP 8.5 or later with the sodium extension, Symfony 8.2 or later, Doctrine DBAL 4.6 and Twig 3.
