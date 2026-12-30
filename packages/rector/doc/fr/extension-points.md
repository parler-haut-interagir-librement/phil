<!-- phil-dev source-sha256=f5a6c59cc3a07ced3c82cb7663c224aab72b8338dbd77c17e210e232a421a7c4 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Mettre un seul paquet à niveau | Passez sa constante de `PhilSetList` au lieu de `COMPOSER_BASED` |
| Laisser une règle de côté | Nommez-la dans `withSkip()`, de Rector |
| Remplacer une interface marqueur à vous | Configurez `MarkerInterfaceToAttributeRector` |

```php
use Phil\Rector\MarkerInterface;
use Phil\Rector\MarkerInterfaceToAttributeRector;

return RectorConfig::configure()
    ->withConfiguredRule(MarkerInterfaceToAttributeRector::class, [
        new MarkerInterface('App\Contract\Importer', 'App\Attribute\AsImporter'),
    ]);
```
