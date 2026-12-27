# Installation

```sh
composer require phil/content-archive
```

The package needs PHP 8.5 or later with `ext-dom`, `ext-libxml`, `ext-mbstring` and `ext-zip`. It installs
`phil/content-transfer`, `phil/markup`, `phil/ujo` and `symfony/yaml`.

The services hold no state and can be shared. In a Symfony application:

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

Give the three services the same `ContentModels`: the writer chooses by them which items get a Markdown file. If your
documents hold types of blocks of your own, give the writer, the reader and `EditorialChanges` your own `Ujo` too.
