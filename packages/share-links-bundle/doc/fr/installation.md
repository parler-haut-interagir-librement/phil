<!-- phil-dev source-sha256=d397d42f1608bd2dfab02083b85ac88a11f13f66fd52067015f3cc45963a7733 -->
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
```

Avec `store: doctrine`, la valeur par défaut, générez la migration des trois tables avec
`bin/console doctrine:migrations:diff`.

Le paquet demande PHP 8.5 ou plus récent avec l'extension sodium, Symfony 8.2 ou plus récent, Doctrine DBAL 4.6 et
Twig 3.
