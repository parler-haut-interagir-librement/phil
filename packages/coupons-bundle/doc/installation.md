# Installation

```sh
composer require phil/coupons-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\CouponsBundle\PhilCouponsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with mbstring, Symfony 8.2 or later with Doctrine DBAL 4, a PSR-20 clock service
— FrameworkBundle registers one when `symfony/clock` is installed — and `phil/money`.

## The tables

With the default store, `doctrine`, the bundle keeps its offers, codes and uses in three tables of the connection
`connection` names: `phil_coupons_offers`, `phil_coupons_codes` and `phil_coupons_redemptions`. It adds them to the
schema the ORM generates for that connection, so that the migrations create them:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

## The link

A link that opens the shop with a code applied needs a session: the listener of the bundle keeps the code there, and
leaves a request without a session alone. Set `framework.session` in the application.
