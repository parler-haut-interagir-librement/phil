# phil/accessibility-info-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/accessibility-info-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/accessibility-info-bundle)

**phil/accessibility-info in Symfony: the public accessibility page of a venue or an event, the gaps shown to its
organisers, and the access needs participants declare, sealed and read by the organisers alone.**

phil/accessibility-info-bundle integrates `phil/accessibility-info` with Symfony. The library alone suits an application
without Symfony.

## Status

| Part | State |
|---|---|
| `PhilAccessibilityInfoBundle` and its configuration `phil_accessibility_info` | Implemented and tested |
| The public page, in English and French, with its schema.org description | Implemented and tested |
| The organiser page: the gaps, each with its subclause of CAN-ASC-5.2.1, and the declared needs set against the offers | Implemented and tested |
| The access needs of the participants, sealed by Symfony KeyManagement | Implemented and tested |
| The tables, through Doctrine DBAL, added to the schema of the connection | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | Publishing the information, the organiser page, the access needs of the participants. |
| [Extension points](doc/extension-points.md) | The services to replace, the tags to add to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\AccessibilityInfoBundle\PhilAccessibilityInfoBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_accessibility_info.yaml
phil_accessibility_info: ~
```

```yaml
# config/routes/phil_accessibility_info.yaml
phil_accessibility_info:
    resource: '@PhilAccessibilityInfoBundle/config/routes.php'
```

```php
$infos->save(InfoKey::of('salon-2026'), $info); // served at /accessibility-info/salon-2026
```

## Requirements

PHP 8.5 or later and Symfony 8.2 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
