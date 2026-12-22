<!-- phil-dev source-sha256=3cadeedc4917dd3a998f330c4fc1d05351ead2ef6e44ec68d21005d6f84d7acc -->
# Installation

```sh
composer require phil/accessibility-info-bundle
```

Inscrivez ensuite le bundle dans `config/bundles.php` et importez ses routes :

```php
Phil\AccessibilityInfoBundle\PhilAccessibilityInfoBundle::class => ['all' => true],
```

```yaml
# config/routes/phil_accessibility_info.yaml
phil_accessibility_info:
    resource: '@PhilAccessibilityInfoBundle/config/routes.php'
```

Le paquet demande PHP 8.5 ou plus récent et Symfony 8.2 ou plus récent. Le magasin `doctrine`, par défaut, demande
Doctrine : `composer require doctrine/orm` ; la prochaine migration de l'application crée ses deux tables. La page des
organisateurs demande Symfony Security (`symfony/security-bundle`), les besoins d'accès scellés Symfony KeyManagement
(`symfony/key-management`), et les pages en français le traducteur (`symfony/translation`).
