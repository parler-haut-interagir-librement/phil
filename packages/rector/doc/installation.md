# Installation

```sh
composer require --dev phil/rector
```

The package needs PHP 8.5 or later and [Rector](https://getrector.com) 2.9.2 or later. It does not install Rector: an
application may have it at its root or apart, in a `vendor-bin`, and a second copy would mix with that one. Without
Rector yet:

```sh
composer require --dev rector/rector
```

Then add one line to `rector.php`, for good:

```php
// rector.php
use Phil\Rector\PhilSetList;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([__DIR__.'/src', __DIR__.'/tests'])
    ->withImportNames()
    ->withSets([PhilSetList::COMPOSER_BASED]);
```

## Upgrade a package

1. Commit your work, so that the changes can be read on their own.
2. Update the package: `composer update phil/ddd-bundle --with-dependencies`. The rules read the installed version.
3. Read what would change, then change it: `vendor/bin/rector process --dry-run`, then `vendor/bin/rector process`.
4. Do [what stays to do by hand](rules.md#what-stays-to-do-by-hand), then run your tests.

If the application no longer boots after step 2, add `--no-scripts` to the update: Rector reads the files without running
the application.
