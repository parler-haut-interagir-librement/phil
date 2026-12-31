# phil/press-kit-bundle

**A press kit for a Symfony application: fact sheet, logos, photos, biographies and press releases under embargo, on one page and in one ZIP archive.**

phil/press-kit-bundle gives a game, a book, an event or an organization the page a journalist looks for: the fact
sheet, a description and its history, features, the logos for each background with the rules of their use, photos,
the biographies of the team, press releases, what the press said, awards, links and a press contact. Its structure is
the one presskit() made common, rewritten for Symfony.

A kit is kept in one Doctrine DBAL table, added to the schema the ORM generates, and found by its key, the last segment
of its address. It is shown only once published, and each press release waits for its embargo: before its instant, it
is neither shown, nor listed, nor put in the archive. The archive holds the whole kit in one ZIP file —
`press-kit.md`, each release, the logos named after their background, the photos and the portraits —, refused rather
than cut past the size the application allows.

Logos, photos and portraits are media of `phil/media-bundle`: the kit names them by their identifier, and their
credit and license, read on the medium, are written beside each file on the page and in the archive. They are served as the public is served them, an image
stripped of its metadata, only when a published kit names them. The address of a raster image shows it in the browser; an SVG or
any other file is downloaded, under a policy that runs nothing.

It is for a site that answers the press without a third-party service. The bundle tracks no download and names no
journalist; reading a release before its embargo is the application's choice, through a link of its own such as one
of `phil/share-links`.

## Status

| Part | State |
|---|---|
| `PressKit` and its parts: `Fact`, `Logo`, `Photo`, `Biography`, `PressRelease`, `Quote`, `Link` | Implemented and tested |
| `PressKits`: a kit once published, a release once out of embargo, the erasure of a person | Implemented and tested |
| `PressKitArchive` and `PressKitText`: the ZIP archive and its Markdown | Implemented and tested |
| `DbalPressKitStore`, `PressKitTables`, `PressKitSchemaListener`, `InMemoryPressKitStore` | Implemented and tested |
| `MediaLibraryKitFiles`: the files of `phil/media-bundle` | Implemented and tested |
| `PressKitController` and `config/routes.php`: the page, the archive, the files | Implemented and tested |
| The templates `@PhilPressKit/page.html.twig` and `kit.html.twig`, the domain `phil_press_kit` in English and French | Implemented and tested |
| `NewsArticles`: the releases shown as schema.org `NewsArticle` in JSON-LD | Implemented and tested |
| The Flex recipe | Implemented and tested |
| Forms to edit a kit, a dashboard of the kits | Not planned in this package: the application writes kits through `PressKitStore` |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, registering, the table, the routes. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Press kits](doc/press-kits.md) | A kit and its parts, publication and embargo, the archive, the public pages, the erasure of a person. |
| [Extension points](doc/extension-points.md) | The services to replace, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, its fuzz target, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\PressKitBundle\PhilPressKitBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_press_kit.yaml
phil_press_kit: ~

# config/routes/phil_press_kit.yaml
phil_press_kit:
    resource: '@PhilPressKitBundle/config/routes.php'
    prefix: /press
```

```php
use Phil\PressKitBundle\Domain\Contract\PressKitStore;
use Phil\PressKitBundle\Domain\Fact;
use Phil\PressKitBundle\Domain\PressKit;

$store->save(new PressKit('lantern', 'Lantern', published: true, facts: [new Fact('Developer', 'Le Gnome Archiviste')]));
// GET /press/lantern, GET /press/lantern/press-kit.zip
```

## Requirements

PHP 8.5 or later with the `zip` and `mbstring` extensions, Symfony 8.2 or later, Doctrine DBAL 4.6, Twig 3 and
`phil/media-bundle` 0.8 or 0.9.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
