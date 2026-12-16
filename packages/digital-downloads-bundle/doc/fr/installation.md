<!-- phil-dev source-sha256=7d79e3bf53bff7c8690e004110e6389f89d396d637f3bf01127e5f279e5be517 -->
# Installation

```sh
composer require phil/digital-downloads-bundle
```

La recette Flex enregistre le bundle et écrit `config/packages/phil_digital_downloads.yaml`, avec le catalogue à
écrire et les pages en commentaire. Sans Flex, enregistrez le bundle dans `config/bundles.php` :

```php
Phil\DigitalDownloadsBundle\PhilDigitalDownloadsBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente et Symfony 8.2 ou une version plus récente, avec FrameworkBundle
pour ses services `uri_signer` et `clock`, et DoctrineBundle pour le magasin `doctrine`. Les pages demandent
TwigBundle, Symfony Mailer, le routeur, le traducteur et la protection CSRF de FrameworkBundle
(`framework.csrf_protection: true` ; le jeton du bundle est sans état et n'ouvre aucune session). Le pont avec le
commerce demande `phil/commerce-bundle` :

```sh
composer require phil/commerce-bundle
```

Avec le magasin `doctrine`, `doctrine:migrations:diff` écrit la migration des trois tables. Purgez les demandes de
produits gratuits jamais confirmées une fois par jour, par une tâche cron ou Symfony Scheduler :

```sh
bin/console phil:digital-downloads:purge
```
