<!-- phil-dev source-sha256=d462a1a07349b279f390dae8c12c21a4c762765f5ab5c6ba8d093a418b047d63 -->
# Installation

```sh
composer require phil/share-links-bundle
```

Puis enregistrez le bundle dans `config/bundles.php` :

```php
Phil\ShareLinksBundle\PhilShareLinksBundle::class => ['all' => true],
```

Importez les routes dont l'application se sert, sous les préfixes qu'elle choisit :

```yaml
# config/routes/phil_share_links.yaml
phil_share_links:
    resource: '@PhilShareLinksBundle/config/routes.php'
    prefix: /s
phil_share_links_manage:
    resource: '@PhilShareLinksBundle/config/routes/manage.php'
    prefix: /admin/share-links
phil_share_links_subscriptions:
    resource: '@PhilShareLinksBundle/config/routes/subscriptions.php'
    prefix: /s
```

Les pages et les abonnements gardent leurs jetons CSRF dans la session : activez `framework.csrf_protection` et
`framework.session`. Les abonnements envoient leurs courriels par Symfony Mailer : configurez `framework.mailer`.

Avec `store: doctrine`, la valeur par défaut, générez la migration des quatre tables avec
`bin/console doctrine:migrations:diff`.

Le paquet demande PHP 8.5 ou plus récent avec l'extension sodium, Symfony 8.2 ou plus récent, Doctrine DBAL 4.6 et
Twig 3.
