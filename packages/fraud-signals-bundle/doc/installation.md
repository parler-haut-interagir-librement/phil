# Installation

```sh
composer require phil/fraud-signals-bundle
```

With Symfony Flex, the recipe registers the bundle and writes `config/packages/phil_fraud_signals.yaml`, which observes
every signal. Without it, register the bundle in `config/bundles.php`:

```php
Phil\FraudSignalsBundle\PhilFraudSignalsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later and Symfony 8.2.2 or later. The velocity signals count in `cache.app` by default:
when several servers answer, point `cache_pool` at a pool on Redis or Valkey. Install `symfony/lock` and configure
FrameworkBundle's `lock` so that two workers never count one key at once.

The velocity digests are keyed by `%kernel.secret%` by default, under a key of their own derived from it: the secret
holds at least 32 bytes.
