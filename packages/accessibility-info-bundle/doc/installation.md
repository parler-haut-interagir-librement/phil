# Installation

```sh
composer require phil/accessibility-info-bundle
```

Then register the bundle in `config/bundles.php` and import its routes:

```php
Phil\AccessibilityInfoBundle\PhilAccessibilityInfoBundle::class => ['all' => true],
```

```yaml
# config/routes/phil_accessibility_info.yaml
phil_accessibility_info:
    resource: '@PhilAccessibilityInfoBundle/config/routes.php'
```

The package needs PHP 8.5 or later and Symfony 8.2 or later. The default `doctrine` store needs Doctrine:
`composer require doctrine/orm`; the next migration of the application creates its two tables. The organiser page
needs Symfony Security (`symfony/security-bundle`), the sealed access needs Symfony KeyManagement
(`symfony/key-management`), and the pages in French the translator (`symfony/translation`).
