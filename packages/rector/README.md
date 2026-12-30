# phil/rector

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/rector/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/rector)

**Rector rules that upgrade an application from one version of a PHIL package to the next, applied only when that version is installed.**

One line in `rector.php`, and `vendor/bin/rector process` renames the classes, the methods and the attributes a new version
changed, in your code. The rules of a version you have not installed yet wait for it.

## Status

| Part | State |
|---|---|
| `phil/ddd-bundle`, from 0.2 to 0.7 | Implemented |
| Seven other packages, whose breaks a rename settles | Implemented |
| YAML, NEON, templates and migrations | Not covered: see [what stays to do by hand](doc/rules.md#what-stays-to-do-by-hand) |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and the steps of an upgrade. |
| [Rules](doc/rules.md) | What changes for each package, from which version, and what stays to do by hand. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, and how to read their fixtures. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require --dev phil/rector
```

```php
// rector.php
use Phil\Rector\PhilSetList;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([__DIR__.'/src', __DIR__.'/tests'])
    ->withImportNames()
    ->withSets([PhilSetList::COMPOSER_BASED]);
```

Update a package, then run `vendor/bin/rector process --dry-run`.

## Requirements

PHP 8.5 or later, and Rector 2.9.2 or later, which the application installs.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
