<!-- phil-dev source-sha256=a6e1fe2a6b14382ee953c6d73d5db07a3b287c0c80de6e368805797682d79df1 -->
# Installation

```sh
composer require --dev phil/rector
```

Le paquet exige PHP 8.5 ou une version plus récente et [Rector](https://getrector.com) 2.9.2 ou une version plus récente.
Il n'installe pas Rector : une application peut l'avoir à sa racine ou à part, dans un `vendor-bin`, et une deuxième copie
se mélangerait à celle-là. Si vous n'avez pas encore Rector :

```sh
composer require --dev rector/rector
```

Ajoutez ensuite une ligne à `rector.php`, une fois pour toutes :

```php
// rector.php
use Phil\Rector\PhilSetList;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([__DIR__.'/src', __DIR__.'/tests'])
    ->withImportNames()
    ->withSets([PhilSetList::COMPOSER_BASED]);
```

## Mettre un paquet à niveau

1. Commitez votre travail, pour que les changements se lisent à part.
2. Mettez le paquet à jour : `composer update phil/ddd-bundle --with-dependencies`. Les règles lisent la version
   installée.
3. Lisez ce qui changerait, puis changez-le : `vendor/bin/rector process --dry-run`, puis `vendor/bin/rector process`.
4. Faites [ce qui reste à faire à la main](rules.md#ce-qui-reste-à-faire-à-la-main), puis lancez vos tests.

Si l'application ne démarre plus après l'étape 2, ajoutez `--no-scripts` à la mise à jour : Rector lit les fichiers sans
exécuter l'application.
