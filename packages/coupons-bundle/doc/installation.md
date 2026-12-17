# Installation

```sh
composer require phil/coupons-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\CouponsBundle\PhilCouponsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with mbstring, Symfony 8.2.2 or later with Doctrine DBAL 4, a PSR-20 clock service
— FrameworkBundle registers one when `symfony/clock` is installed — and `phil/money`.

## The tables

With the default store, `doctrine`, the bundle keeps its offers, codes and uses in four tables of the connection
`connection` names: `phil_coupons_offers`, `phil_coupons_codes`, `phil_coupons_redemptions` and
`phil_coupons_customer_uses`, which keeps the customer of each use of a code once per customer. It adds them to the
schema the ORM generates for that connection, so that the migrations create them — the last one too, after an update
from 0.1:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

## The integrations

With `phil/commerce-bundle` installed and `next_order.offer` set, the bundle listens to its `OrderPurchased` event.
With `phil/notifications-bundle` registered, it sends codes as notifications and declares their type. Both are
suggested, never required.

## The link

A link that opens the shop with a code applied needs a session: the listener of the bundle keeps the code there, and
leaves a request without a session alone. Set `framework.session` in the application.
