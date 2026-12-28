<!-- phil-dev source-sha256=48ff3006aa8321c0fa1d5998cbf34501c1251b28999de88bf96ad3c335fed3bd -->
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

Avec `phil/privacy-bundle` installé, les consentements des numéros d'une personne font partie de ses demandes d'accès et
d'effacement : dites-lui quels numéros a un membre (voir
[Points d'extension](extension-points.md#demandes-daccès-et-deffacement)).
