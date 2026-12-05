<!-- phil-dev source-sha256=d534ce19cf89fdf719035ee1180d844bbc713b0c3cc280291ee7df439b5a06fd -->
<!-- phil-dev source-sha256=0000 -->
# Installation

## Prérequis

- PHP 8.5 ou une version plus récente, Symfony 8.2 ;
- phil/commerce-bundle 0.5, avec DoctrineBundle pour sa route de webhook ;
- phil/commerce-pos-bundle 0.1 pour les lecteurs Stripe Terminal, installé par l'application : le bundle le suggère et
  ne l'exige que lorsque `terminal.enabled` vaut `true` ;
- un compte Stripe, sa clé secrète — ou une clé restreinte avec les permissions qu'énumère [security.md](security.md#keys)
  — et un point de terminaison de webhook pour chaque côté utilisé.

## Installer

```sh
composer require phil/commerce-stripe-bundle
```

Symfony Flex enregistre le bundle et écrit `config/packages/phil_commerce_stripe.yaml`. Sans Flex, enregistrez-le dans
`config/bundles.php` :

```php
Phil\CommerceStripeBundle\PhilCommerceStripeBundle::class => ['all' => true],
```

## Les clés

Les clés vont dans les secrets de Symfony, jamais dans un fichier commité :

```sh
php bin/console secrets:set STRIPE_SECRET_KEY
php bin/console secrets:set STRIPE_WEBHOOK_SECRET
```

```yaml
# config/packages/phil_commerce_stripe.yaml
phil_commerce_stripe:
    secret_key: '%env(STRIPE_SECRET_KEY)%'
    online:
        webhook_secrets: ['%env(STRIPE_WEBHOOK_SECRET)%']
```

Une clé de test (`sk_test_…`) ne lit que des événements de test et une clé de production (`sk_live_…`) que des
événements de production : un événement de test envoyé à un site en production est refusé.

## Les routes des webhooks

Les paiements en ligne sont notifiés à la route de phil/commerce-bundle, avec le mode des paiements comme attribut
`method` ; les lecteurs, à la route de phil/commerce-pos-bundle :

```yaml
# config/routes/phil_commerce.yaml
phil_commerce_payment_webhook:
    path: /commerce/webhooks/{method}
    controller: Phil\CommerceBundle\Infrastructure\Http\PaymentWebhookController
    methods: [POST]
    requirements: { method: '[a-z][a-z0-9_]{0,31}' }

# config/routes/pos.yaml, with the readers
pos_terminal_notifications:
    path: /register/terminal-notifications
    methods: [POST]
    controller: Phil\CommercePosBundle\Infrastructure\Http\TerminalNotificationController
```

Les deux restent hors de toute protection de connexion et CSRF : la signature admet une notification. Créez les points
de terminaison chez Stripe comme le dit [webhooks.md](webhooks.md), à la version d'API que la configuration épingle.
