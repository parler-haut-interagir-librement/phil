# Installation

```sh
composer require phil/sms-bundle
```

Symfony Flex registers the bundle and copies `config/packages/phil_sms.yaml`, its options commented. Without Flex,
register it in `config/bundles.php`:

```php
Phil\SmsBundle\PhilSmsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-mbstring`, and Symfony 8.2 or later.

The bundle sends through the `TexterInterface` service of `symfony/notifier`: install a texter transport and name it
in `framework.notifier.texter_transports`, for instance:

```sh
composer require symfony/twilio-notifier
```

```yaml
# config/packages/notifier.yaml
framework:
    notifier:
        texter_transports:
            twilio: '%env(TWILIO_DSN)%'
```

To read the reports a provider posts, install `symfony/webhook`, route the provider's webhook under a name, and give
that name to `phil_sms.remote_event_consumers` (see [Configuration](configuration.md)).

With `phil/privacy-bundle` installed, the consents of a person's numbers are part of their access and erasure requests:
tell it which numbers a member has (see [Extension points](extension-points.md#access-and-erasure-requests)).
