# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Upgrade one package only | Pass its constant of `PhilSetList` instead of `COMPOSER_BASED` |
| Leave a rule out | Name it in `withSkip()`, of Rector |
| Replace a marker interface of your own | Configure `MarkerInterfaceToAttributeRector` |

```php
use Phil\Rector\MarkerInterface;
use Phil\Rector\MarkerInterfaceToAttributeRector;

return RectorConfig::configure()
    ->withConfiguredRule(MarkerInterfaceToAttributeRector::class, [
        new MarkerInterface('App\Contract\Importer', 'App\Attribute\AsImporter'),
    ]);
```
