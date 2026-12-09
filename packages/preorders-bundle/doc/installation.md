# Installation

```sh
composer require phil/preorders-bundle
```

Then register the bundle in `config/bundles.php`, after phil/commerce-bundle, whose deferred sales it uses:

```php
Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
Phil\PreordersBundle\PhilPreordersBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later and Symfony 8.2 or later. Its Doctrine store adds two tables to the schema the ORM
generates for its connection: `bin/console doctrine:migrations:diff` writes the migration that creates them.

| Table | What it holds |
|---|---|
| `phil_preorders_releases` | The releases: key, estimated date, lock time, state, release time |
| `phil_preorders_preorders` | The pre-orders: order number, release, lines in JSON, placing time, state, closing time |
