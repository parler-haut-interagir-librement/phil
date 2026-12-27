<!-- phil-dev source-sha256=ef6194dc59361ebf100ae9cad029dbdf51adda01a81ab45cffd7711134de0508 -->
# Installation

```sh
composer require phil/content-archive
```

Le paquet demande PHP 8.5 ou une version plus récente, avec `ext-dom`, `ext-libxml`, `ext-mbstring` et `ext-zip`. Il
installe `phil/content-transfer`, `phil/markup`, `phil/ujo` et `symfony/yaml`.

Les services ne gardent aucun état et se partagent. Dans une application Symfony :

```php
use Phil\ContentArchive\ArchiveImporter;
use Phil\ContentArchive\ArchiveReader;
use Phil\ContentArchive\ArchiveWriter;
use Phil\ContentArchive\ContentModels;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->services()
        ->defaults()->autowire()
        ->set(ContentModels::class)->factory([App\Content\Models::class, 'all'])
        ->set(ArchiveWriter::class)
        ->set(ArchiveReader::class)
        ->set(ArchiveImporter::class);
};
```

Donnez aux trois services les mêmes `ContentModels` : ce sont eux qui disent à l'écriture quels éléments ont un fichier
Markdown. Si vos documents contiennent des types de blocs à vous, donnez aussi votre propre `Ujo` à l'écriture, à la
lecture et à `EditorialChanges`.
