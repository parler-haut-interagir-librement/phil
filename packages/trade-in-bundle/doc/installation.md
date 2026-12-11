# Installation

```sh
composer require phil/trade-in-bundle
```

Then register the bundle in `config/bundles.php`, after phil/commerce-bundle and phil/commerce-stored-value-bundle,
which grants the store credit:

```php
Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
Phil\CommerceStoredValueBundle\PhilCommerceStoredValueBundle::class => ['all' => true],
Phil\TradeInBundle\PhilTradeInBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-json` and `ext-mbstring`, Symfony 8.2 or later, Doctrine DBAL 4.6 and
ORM 3.8.

## The tables

With the `doctrine` store, the bundle keeps two tables on its connection: `phil_trade_in_trade_ins`, one row per
trade-in, and `phil_trade_in_buylist`, one row per item and condition. They are added to the schema the ORM generates
for that connection, so the application's migrations create them:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Keep the bundle on the connection of phil/commerce-stored-value-bundle: the credit of a trade-in and its payment are
then committed in one transaction.
