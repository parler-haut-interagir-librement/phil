# phil/translation-ui

**An interface to translate a site's content and messages, and to review a content item's translations language by language.**

phil/translation-ui is a PHP library that adds pages to an application with
[phil/translation-bundle](https://github.com/ph-il/translation-bundle), which stores the translations. The contents of the
site and its messages are translated in the same place, and from the pages of the site itself.

**Written, not tested yet.** The package is not released before its tests.

## Status

| Part | State |
|---|---|
| A content with its languages side by side, a page per text, the preview with the text highlighted | Written, not tested |
| The review queue of each language, with the texts read in another language and those left the same as the source | Written, not tested |
| The report before publishing, language by language | Written, not tested |
| The messages of the site, read from and written to their catalogue files, with a preview of the plurals | Written, not tested |
| The links to the translations on the pages of the site | Written, not tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, services, routes and styles. |
| [Contents](doc/contents.md) | Your contents, the pages, the review queue and the report before publishing. |
| [Messages](doc/messages.md) | The catalogue files, in and out, and the plurals. |
| [Translate from the site](doc/site.md) | The links on the public pages, and their limits. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, and what to test in an application. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/translation-ui
```

## Requirements

PHP 8.5 or later, `phil/translation-bundle` 0.3 and Twig. See [Installation](doc/installation.md).

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
