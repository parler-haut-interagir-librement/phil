<!-- phil-dev source-sha256=5cc2ac55be0150c0f9abef764cb2f71b535a6264e74f1c9ded34d4532116b88a -->
# Installation

```sh
composer require phil/sms-bundle
```

Symfony Flex inscrit le bundle et copie `config/packages/phil_sms.yaml`, ses options en commentaire. Sans Flex,
inscrivez-le dans `config/bundles.php` :

```php
Phil\SmsBundle\PhilSmsBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring`, et Symfony 8.2 ou une version plus récente.

Le bundle envoie par le service `TexterInterface` de `symfony/notifier` : installez un transport texter et nommez-le
dans `framework.notifier.texter_transports`, par exemple :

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

Pour lire les rapports qu'envoie un fournisseur, installez `symfony/webhook`, routez le webhook du fournisseur sous un
nom, et donnez ce nom à `phil_sms.remote_event_consumers` (voir [Configuration](configuration.md)).
