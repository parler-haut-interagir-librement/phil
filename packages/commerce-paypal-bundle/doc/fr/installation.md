<!-- phil-dev source-sha256=d793880a90f69f4b68315d0493ce8b17dcb88b78340ca0314d5c674331dc2f40 -->
# Installation

## Prérequis

- PHP 8.5 ou plus récent, Symfony 8.2 ;
- phil/commerce-bundle 0.5.7, avec DoctrineBundle pour sa route de webhook ;
- un compte PayPal entreprise, une app REST de son tableau de bord de développeur — son identifiant client et son
  secret, du bac à sable d'abord — et un webhook de cette app, comme le dit [webhooks.md](webhooks.md).

## Installer

```sh
composer require phil/commerce-paypal-bundle
```

Symfony Flex enregistre le bundle et écrit `config/packages/phil_commerce_paypal.yaml`. Sans Flex, enregistrez-le dans
`config/bundles.php` :

```php
Phil\CommercePaypalBundle\PhilCommercePaypalBundle::class => ['all' => true],
```

## Les identifiants

L'identifiant client, le secret et l'identifiant du webhook vont dans les secrets de Symfony, jamais dans un fichier
versionné :

```sh
php bin/console secrets:set PAYPAL_CLIENT_ID
php bin/console secrets:set PAYPAL_CLIENT_SECRET
php bin/console secrets:set PAYPAL_WEBHOOK_ID
```

```yaml
# config/packages/phil_commerce_paypal.yaml
phil_commerce_paypal:
    client_id: '%env(PAYPAL_CLIENT_ID)%'
    client_secret: '%env(PAYPAL_CLIENT_SECRET)%'
    webhook_id: '%env(PAYPAL_WEBHOOK_ID)%'
    environment: sandbox
    return_url: 'https://shop.example/orders/{order}/paid'
    cancel_url: 'https://shop.example/orders/{order}'
```

Le bac à sable et le service de production ont chacun leurs apps, identifiants et webhooks : `environment: live` prend
ceux de l'app de production, et de l'argent réel.

## La route du webhook

Les paiements sont notifiés à la route de phil/commerce-bundle, avec la méthode des paiements pour attribut `method` :

```yaml
# config/routes/phil_commerce.yaml
phil_commerce_payment_webhook:
    path: /commerce/webhooks/{method}
    controller: Phil\CommerceBundle\Infrastructure\Http\PaymentWebhookController
    methods: [POST]
    requirements: { method: '[a-z][a-z0-9_]{0,31}' }
```

Elle reste hors de toute connexion et de toute protection CSRF : la vérification de PayPal admet une notification.
Créez le webhook chez PayPal, pour `https://shop.example/commerce/webhooks/paypal`, comme le dit
[webhooks.md](webhooks.md).
