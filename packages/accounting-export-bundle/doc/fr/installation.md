<!-- phil-dev source-sha256=af90f6de512a7a14a0cfc8a20305e52a259edaa9a0e63b07c995968a5a0f7b77 -->
# Installation

```sh
composer require phil/accounting-export-bundle
```

Inscrivez ensuite le bundle dans `config/bundles.php` :

```php
Phil\AccountingExportBundle\PhilAccountingExportBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente, Symfony 8.2 ou plus récent et phil/commerce-bundle. Il ne garde
rien : il lit les versements de l'application et en écrit les écritures, il n'a donc aucune table à migrer.
